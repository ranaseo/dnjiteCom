<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Services\Couriers\Couriers;
use App\Services\Couriers\StatusMap;

final class ShipmentService
{
    /**
     * কনফার্ম অর্ডারগুলো কুরিয়ারে বুক করে।
     * @return array{booked:int,failed:array<int,string>,skipped:array<int,string>}
     */
    public static function book(int $businessId, array $orderIds, string $courier): array
    {
        $driver = Couriers::make($courier, $businessId);
        if (!$driver->isConfigured()) {
            throw new \RuntimeException($driver->label() . '-এর API সেটিংস দেওয়া হয়নি');
        }
        $orders = [];
        $skipped = [];
        foreach (array_unique(array_map('intval', $orderIds)) as $id) {
            $o = OrderService::find($businessId, $id);
            if (!$o) {
                continue;
            }
            if ($o['status'] !== 'confirmed') {
                $skipped[$id] = $o['invoice'] . ': শুধু কনফার্ম অর্ডার বুক করা যায় (এখন ' . OrderStatus::label($o['status']) . ')';
                continue;
            }
            $blocked = DB::value('SELECT is_blocked FROM customers WHERE id = ?', [$o['customer_id']]);
            if ((int) $blocked === 1) {
                $skipped[$id] = $o['invoice'] . ': গ্রাহক ব্লক করা';
                continue;
            }
            $orders[$id] = $o;
        }
        if (!$orders) {
            return ['booked' => 0, 'failed' => [], 'skipped' => $skipped];
        }

        $results = $driver->book(array_values($orders));
        $booked = 0;
        $failed = [];
        foreach ($orders as $id => $o) {
            $r = $results[$id] ?? ['ok' => false, 'error' => 'উত্তর পাওয়া যায়নি'];
            if (!$r['ok']) {
                $failed[$id] = $o['invoice'] . ': ' . ($r['error'] ?? 'ব্যর্থ');
                continue;
            }
            DB::transaction(function () use ($businessId, $o, $r, $courier) {
                $sid = DB::insert('shipments', [
                    'business_id' => $businessId,
                    'order_id' => $o['id'],
                    'courier' => $courier,
                    'consignment_id' => $r['consignment_id'],
                    'tracking_code' => $r['tracking_code'] ?? null,
                    'status' => 'pending',
                    'courier_status' => $r['courier_status'] ?? null,
                    'cod_expected' => $o['cod_amount'],
                    'charge' => $r['charge'] ?? 0,
                    'booked_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::insert('shipment_events', ['shipment_id' => $sid, 'status' => 'pending', 'courier_status' => $r['courier_status'] ?? null, 'source' => 'booking', 'payload' => null, 'created_at' => now()]);
                DB::update('orders', ['status' => 'booked', 'updated_at' => now()], ['id' => $o['id']]);
                StockService::deductForOrder($o);
                Activity::log('order.booked', 'order', (int) $o['id'], ['courier' => $courier, 'consignment_id' => $r['consignment_id']], $businessId);
            });
            Events::orderBooked((int) $o['id']);
            SmsService::forOrder((int) $o['id'], 'booked');
            $booked++;
        }
        return ['booked' => $booked, 'failed' => $failed, 'skipped' => $skipped];
    }

    /**
     * কুরিয়ারের নতুন অবস্থা বসায়। একই অবস্থা আবার এলে কিছু করে না (webhook ডুপ্লিকেট নিরাপদ)।
     */
    public static function applyStatus(array $shipment, string $status, ?string $courierStatus, string $source, array $payload = [], ?float $codCollected = null, ?float $charge = null): bool
    {
        $shipment = DB::one('SELECT * FROM shipments WHERE id = ?', [$shipment['id']]) ?? $shipment;
        $same = $shipment['status'] === $status
            && ($courierStatus === null || $shipment['courier_status'] === $courierStatus)
            && ($codCollected === null || (float) $shipment['cod_collected'] === $codCollected)
            && ($charge === null || (float) $shipment['charge'] === $charge);
        if ($same) {
            return false;
        }
        // চূড়ান্ত অবস্থা থেকে পেছনে যাওয়া আটকাই (দেরিতে আসা webhook)
        if (StatusMap::isFinal($shipment['status']) && !StatusMap::isFinal($status)) {
            return false;
        }
        DB::transaction(function () use ($shipment, $status, $courierStatus, $source, $payload, $codCollected, $charge) {
            $upd = ['status' => $status, 'updated_at' => now()];
            if ($courierStatus !== null) {
                $upd['courier_status'] = mb_substr($courierStatus, 0, 60);
            }
            if ($codCollected !== null) {
                $upd['cod_collected'] = $codCollected;
            } elseif ($status === 'delivered' && $shipment['cod_collected'] === null) {
                $upd['cod_collected'] = $shipment['cod_expected'];
            } elseif ($status === 'returned') {
                $upd['cod_collected'] = 0;
            }
            if ($charge !== null) {
                $upd['charge'] = $charge;
            }
            if (StatusMap::isFinal($status) && !$shipment['delivered_at']) {
                $upd['delivered_at'] = now();
            }
            if ($status === 'returned' && (float) $shipment['return_charge'] == 0.0) {
                $bid = (int) $shipment['business_id'];
                $upd['return_charge'] = (float) Settings::get($bid, 'return_charge_' . $shipment['courier'], Settings::get($bid, 'default_return_charge', '0'));
            }
            DB::update('shipments', $upd, ['id' => $shipment['id']]);
            DB::insert('shipment_events', [
                'shipment_id' => $shipment['id'], 'status' => $status, 'courier_status' => $courierStatus,
                'source' => $source, 'payload' => $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null, 'created_at' => now(),
            ]);

            $order = DB::one('SELECT * FROM orders WHERE id = ?', [$shipment['order_id']]);
            if ($order) {
                $orderStatus = StatusMap::orderStatus($status);
                DB::update('orders', ['status' => $orderStatus, 'updated_at' => now()], ['id' => $order['id']]);
                // বুকিং বাতিল (পিকআপের আগে) — পণ্য দোকানেই আছে, তাই স্টক এখনই ফেরত।
                // রিটার্ন হলে নয়: পণ্য হাতে পেয়ে "রিটার্ন" পেজ থেকে গ্রহণ করলে তবেই স্টকে যোগ হয়।
                if ($status === 'cancelled') {
                    StockService::restoreForOrder($order, 'booking_cancelled');
                }
                $oid = (int) $order['id'];
                $from = (string) $order['status'];
                DB::afterCommit(fn() => Events::orderStatusChanged($oid, $from, $orderStatus));
            }
        });
        return true;
    }

    /**
     * চালু থাকা পার্সেলগুলোর অবস্থা কুরিয়ার থেকে টেনে আনে (cron বা বাটন থেকে)।
     * @return array{checked:int,changed:int,errors:int}
     */
    public static function sync(?int $businessId = null, int $limit = 200, int $minMinutes = 60): array
    {
        $params = [date('Y-m-d H:i:s', time() - $minMinutes * 60)];
        $where = "status NOT IN ('delivered','partial','returned','cancelled') AND consignment_id IS NOT NULL AND (last_synced_at IS NULL OR last_synced_at < ?)";
        if ($businessId) {
            $where .= ' AND business_id = ?';
            $params[] = $businessId;
        }
        $rows = DB::all("SELECT * FROM shipments WHERE $where ORDER BY CASE WHEN last_synced_at IS NULL THEN 0 ELSE 1 END, last_synced_at ASC LIMIT " . (int) $limit, $params);
        $checked = $changed = $errors = 0;
        foreach ($rows as $s) {
            $driver = Couriers::make($s['courier'], (int) $s['business_id']);
            if (!$driver->isConfigured()) {
                continue;
            }
            $r = $driver->status($s);
            $checked++;
            DB::update('shipments', ['last_synced_at' => now()], ['id' => $s['id']]);
            if (!$r['ok']) {
                $errors++;
                continue;
            }
            if (self::applyStatus($s, $r['status'], $r['courier_status'] ?? null, 'sync', [], null, $r['charge'] ?? null)) {
                $changed++;
            }
        }
        return ['checked' => $checked, 'changed' => $changed, 'errors' => $errors];
    }
}
