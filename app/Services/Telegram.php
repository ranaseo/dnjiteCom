<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * Telegram-এ অর্ডারের খবর: নতুন অর্ডার, বাতিল, ডেলিভারি, রিটার্ন।
 * আপনার নিজের বট (@BotFather থেকে) আর গ্রুপ/চ্যানেলের chat id লাগে।
 */
final class Telegram
{
    public const EVENTS = [
        'new' => 'নতুন অর্ডার',
        'cancelled' => 'অর্ডার বাতিল',
        'delivered' => 'ডেলিভারি হয়েছে',
        'returned' => 'রিটার্ন হয়েছে',
    ];

    public static function registerHandler(): void
    {
        Outbox::register('telegram', fn(array $p, int $bid) => self::send($bid, (string) $p['text']));
    }

    public static function enabled(int $bid, string $event): bool
    {
        return Settings::get($bid, 'telegram_bot_token', '') !== ''
            && Settings::get($bid, 'telegram_chat_id', '') !== ''
            && Settings::get($bid, 'telegram_on_' . $event, $event === 'new' ? '1' : '0') === '1';
    }

    public static function onEvent(array $order, string $event): void
    {
        $bid = (int) $order['business_id'];
        if (!isset(self::EVENTS[$event]) || !self::enabled($bid, $event)) {
            return;
        }
        Outbox::push($bid, 'telegram', ['text' => self::message($order, $event)], "order:{$order['id']}:tg:{$event}");
    }

    /** মেসেঞ্জারে নতুন খসড়া অর্ডার (নতুন অর্ডারের খবর চালু থাকলে) */
    public static function onMessengerDraft(int $bid, int $draftId): void
    {
        if (!self::enabled($bid, 'new')) {
            return;
        }
        $d = DB::one('SELECT * FROM messenger_drafts WHERE id = ?', [$draftId]);
        if (!$d) {
            return;
        }
        $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = implode("\n", array_filter([
            '💬 <b>মেসেঞ্জারে নতুন খসড়া অর্ডার</b>',
            'গ্রাহক: ' . $h($d['name'] ?: $d['profile_name'] ?: '—') . ' · ' . $h($d['phone']),
            $d['address'] ? 'ঠিকানা: ' . $h(mb_substr((string) $d['address'], 0, 120)) : null,
            'প্যানেলে "মেসেঞ্জার অর্ডার" থেকে কনফার্ম করুন',
        ]));
        Outbox::push($bid, 'telegram', ['text' => $text], "msgr:{$draftId}:tg");
    }

    /** নতুন কেউ অ্যাকাউন্ট খোলার আবেদন করলে প্ল্যাটফর্মের মালিকের গ্রুপে খবর (Telegram যুক্ত থাকলে) */
    public static function onSignup(string $shop, string $name, string $phone): void
    {
        self::toPlatform('🏪 <b>নতুন দোকানের আবেদন</b>', [$shop, $name . ' · ' . $phone, 'প্যানেলে "দোকান ও বিল" থেকে অনুমোদন দিন'], 'signup:' . $phone);
    }

    /** প্ল্যাটফর্ম মালিকের গ্রুপে খবর। $title বিশ্বস্ত HTML, $lines এস্কেপ হয় */
    public static function toPlatform(string $title, array $lines, string $key): void
    {
        $admin = DB::value('SELECT id FROM users ORDER BY is_super_admin DESC, id LIMIT 1');
        $bid = (int) DB::value("SELECT bu.business_id FROM business_user bu JOIN businesses b ON b.id = bu.business_id WHERE bu.user_id = ? AND bu.role = 'owner' AND b.status = 'active' ORDER BY bu.business_id LIMIT 1", [$admin]);
        if (!$bid || !self::enabled($bid, 'new')) {
            return;
        }
        Outbox::push($bid, 'telegram', ['text' => $title . "\n" . implode("\n", array_map(fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $lines))], $key);
    }

    public static function message(array $order, string $event): string
    {
        $icon = ['new' => '🛒', 'cancelled' => '❌', 'delivered' => '✅', 'returned' => '↩️'][$event] ?? '•';
        $shop = (string) (DB::value('SELECT name FROM businesses WHERE id = ?', [$order['business_id']]) ?? '');
        $items = DB::all('SELECT name, qty FROM order_items WHERE order_id = ? LIMIT 5', [$order['id']]);
        $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = [
            sprintf('%s <b>%s</b> · %s', $icon, $h(self::EVENTS[$event]), $h($shop)),
            sprintf('অর্ডার: <b>%s</b>%s', $h($order['invoice']), $order['source'] === 'woocommerce' ? ' (ওয়েবসাইট)' : ''),
            sprintf('গ্রাহক: %s · %s', $h($order['recipient_name']), $h($order['recipient_phone'])),
        ];
        if ($event === 'new') {
            $lines[] = 'ঠিকানা: ' . $h(mb_substr((string) $order['recipient_address'], 0, 120));
            foreach ($items as $i) {
                $lines[] = '• ' . $h($i['name']) . ' × ' . (int) $i['qty'];
            }
        }
        $lines[] = 'COD: ৳' . number_format((float) $order['cod_amount']) . ' · মোট: ৳' . number_format((float) $order['total']);
        $lines[] = url('orders/' . $order['id']);
        return implode("\n", $lines);
    }

    /** @return array{ok:bool,error:?string,permanent?:bool} */
    public static function send(int $bid, string $text): array
    {
        $token = trim((string) Settings::get($bid, 'telegram_bot_token', ''));
        $chat = trim((string) Settings::get($bid, 'telegram_chat_id', ''));
        if ($token === '' || $chat === '') {
            return ['ok' => false, 'error' => 'Telegram bot token বা chat id নেই', 'permanent' => true];
        }
        $r = HttpClient::request('POST', 'https://api.telegram.org/bot' . $token . '/sendMessage', [], [
            'chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
        ], 10);
        if (($r['json']['ok'] ?? false) === true) {
            return ['ok' => true, 'error' => null];
        }
        $desc = (string) ($r['json']['description'] ?? $r['error'] ?? ('HTTP ' . $r['status']));
        // ভুল টোকেন/চ্যাট — আবার চেষ্টা করে লাভ নেই; 429 (বেশি বার্তা) হলে পরে আবার
        return ['ok' => false, 'error' => 'Telegram: ' . $desc, 'permanent' => in_array($r['status'], [400, 401, 403, 404], true)];
    }
}
