<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;
use App\Services\Couriers\Couriers;

/**
 * ওয়েবসাইট থেকে আসা অর্ডারের অবস্থা আর ট্র্যাকিং কোড ওয়েবসাইটেই ফেরত পাঠায়।
 * যে সাইট এটা চায় সে নিজে জানায়: স্টোরের Secret দিয়ে সই করে "shop.connect" পাঠায়, সাথে status_url।
 * না জানালে (যেমন সাধারণ WooCommerce) কিছুই পাঠানো হয় না।
 */
final class SiteStatus
{
    /** সাইট থেকে আসা ঠিকানা বসায়; খালি দিলে বন্ধ। @return bool চালু হলো কি না */
    public static function connect(array $integration, string $url): bool
    {
        $ok = self::validUrl($url);
        DB::update('integrations', ['status_url' => $ok ? $url : null], ['id' => $integration['id']]);
        return $ok;
    }

    /** শুধু সাধারণ ডোমেইন: IP, পোর্ট, localhost বা ভেতরের নাম নয় */
    public static function validUrl(string $url): bool
    {
        return strlen($url) <= 255
            && preg_match('#^https://([a-z0-9-]+\.)+[a-z]{2,}(/[A-Za-z0-9/_.-]*)?$#', $url) === 1
            && preg_match('#^https://[^/]*\.(local|internal|localhost|test|invalid)(/|$)#', $url) !== 1;
    }

    public static function onEvent(array $order): void
    {
        if (empty($order['integration_id']) || (string) ($order['external_id'] ?? '') === '') {
            return;
        }
        $bid = (int) $order['business_id'];
        if (!DB::value("SELECT id FROM integrations WHERE id = ? AND business_id = ? AND is_active = 1 AND status_url IS NOT NULL", [$order['integration_id'], $bid])) {
            return;
        }
        // একই অবস্থা আবার আসতে পারে (কনফার্ম → হোল্ড → কনফার্ম), তাই ref-এ সময়ও থাকে
        Outbox::push($bid, 'site', ['order_id' => (int) $order['id']], 'order:' . $order['id'] . ':site:' . $order['status'] . ':' . (int) (microtime(true) * 1000));
    }

    public static function registerHandler(): void
    {
        Outbox::register('site', function (array $payload, int $bid): array {
            $order = DB::one('SELECT * FROM orders WHERE id = ? AND business_id = ?', [(int) ($payload['order_id'] ?? 0), $bid]);
            return $order ? self::send($order) : ['ok' => true, 'error' => null];
        });
    }

    /** সবসময় এখনকার অবস্থা যায়, জমার সময়েরটা নয় — দেরিতে গেলেও পুরোনো খবর যায় না */
    private static function send(array $order): array
    {
        $int = DB::one('SELECT * FROM integrations WHERE id = ? AND business_id = ? AND is_active = 1', [$order['integration_id'], $order['business_id']]);
        if (!$int || empty($int['status_url'])) {
            return ['ok' => true, 'error' => null];
        }
        $body = json_encode(self::data($order), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $r = HttpClient::request('POST', (string) $int['status_url'], [
            'Content-Type' => 'application/json',
            'X-DNJIT-Signature' => base64_encode(hash_hmac('sha256', (string) $body, WooImporter::secretFor($int), true)),
        ], $body, 10);
        if ($r['status'] === 200 && ($r['json']['ok'] ?? false) === true) {
            return ['ok' => true, 'error' => null];
        }
        return ['ok' => false, 'error' => $r['error'] ?: 'HTTP ' . $r['status'], 'permanent' => in_array($r['status'], [401, 404, 410], true)];
    }

    /** @return array<string,mixed> */
    public static function data(array $order): array
    {
        $s = DB::one("SELECT * FROM shipments WHERE order_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$order['id']]);
        return [
            'order' => (string) $order['external_id'],
            'invoice' => (string) $order['invoice'],
            'status' => (string) $order['status'],
            'shipment' => $s ? [
                'courier' => (string) $s['courier'],
                'status' => (string) $s['status'],
                'consignment_id' => (string) ($s['consignment_id'] ?? ''),
                'tracking_code' => (string) ($s['tracking_code'] ?? ''),
                'tracking_url' => (string) (Couriers::make((string) $s['courier'], (int) $s['business_id'])->trackingUrl($s) ?? ''),
                'cod' => (float) $s['cod_expected'],
            ] : null,
            'at' => (int) (microtime(true) * 1000),
        ];
    }
}
