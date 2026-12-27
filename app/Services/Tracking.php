<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * Server-side কনভার্সন ট্র্যাকিং: অর্ডার কনফার্ম বা ডেলিভারড হলে Meta Conversions API,
 * TikTok Events API আর GA4 Measurement Protocol-এ ইভেন্ট পাঠায়।
 * ব্রাউজারের পিক্সেল যা দেখে না (ফোনে কনফার্ম, আসলে ডেলিভারি হলো কি না), সেই তথ্য বিজ্ঞাপনে ফেরত যায়।
 * ব্যক্তিগত তথ্য (ফোন, নাম, জেলা) পাঠানোর আগে SHA-256 করা হয়, যেমন প্ল্যাটফর্মগুলো চায়।
 */
final class Tracking
{
    public const PLATFORMS = ['meta' => 'Meta (Facebook)', 'tiktok' => 'TikTok', 'ga4' => 'Google Analytics 4'];
    public const TRIGGERS = ['confirmed' => 'অর্ডার কনফার্ম হলে', 'delivered' => 'ডেলিভারি হলে'];
    public const DEFAULT_EVENTS = [
        'meta' => ['confirmed' => '', 'delivered' => 'Purchase'],
        'tiktok' => ['confirmed' => '', 'delivered' => 'CompletePayment'],
        'ga4' => ['confirmed' => '', 'delivered' => 'purchase'],
    ];

    public static function registerHandlers(): void
    {
        Outbox::register('meta', fn(array $p, int $bid) => self::sendMeta($bid, $p));
        Outbox::register('tiktok', fn(array $p, int $bid) => self::sendTiktok($bid, $p));
        Outbox::register('ga4', fn(array $p, int $bid) => self::sendGa4($bid, $p));
    }

    public static function configured(int $bid, string $platform): bool
    {
        return match ($platform) {
            'meta' => Settings::get($bid, 'meta_pixel_id', '') !== '' && Settings::get($bid, 'meta_capi_token', '') !== '',
            'tiktok' => Settings::get($bid, 'tiktok_pixel_code', '') !== '' && Settings::get($bid, 'tiktok_access_token', '') !== '',
            'ga4' => Settings::get($bid, 'ga4_on', '1') === '1' && Settings::get($bid, 'ga4_measurement_id', '') !== '' && Settings::get($bid, 'ga4_api_secret', '') !== '',
            default => false,
        };
    }

    public static function eventName(int $bid, string $platform, string $trigger): string
    {
        return trim((string) Settings::get($bid, "{$platform}_event_{$trigger}", self::DEFAULT_EVENTS[$platform][$trigger] ?? ''));
    }

    /** অর্ডারের অবস্থা বদলালে Events থেকে ডাকা হয় */
    public static function onStatus(array $order, string $to): void
    {
        $trigger = match ($to) {
            'confirmed' => 'confirmed',
            'delivered', 'partial' => 'delivered',
            default => null,
        };
        if ($trigger === null) {
            return;
        }
        $bid = (int) $order['business_id'];
        foreach (array_keys(self::PLATFORMS) as $platform) {
            if (!self::configured($bid, $platform)) {
                continue;
            }
            $event = self::eventName($bid, $platform, $trigger);
            if ($event === '') {
                continue;
            }
            Outbox::push($bid, $platform, self::snapshot($order, $event, $trigger), "order:{$order['id']}:{$trigger}");
        }
    }

    /** পাঠানোর মুহূর্তের অর্ডার-তথ্য (পরে অর্ডার এডিট হলেও ইভেন্ট একই থাকে) */
    public static function snapshot(array $order, string $event, string $trigger): array
    {
        $items = DB::all('SELECT oi.name, oi.qty, oi.price, p.sku FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?', [$order['id']]);
        $value = (float) $order['total'];
        if ($trigger === 'delivered' && $order['status'] === 'partial') {
            $collected = DB::value("SELECT cod_collected FROM shipments WHERE order_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$order['id']]);
            if ($collected !== null) {
                $value = (float) $collected + (float) $order['advance_paid'];
            }
        }
        $district = (string) (DB::value('SELECT district FROM customers WHERE id = ?', [$order['customer_id']]) ?? '');
        return [
            'event' => $event,
            'event_id' => 'dnjit-' . $order['id'] . '-' . $trigger,
            'time' => time(),
            'order_id' => (int) $order['id'],
            'invoice' => (string) $order['invoice'],
            'value' => round($value, 2),
            'currency' => 'BDT',
            'phone' => (string) $order['recipient_phone'],
            'name' => (string) $order['recipient_name'],
            'district' => $district,
            'customer_id' => (int) $order['customer_id'],
            'items' => array_map(fn($i) => [
                'id' => (string) ($i['sku'] ?: mb_substr((string) $i['name'], 0, 60)),
                'name' => (string) $i['name'],
                'qty' => (int) $i['qty'],
                'price' => (float) $i['price'],
            ], $items),
        ];
    }

    // ---------------------------------------------------------------- হ্যাশিং

    public static function hash(string $v): string
    {
        return hash('sha256', mb_strtolower(trim($v)));
    }

    /** 01XXXXXXXXX → 8801XXXXXXXXX (Meta চায় দেশের কোডসহ, + ছাড়া) */
    public static function intlPhone(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone) ?? '';
        return str_starts_with($d, '0') ? '88' . $d : $d;
    }

    private static function firstName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        return (string) ($parts[0] ?? '');
    }

    // ---------------------------------------------------------------- Meta

    public static function metaBody(int $bid, array $p, ?string $testCode = null): array
    {
        $user = [
            'ph' => [self::hash(self::intlPhone($p['phone']))],
            'country' => [self::hash('bd')],
            'external_id' => [self::hash('dnjit-' . $bid . '-' . $p['phone'])],
        ];
        if (($fn = self::firstName($p['name'])) !== '' && !in_array($fn, ['গ্রাহক', 'TEST'], true)) {
            $user['fn'] = [self::hash($fn)];
        }
        if ($p['district'] !== '') {
            $user['ct'] = [self::hash(str_replace(' ', '', $p['district']))];
        }
        $body = [
            'data' => [[
                'event_name' => $p['event'],
                'event_time' => (int) $p['time'],
                'event_id' => $p['event_id'],
                'action_source' => 'system_generated',
                'user_data' => $user,
                'custom_data' => [
                    'currency' => $p['currency'],
                    'value' => $p['value'],
                    'order_id' => $p['invoice'],
                    'content_type' => 'product',
                    'contents' => array_map(fn($i) => ['id' => $i['id'], 'quantity' => $i['qty'], 'item_price' => $i['price']], $p['items']),
                    'num_items' => array_sum(array_column($p['items'], 'qty')),
                ],
            ]],
        ];
        $testCode ??= (string) Settings::get($bid, 'meta_test_code', '');
        if ($testCode !== '') {
            $body['test_event_code'] = $testCode;
        }
        return $body;
    }

    /** @return array{ok:bool,error:?string,permanent?:bool} */
    public static function sendMeta(int $bid, array $p, ?string $testCode = null): array
    {
        $pixel = preg_replace('/\D+/', '', (string) Settings::get($bid, 'meta_pixel_id', '')) ?? '';
        $token = (string) Settings::get($bid, 'meta_capi_token', '');
        if ($pixel === '' || $token === '') {
            return ['ok' => false, 'error' => 'Meta Pixel ID বা Access Token নেই', 'permanent' => true];
        }
        $r = HttpClient::request('POST', "https://graph.facebook.com/v21.0/{$pixel}/events?access_token=" . rawurlencode($token), [], self::metaBody($bid, $p, $testCode), 15);
        if ($r['status'] >= 200 && $r['status'] < 300 && isset($r['json']['events_received'])) {
            return ['ok' => true, 'error' => null];
        }
        $msg = (string) ($r['json']['error']['message'] ?? $r['error'] ?? ('HTTP ' . $r['status']));
        // টোকেন/অনুমতি/প্যারামিটারের ভুল আবার পাঠালেও ঠিক হবে না
        return ['ok' => false, 'error' => 'Meta: ' . $msg, 'permanent' => $r['status'] >= 400 && $r['status'] < 500 && $r['status'] !== 429];
    }

    // ---------------------------------------------------------------- TikTok

    public static function tiktokBody(int $bid, array $p, ?string $testCode = null): array
    {
        $body = [
            'event_source' => 'web',
            'event_source_id' => (string) Settings::get($bid, 'tiktok_pixel_code', ''),
            'data' => [[
                'event' => $p['event'],
                'event_time' => (int) $p['time'],
                'event_id' => $p['event_id'],
                'user' => [
                    'phone' => self::hash('+' . self::intlPhone($p['phone'])),
                    'external_id' => self::hash('dnjit-' . $bid . '-' . $p['phone']),
                ],
                'properties' => [
                    'currency' => $p['currency'],
                    'value' => $p['value'],
                    'order_id' => $p['invoice'],
                    'content_type' => 'product',
                    'contents' => array_map(fn($i) => ['content_id' => $i['id'], 'content_name' => $i['name'], 'quantity' => $i['qty'], 'price' => $i['price']], $p['items']),
                ],
            ]],
        ];
        $testCode ??= (string) Settings::get($bid, 'tiktok_test_code', '');
        if ($testCode !== '') {
            $body['test_event_code'] = $testCode;
        }
        return $body;
    }

    public static function sendTiktok(int $bid, array $p, ?string $testCode = null): array
    {
        $token = (string) Settings::get($bid, 'tiktok_access_token', '');
        if ($token === '' || Settings::get($bid, 'tiktok_pixel_code', '') === '') {
            return ['ok' => false, 'error' => 'TikTok Pixel Code বা Access Token নেই', 'permanent' => true];
        }
        $r = HttpClient::request('POST', 'https://business-api.tiktok.com/open_api/v1.3/event/track/', ['Access-Token' => $token], self::tiktokBody($bid, $p, $testCode), 15);
        if ($r['status'] === 200 && (int) ($r['json']['code'] ?? -1) === 0) {
            return ['ok' => true, 'error' => null];
        }
        $code = (int) ($r['json']['code'] ?? 0);
        return ['ok' => false, 'error' => 'TikTok: ' . ($r['json']['message'] ?? $r['error'] ?? ('HTTP ' . $r['status'])), 'permanent' => in_array($code, [40001, 40002, 40100, 40105], true)];
    }

    // ---------------------------------------------------------------- GA4

    public static function ga4Body(int $bid, array $p): array
    {
        // ব্রাউজারের GA client_id আমাদের কাছে নেই — ফোন থেকে স্থায়ী একটা আইডি বানাই, একই গ্রাহক একই আইডি পায়
        $h = hash('sha256', 'dnjit-' . $bid . '-' . $p['phone']);
        $cid = hexdec(substr($h, 0, 8)) . '.' . hexdec(substr($h, 8, 8));
        return [
            'client_id' => $cid,
            'user_id' => substr($h, 0, 32),
            'events' => [[
                'name' => $p['event'],
                'params' => [
                    'transaction_id' => $p['invoice'],
                    'value' => $p['value'],
                    'currency' => $p['currency'],
                    'engagement_time_msec' => 1,
                    'items' => array_map(fn($i) => ['item_id' => $i['id'], 'item_name' => $i['name'], 'price' => $i['price'], 'quantity' => $i['qty']], $p['items']),
                ],
            ]],
        ];
    }

    public static function sendGa4(int $bid, array $p, bool $debug = false): array
    {
        $mid = trim((string) Settings::get($bid, 'ga4_measurement_id', ''));
        $secret = (string) Settings::get($bid, 'ga4_api_secret', '');
        if ($mid === '' || $secret === '') {
            return ['ok' => false, 'error' => 'GA4 Measurement ID বা API Secret নেই', 'permanent' => true];
        }
        $url = 'https://www.google-analytics.com/' . ($debug ? 'debug/' : '') . 'mp/collect?measurement_id=' . rawurlencode($mid) . '&api_secret=' . rawurlencode($secret);
        $r = HttpClient::request('POST', $url, [], self::ga4Body($bid, $p), 15);
        if ($debug) {
            $msgs = $r['json']['validationMessages'] ?? null;
            if ($r['status'] === 200 && $msgs === []) {
                return ['ok' => true, 'error' => null];
            }
            return ['ok' => false, 'error' => 'GA4: ' . ($msgs[0]['description'] ?? $r['error'] ?? ('HTTP ' . $r['status']))];
        }
        // আসল endpoint কিছু যাচাই করে না — ২xx মানেই গ্রহণ
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return ['ok' => true, 'error' => null];
        }
        return ['ok' => false, 'error' => 'GA4: ' . ($r['error'] ?? ('HTTP ' . $r['status']))];
    }

    /** সেটিংস পেজের "পরীক্ষা" বোতাম: নমুনা ইভেন্ট, যতটা সম্ভব টেস্ট-মোডে */
    public static function test(int $bid, string $platform): array
    {
        $sample = [
            'event' => self::eventName($bid, $platform, 'delivered') ?: self::DEFAULT_EVENTS[$platform]['delivered'],
            'event_id' => 'dnjit-test-' . time(), 'time' => time(), 'order_id' => 0, 'invoice' => 'TEST-' . date('His'),
            'value' => 1000.0, 'currency' => 'BDT', 'phone' => '01700000000', 'name' => 'Test', 'district' => 'Dhaka', 'customer_id' => 0,
            'items' => [['id' => 'TEST-1', 'name' => 'Test product', 'qty' => 1, 'price' => 1000.0]],
        ];
        return match ($platform) {
            'meta' => Settings::get($bid, 'meta_test_code', '') === ''
                ? ['ok' => false, 'error' => 'আগে Meta Events Manager → Test events থেকে "Test event code" বসিয়ে সেভ করুন, নইলে পরীক্ষার ইভেন্ট আসল রিপোর্টে ঢুকে যাবে।']
                : self::sendMeta($bid, $sample),
            'tiktok' => Settings::get($bid, 'tiktok_test_code', '') === ''
                ? ['ok' => false, 'error' => 'আগে TikTok Events Manager → Test events থেকে "Test event code" বসিয়ে সেভ করুন।']
                : self::sendTiktok($bid, $sample),
            'ga4' => self::sendGa4($bid, $sample, true),
            default => ['ok' => false, 'error' => 'অজানা প্ল্যাটফর্ম'],
        };
    }
}
