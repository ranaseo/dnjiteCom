<?php
declare(strict_types=1);

namespace App\Services\Couriers;

use App\Core\HttpClient;
use App\Services\Settings;

/**
 * Steadfast Courier (packzy) মার্চেন্ট API।
 * হেডার: Api-Key, Secret-Key। বাল্ক বুকিং-এ একবারে সর্বোচ্চ ৫০০ পার্সেল।
 * সতর্কতা: create কল টাইমআউট হলে আবার পাঠানো হয় না — ডাবল বুকিং এড়াতে।
 */
final class SteadfastDriver implements CourierDriver
{
    public const DEFAULT_BASE = 'https://portal.packzy.com/api/v1';

    public function __construct(private int $businessId)
    {
    }

    public function key(): string
    {
        return 'steadfast';
    }

    public function label(): string
    {
        return 'Steadfast';
    }

    public function isConfigured(): bool
    {
        return (bool) (Settings::get($this->businessId, 'steadfast_api_key') && Settings::get($this->businessId, 'steadfast_secret_key'));
    }

    private function base(): string
    {
        return rtrim((string) Settings::get($this->businessId, 'steadfast_base_url', self::DEFAULT_BASE), '/');
    }

    private function headers(): array
    {
        return [
            'Api-Key' => (string) Settings::get($this->businessId, 'steadfast_api_key'),
            'Secret-Key' => (string) Settings::get($this->businessId, 'steadfast_secret_key'),
        ];
    }

    public function book(array $orders): array
    {
        $results = [];
        foreach (array_chunk($orders, 500) as $chunk) {
            $payload = [];
            $byInvoice = [];
            foreach ($chunk as $o) {
                $payload[] = $this->payload($o);
                $byInvoice[$o['invoice']] = (int) $o['id'];
            }
            if (count($chunk) === 1) {
                $r = HttpClient::request('POST', $this->base() . '/create_order', $this->headers(), $payload[0], 60);
                $oid = (int) $chunk[0]['id'];
                $c = $r['json']['consignment'] ?? null;
                if ($r['status'] === 200 && is_array($c) && !empty($c['consignment_id'])) {
                    $results[$oid] = ['ok' => true, 'consignment_id' => (string) $c['consignment_id'], 'tracking_code' => $c['tracking_code'] ?? null, 'courier_status' => $c['status'] ?? 'in_review'];
                } else {
                    $results[$oid] = ['ok' => false, 'error' => self::error($r)];
                }
                continue;
            }
            $r = HttpClient::request('POST', $this->base() . '/create_order/bulk-order/extended', $this->headers(), $payload, 120);
            $rows = $r['json']['data'] ?? null;
            if ($r['status'] !== 200 || !is_array($rows)) {
                foreach ($chunk as $o) {
                    $results[(int) $o['id']] = ['ok' => false, 'error' => self::error($r)];
                }
                continue;
            }
            foreach ($rows as $row) {
                $oid = $byInvoice[$row['invoice'] ?? ''] ?? null;
                if ($oid === null) {
                    continue;
                }
                if (($row['status'] ?? '') === 'success' && !empty($row['consignment_id'])) {
                    $results[$oid] = ['ok' => true, 'consignment_id' => (string) $row['consignment_id'], 'tracking_code' => $row['tracking_code'] ?? null, 'courier_status' => 'in_review'];
                } else {
                    $err = $row['error'] ?? 'বুক হয়নি';
                    $results[$oid] = ['ok' => false, 'error' => is_array($err) ? implode('; ', $err) : (string) $err];
                }
            }
            foreach ($chunk as $o) {
                $results[(int) $o['id']] ??= ['ok' => false, 'error' => 'Steadfast উত্তরে এই অর্ডার পাওয়া যায়নি'];
            }
        }
        return $results;
    }

    private function payload(array $o): array
    {
        $items = array_map(fn($i) => $i['name'] . ' x' . $i['qty'], $o['items'] ?? []);
        return array_filter([
            'invoice' => (string) $o['invoice'],
            'recipient_name' => mb_substr((string) $o['recipient_name'], 0, 100),
            'recipient_phone' => (string) $o['recipient_phone'],
            'recipient_address' => mb_substr((string) $o['recipient_address'], 0, 250),
            'cod_amount' => (float) $o['cod_amount'],
            'note' => $o['courier_note'] ?: null,
            'item_description' => $items ? mb_substr(implode(', ', $items), 0, 250) : null,
        ], fn($v) => $v !== null);
    }

    public function status(array $shipment): array
    {
        $r = HttpClient::request('GET', $this->base() . '/status_by_cid/' . rawurlencode((string) $shipment['consignment_id']), $this->headers());
        $s = $r['json']['delivery_status'] ?? null;
        if ($r['status'] !== 200 || !is_string($s)) {
            return ['ok' => false, 'error' => self::error($r)];
        }
        return ['ok' => true, 'courier_status' => $s, 'status' => StatusMap::steadfast($s)];
    }

    public function customerHistory(string $phone): array
    {
        $r = HttpClient::request('GET', $this->base() . '/fraud_check/score/' . rawurlencode($phone), $this->headers());
        $j = $r['json'];
        if ($r['status'] !== 200 || !is_array($j)) {
            return ['ok' => false, 'error' => self::error($r)];
        }
        $delivered = (int) ($j['delivered_count'] ?? 0);
        $cancelled = (int) ($j['cancelled_count'] ?? 0);
        return [
            'ok' => true,
            'delivered' => $delivered,
            'cancelled' => $cancelled,
            'total' => $delivered + $cancelled,
            'extra' => array_intersect_key($j, array_flip(['score', 'level', 'reasons', 'doubtful_reports', 'total_reports', 'delivery_ratio', 'volume_band', 'fraud_categories'])),
        ];
    }

    public function trackingUrl(array $shipment): ?string
    {
        return !empty($shipment['tracking_code']) ? 'https://steadfast.com.bd/t/' . rawurlencode((string) $shipment['tracking_code']) : null;
    }

    public static function error(array $r): string
    {
        if ($r['error']) {
            return 'সংযোগ সমস্যা: ' . $r['error'];
        }
        $j = $r['json'] ?? [];
        $msg = $j['message'] ?? $j['error'] ?? null;
        if (isset($j['errors']) && is_array($j['errors'])) {
            $msg = implode('; ', array_map(fn($e) => is_array($e) ? implode(', ', $e) : (string) $e, $j['errors']));
        }
        return match ($r['status']) {
            401 => 'Steadfast API কী ভুল (বারবার ভুল চেষ্টা করলে ১ ঘণ্টা লক হয়)',
            429 => 'Steadfast রেট লিমিট — কিছুক্ষণ পর চেষ্টা করুন',
            default => 'Steadfast: ' . ($msg ?: ('HTTP ' . $r['status'])),
        };
    }
}
