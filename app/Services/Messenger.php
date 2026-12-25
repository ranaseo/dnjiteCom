<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * ফেসবুক পেজের মেসেঞ্জার → খসড়া অর্ডার।
 * Meta webhook-এ প্রতিটা মেসেজ আসে; একই কাস্টমারের শেষ ৪৮ ঘণ্টার মেসেজ জোড়া দিয়ে
 * OrderParser চালাই — মোবাইল নম্বর পেলে খসড়া অর্ডার, প্যানেলে একবার দেখে কনফার্ম।
 */
final class Messenger
{
    public const GRAPH = 'https://graph.facebook.com/v21.0';

    public static function enabled(int $bid): bool
    {
        return Settings::get($bid, 'messenger_on', '0') === '1';
    }

    /** webhook যাচাইয়ের টোকেন (প্রথমবার দরকার হলে তৈরি) — Meta অ্যাপে এটাই বসাতে হয় */
    public static function verifyToken(int $bid): string
    {
        $t = (string) Settings::get($bid, 'messenger_verify_token', '');
        if ($t === '') {
            $t = random_token(24);
            Settings::set($bid, 'messenger_verify_token', $t);
        }
        return $t;
    }

    /** X-Hub-Signature-256 = sha256=HMAC(কাঁচা body, App Secret) */
    public static function validSignature(int $bid, string $rawBody, string $header): bool
    {
        $secret = (string) Settings::get($bid, 'messenger_app_secret', '');
        if ($secret === '' || !str_starts_with($header, 'sha256=')) {
            return false;
        }
        return hash_equals('sha256=' . hash_hmac('sha256', $rawBody, $secret), $header);
    }

    /** @return int কয়টা মেসেজ রাখা হলো */
    public static function handle(int $bid, array $payload): int
    {
        if (($payload['object'] ?? '') !== 'page') {
            return 0;
        }
        $pageId = (string) Settings::get($bid, 'messenger_page_id', '');
        $n = 0;
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            if ($pageId !== '' && (string) ($entry['id'] ?? '') !== $pageId) {
                continue; // অন্য পেজের ইভেন্ট
            }
            foreach ((array) ($entry['messaging'] ?? []) as $ev) {
                $msg = $ev['message'] ?? null;
                if (!is_array($msg) || empty($msg['mid'])) {
                    continue;
                }
                $echo = !empty($msg['is_echo']);
                $psid = (string) ($echo ? ($ev['recipient']['id'] ?? '') : ($ev['sender']['id'] ?? ''));
                $text = trim((string) ($msg['text'] ?? ''));
                if ($psid === '' || $text === '') {
                    continue; // ছবি/স্টিকার — লেখা নেই
                }
                $ts = isset($ev['timestamp']) && is_numeric($ev['timestamp']) ? date('Y-m-d H:i:s', (int) ($ev['timestamp'] / 1000)) : now();
                if (DB::value('SELECT id FROM messenger_messages WHERE business_id = ? AND mid = ?', [$bid, (string) $msg['mid']])) {
                    continue; // Meta একই ইভেন্ট আবার পাঠাতে পারে
                }
                DB::insert('messenger_messages', ['business_id' => $bid, 'psid' => mb_substr($psid, 0, 64), 'mid' => mb_substr((string) $msg['mid'], 0, 191), 'text' => mb_substr($text, 0, 4000), 'from_page' => $echo ? 1 : 0, 'created_at' => $ts]);
                $n++;
                if (!$echo) {
                    self::updateDraft($bid, $psid);
                }
            }
        }
        return $n;
    }

    /** কাস্টমারের শেষ ৪৮ ঘণ্টার মেসেজ থেকে খসড়া বানাই/আপডেট করি */
    public static function updateDraft(int $bid, string $psid): ?int
    {
        $since = date('Y-m-d H:i:s', time() - 48 * 3600);
        $msgs = DB::all('SELECT text FROM messenger_messages WHERE business_id = ? AND psid = ? AND from_page = 0 AND created_at >= ? ORDER BY id DESC LIMIT 12', [$bid, $psid, $since]);
        if (!$msgs) {
            return null;
        }
        $texts = array_reverse(array_column($msgs, 'text'));
        $p = OrderParser::parse(implode("\n", $texts));
        $draft = DB::one("SELECT * FROM messenger_drafts WHERE business_id = ? AND psid = ? AND status = 'pending' ORDER BY id DESC LIMIT 1", [$bid, $psid]);
        $phone = $p['phone'] ? Phone::normalize((string) $p['phone']) : null;
        if (!$phone && !$draft) {
            return null; // নম্বর না দেওয়া পর্যন্ত শুধু মেসেজ জমা থাকে
        }
        $data = [
            'last_text' => mb_substr(end($texts) ?: '', 0, 2000),
            'messages' => count($texts),
            'updated_at' => now(),
        ];
        // নতুন মেসেজে যা পাওয়া গেল তা বসাই; ফাঁকা পেলে আগেরটা থাকে
        foreach (['name' => 120, 'address' => 2000, 'district' => 60, 'product' => 255] as $k => $max) {
            if (trim((string) ($p[$k] ?? '')) !== '') {
                $data[$k] = mb_substr(trim((string) $p[$k]), 0, $max);
            }
        }
        if ($phone) {
            $data['phone'] = $phone;
        }
        if (!empty($p['alt_phone']) && ($alt = Phone::normalize((string) $p['alt_phone']))) {
            $data['alt_phone'] = $alt;
        }
        if (!empty($p['qty'])) {
            $data['qty'] = (int) $p['qty'];
        }
        if (!empty($p['amount'])) {
            $data['amount'] = (float) $p['amount'];
        }
        if ($draft) {
            DB::update('messenger_drafts', $data, ['id' => $draft['id']]);
            return (int) $draft['id'];
        }
        // এই নম্বরে গত ৭ দিনে অর্ডার হয়ে থাকলে নতুন খসড়া নয়
        if (DB::value("SELECT id FROM orders WHERE business_id = ? AND recipient_phone = ? AND status <> 'cancelled' AND created_at >= ?", [$bid, $phone, date('Y-m-d H:i:s', time() - 7 * 86400)])) {
            return null;
        }
        $id = DB::insert('messenger_drafts', $data + ['business_id' => $bid, 'psid' => mb_substr($psid, 0, 64), 'status' => 'pending', 'created_at' => now()]);
        $name = self::profileName($bid, $psid);
        if ($name) {
            DB::update('messenger_drafts', ['profile_name' => $name], ['id' => $id]);
        }
        Telegram::onMessengerDraft($bid, $id);
        return $id;
    }

    /** কাস্টমারের ফেসবুক নাম (পারলে) — না পেলেও সমস্যা নেই */
    public static function profileName(int $bid, string $psid): ?string
    {
        $token = (string) Settings::get($bid, 'messenger_page_token', '');
        if ($token === '') {
            return null;
        }
        $r = HttpClient::request('GET', self::GRAPH . '/' . rawurlencode($psid) . '?fields=name', ['Authorization' => 'Bearer ' . $token], null, 4);
        $n = $r['status'] === 200 ? trim((string) ($r['json']['name'] ?? '')) : '';
        return $n !== '' ? mb_substr($n, 0, 120) : null;
    }

    /** @return array{ok:bool,message:string,page?:string} */
    public static function test(int $bid): array
    {
        $token = (string) Settings::get($bid, 'messenger_page_token', '');
        if ($token === '') {
            return ['ok' => false, 'message' => 'আগে Page Access Token দিন'];
        }
        $saved = (string) Settings::get($bid, 'messenger_page_id', '');
        $r = HttpClient::request('GET', self::GRAPH . '/me?fields=id,name', ['Authorization' => 'Bearer ' . $token], null, 10);
        $name = '';
        if ($r['status'] === 200 && !empty($r['json']['id'])) {
            $id = (string) $r['json']['id'];
            $name = (string) ($r['json']['name'] ?? '');
            if ($saved === '') {
                Settings::set($bid, 'messenger_page_id', $id);
            } elseif ($saved !== $id) {
                return ['ok' => false, 'message' => 'টোকেনটা অন্য পেজের (' . $name . ') — Page ID মিলছে না'];
            }
        } elseif ((int) ($r['json']['error']['code'] ?? 0) === 100 && $saved !== '') {
            // পেজের নাম পড়তে pages_read_engagement লাগে — মেসেজের জন্য দরকার নেই, Page ID দিয়েই এগোই
            $id = $saved;
        } else {
            return ['ok' => false, 'message' => 'ফেসবুক টোকেন নিল না: ' . (string) ($r['json']['error']['message'] ?? $r['error'] ?? 'HTTP ' . $r['status'])];
        }
        $label = $name !== '' ? $name : 'Page ID ' . $id;
        // পেজকে অ্যাপের webhook-এ যুক্ত করি (messages আর echo)
        $s = HttpClient::request('POST', self::GRAPH . '/' . rawurlencode($id) . '/subscribed_apps?subscribed_fields=messages,message_echoes', ['Authorization' => 'Bearer ' . $token], null, 10);
        if ($s['status'] !== 200 || empty($s['json']['success'])) {
            return ['ok' => false, 'page' => $label, 'message' => 'পেজ পাওয়া গেছে (' . $label . '), কিন্তু মেসেজ শোনা চালু হয়নি: ' . (string) ($s['json']['error']['message'] ?? 'HTTP ' . $s['status'])];
        }
        return ['ok' => true, 'page' => $label, 'message' => 'সংযুক্ত: ' . $label . ' — এখন থেকে মেসেজ আসবে'];
    }

    /** একই নম্বরে অর্ডার হলে খসড়া বন্ধ */
    public static function markConverted(array $order): void
    {
        DB::run(
            "UPDATE messenger_drafts SET status = 'converted', order_id = ?, updated_at = ? WHERE business_id = ? AND phone = ? AND status = 'pending'",
            [$order['id'], now(), $order['business_id'], $order['recipient_phone']]
        );
    }
}
