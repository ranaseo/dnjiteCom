<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * SMS পাঠানো। যেকোনো বাংলাদেশি SMS গেটওয়ের HTTP API-র URL টেমপ্লেট সেটিংসে বসানো যায়, যেমন:
 *   https://api.sms.net.bd/sendsms?api_key={api_key}&msg={message}&to={to}
 * {to} হবে 8801XXXXXXXXX ফরম্যাটে। SMS বন্ধ থাকলে শুধু লগ হয়, পাঠানো হয় না।
 */
final class SmsService
{
    public const DEFAULT_TEMPLATES = [
        'confirmed' => 'প্রিয় {name}, {shop}-এ আপনার অর্ডার {invoice} কনফার্ম হয়েছে। মোট {amount} টাকা। ধন্যবাদ।',
        'booked' => 'আপনার অর্ডার {invoice} কুরিয়ারে পাঠানো হয়েছে। ট্র্যাকিং: {tracking}। পার্সেল নেওয়ার সময় {amount} টাকা দিন। - {shop}',
    ];

    public static function forOrder(int $orderId, string $event): void
    {
        $o = DB::one('SELECT o.*, b.name AS shop FROM orders o JOIN businesses b ON b.id = o.business_id WHERE o.id = ?', [$orderId]);
        if (!$o) {
            return;
        }
        $bid = (int) $o['business_id'];
        if (Settings::get($bid, 'sms_on_' . $event) !== '1') {
            return;
        }
        $tracking = (string) (DB::value('SELECT COALESCE(tracking_code, consignment_id) FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$orderId]) ?? '');
        $tpl = Settings::get($bid, 'sms_tpl_' . $event, self::DEFAULT_TEMPLATES[$event] ?? '');
        $msg = strtr((string) $tpl, [
            '{name}' => $o['recipient_name'],
            '{shop}' => $o['shop'],
            '{invoice}' => $o['invoice'],
            '{amount}' => (string) (0 + (float) $o['cod_amount']),
            '{tracking}' => $tracking,
        ]);
        self::send($bid, $o['recipient_phone'], $msg, $orderId);
    }

    public static function ready(int $businessId): bool
    {
        return Settings::get($businessId, 'sms_enabled') === '1' && Settings::get($businessId, 'sms_url', '') !== '';
    }

    public static function send(int $businessId, string $phone, string $message, ?int $orderId = null): bool
    {
        $url = (string) Settings::get($businessId, 'sms_url', '');
        $status = 'skipped';
        $response = null;
        if (Settings::get($businessId, 'sms_enabled') === '1' && $url !== '') {
            $to = '88' . (Phone::normalize($phone) ?? $phone);
            $final = strtr($url, [
                '{api_key}' => rawurlencode((string) Settings::get($businessId, 'sms_api_key', '')),
                '{sender_id}' => rawurlencode((string) Settings::get($businessId, 'sms_sender_id', '')),
                '{to}' => rawurlencode($to),
                '{message}' => rawurlencode($message),
            ]);
            $r = HttpClient::request('GET', $final, [], null, 20);
            $status = ($r['status'] >= 200 && $r['status'] < 300 && !$r['error']) ? 'sent' : 'failed';
            $response = mb_substr($r['error'] ?? $r['body'], 0, 500);
        }
        DB::insert('sms_logs', [
            'business_id' => $businessId, 'order_id' => $orderId, 'phone' => $phone, 'message' => $message,
            'status' => $status, 'response' => $response, 'created_at' => now(),
        ]);
        return $status === 'sent';
    }

    /** বাংলা SMS-এ ৭০ অক্ষরে এক পার্ট (৬৭ মাল্টিপার্টে) — খরচ বোঝার জন্য */
    public static function parts(string $message): int
    {
        $len = mb_strlen($message);
        $unicode = (bool) preg_match('/[^\x00-\x7F]/', $message);
        $single = $unicode ? 70 : 160;
        $multi = $unicode ? 67 : 153;
        return $len <= $single ? 1 : (int) ceil($len / $multi);
    }
}
