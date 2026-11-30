<?php
declare(strict_types=1);

namespace App\Services\Couriers;

use App\Core\HttpClient;
use App\Services\Settings;

/**
 * Pathao Courier মার্চেন্ট API (OAuth2 password grant)।
 * টোকেন সেটিংসে এনক্রিপ্ট করে রাখা হয়, মেয়াদ শেষ হলে refresh_token দিয়ে নতুন নেওয়া হয়।
 */
final class PathaoDriver implements CourierDriver
{
    public const LIVE_BASE = 'https://api-hermes.pathao.com';
    public const SANDBOX_BASE = 'https://courier-api-sandbox.pathao.com';
    public const MERCHANT_BASE = 'https://merchant.pathao.com';

    public function __construct(private int $businessId)
    {
    }

    public function key(): string
    {
        return 'pathao';
    }

    public function label(): string
    {
        return 'Pathao';
    }

    public function isConfigured(): bool
    {
        foreach (['pathao_client_id', 'pathao_client_secret', 'pathao_username', 'pathao_password', 'pathao_store_id'] as $k) {
            if (!Settings::get($this->businessId, $k)) {
                return false;
            }
        }
        return true;
    }

    private function base(): string
    {
        return Settings::get($this->businessId, 'pathao_sandbox') === '1' ? self::SANDBOX_BASE : self::LIVE_BASE;
    }

    /** বৈধ access token দেয়; দরকার হলে নতুন নেয়। ব্যর্থ হলে null */
    public function token(bool $force = false): ?string
    {
        $b = $this->businessId;
        $token = Settings::get($b, 'pathao_access_token');
        $exp = (int) Settings::get($b, 'pathao_token_expires_at', '0');
        if (!$force && $token && $exp > time() + 300) {
            return $token;
        }
        $refresh = Settings::get($b, 'pathao_refresh_token');
        $body = [
            'client_id' => (string) Settings::get($b, 'pathao_client_id'),
            'client_secret' => (string) Settings::get($b, 'pathao_client_secret'),
        ];
        $r = null;
        if ($refresh && !$force) {
            $r = HttpClient::request('POST', $this->base() . '/aladdin/api/v1/issue-token', [], $body + ['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
        }
        if ($r === null || empty($r['json']['access_token'])) {
            $r = HttpClient::request('POST', $this->base() . '/aladdin/api/v1/issue-token', [], $body + [
                'grant_type' => 'password',
                'username' => (string) Settings::get($b, 'pathao_username'),
                'password' => (string) Settings::get($b, 'pathao_password'),
            ]);
        }
        $j = $r['json'] ?? [];
        if (empty($j['access_token'])) {
            return null;
        }
        Settings::set($b, 'pathao_access_token', (string) $j['access_token']);
        if (!empty($j['refresh_token'])) {
            Settings::set($b, 'pathao_refresh_token', (string) $j['refresh_token']);
        }
        Settings::set($b, 'pathao_token_expires_at', (string) (time() + (int) ($j['expires_in'] ?? 3600)));
        return (string) $j['access_token'];
    }

    private function authed(string $method, string $url, mixed $body = null): array
    {
        $token = $this->token();
        if (!$token) {
            return ['status' => 401, 'body' => '', 'json' => ['message' => 'Pathao টোকেন পাওয়া যায়নি — client ID/secret, ইমেইল ও পাসওয়ার্ড দেখুন'], 'error' => null];
        }
        $r = HttpClient::request($method, $url, ['Authorization' => 'Bearer ' . $token], $body, 60);
        if ($r['status'] === 401 && ($token = $this->token(true))) {
            $r = HttpClient::request($method, $url, ['Authorization' => 'Bearer ' . $token], $body, 60);
        }
        return $r;
    }

    public function book(array $orders): array
    {
        $results = [];
        $storeId = (int) Settings::get($this->businessId, 'pathao_store_id');
        foreach ($orders as $o) {
            $qty = 0;
            $weight = 0.0;
            $names = [];
            foreach ($o['items'] ?? [] as $i) {
                $qty += (int) $i['qty'];
                $weight += (float) ($i['weight_kg'] ?? 0.5) * (int) $i['qty'];
                $names[] = $i['name'] . ' x' . $i['qty'];
            }
            $payload = array_filter([
                'store_id' => $storeId,
                'merchant_order_id' => (string) $o['invoice'],
                'recipient_name' => mb_substr((string) $o['recipient_name'], 0, 100),
                'recipient_phone' => (string) $o['recipient_phone'],
                'recipient_address' => mb_substr((string) $o['recipient_address'], 0, 220),
                'recipient_city' => $o['pathao_city_id'] ? (int) $o['pathao_city_id'] : null,
                'recipient_zone' => $o['pathao_zone_id'] ? (int) $o['pathao_zone_id'] : null,
                'recipient_area' => $o['pathao_area_id'] ? (int) $o['pathao_area_id'] : null,
                'delivery_type' => 48,
                'item_type' => 2,
                'special_instruction' => $o['courier_note'] ?: null,
                'item_quantity' => max(1, $qty),
                'item_weight' => max(0.5, round($weight, 1)),
                'amount_to_collect' => (int) round((float) $o['cod_amount']),
                'item_description' => $names ? mb_substr(implode(', ', $names), 0, 250) : null,
            ], fn($v) => $v !== null);
            $r = $this->authed('POST', $this->base() . '/aladdin/api/v1/orders', $payload);
            $d = $r['json']['data'] ?? null;
            if (in_array($r['status'], [200, 201], true) && is_array($d) && !empty($d['consignment_id'])) {
                $results[(int) $o['id']] = [
                    'ok' => true,
                    'consignment_id' => (string) $d['consignment_id'],
                    'tracking_code' => (string) $d['consignment_id'],
                    'courier_status' => $d['order_status'] ?? 'Pending',
                    'charge' => isset($d['delivery_fee']) ? (float) $d['delivery_fee'] : 0.0,
                ];
            } else {
                $results[(int) $o['id']] = ['ok' => false, 'error' => self::error($r)];
            }
        }
        return $results;
    }

    public function status(array $shipment): array
    {
        $cid = rawurlencode((string) $shipment['consignment_id']);
        $r = $this->authed('GET', $this->base() . "/aladdin/api/v1/orders/$cid/info");
        if ($r['status'] === 404) {
            $r = $this->authed('GET', $this->base() . "/aladdin/api/v1/orders/$cid");
        }
        $d = $r['json']['data'] ?? null;
        $s = is_array($d) ? ($d['order_status'] ?? $d['order_status_slug'] ?? null) : null;
        if ($r['status'] !== 200 || !is_string($s)) {
            return ['ok' => false, 'error' => self::error($r)];
        }
        return [
            'ok' => true,
            'courier_status' => $s,
            'status' => StatusMap::pathao($s),
            'charge' => isset($d['delivery_fee']) ? (float) $d['delivery_fee'] : null,
        ];
    }

    public function customerHistory(string $phone): array
    {
        $r = $this->authed('POST', self::MERCHANT_BASE . '/api/v1/user/success', ['phone' => $phone]);
        $d = $r['json']['data'] ?? null;
        if ($r['status'] !== 200 || !is_array($d)) {
            return ['ok' => false, 'error' => self::error($r)];
        }
        // উত্তরের গঠন বদলাতে পারে, তাই কয়েকটা সম্ভাব্য জায়গা থেকে সংখ্যা খুঁজি
        $c = $d['customer'] ?? $d;
        $total = (int) ($c['total_delivery'] ?? $c['total_deliveries'] ?? $c['total'] ?? 0);
        $success = (int) ($c['successful_delivery'] ?? $c['successful_deliveries'] ?? $c['success'] ?? 0);
        return [
            'ok' => true,
            'delivered' => $success,
            'cancelled' => max(0, $total - $success),
            'total' => $total,
            'extra' => array_intersect_key($d, array_flip(['customer_rating', 'fraud_reason', 'show_count'])),
        ];
    }

    /** শহর/জোন/এলাকার তালিকা (অর্ডার ফর্মের ড্রপডাউনের জন্য) */
    public function locations(string $type, int $parentId = 0): array
    {
        $path = match ($type) {
            'cities' => '/aladdin/api/v1/city-list',
            'zones' => "/aladdin/api/v1/cities/$parentId/zone-list",
            'areas' => "/aladdin/api/v1/zones/$parentId/area-list",
            default => throw new \InvalidArgumentException($type),
        };
        $r = $this->authed('GET', $this->base() . $path);
        return $r['json']['data']['data'] ?? [];
    }

    public function stores(): array
    {
        $r = $this->authed('GET', $this->base() . '/aladdin/api/v1/stores');
        return $r['json']['data']['data'] ?? [];
    }

    public function trackingUrl(array $shipment): ?string
    {
        return null;
    }

    public static function error(array $r): string
    {
        if ($r['error']) {
            return 'সংযোগ সমস্যা: ' . $r['error'];
        }
        $j = $r['json'] ?? [];
        $msg = $j['message'] ?? null;
        if (isset($j['errors']) && is_array($j['errors'])) {
            $parts = [];
            foreach ($j['errors'] as $field => $e) {
                $parts[] = $field . ': ' . (is_array($e) ? implode(', ', $e) : (string) $e);
            }
            $msg = trim(($msg ? $msg . ' — ' : '') . implode('; ', $parts));
        }
        return 'Pathao: ' . ($msg ?: ('HTTP ' . $r['status']));
    }
}
