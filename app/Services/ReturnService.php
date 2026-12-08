<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

/**
 * রিটার্ন: কুরিয়ার "রিটার্ন" বা "আংশিক ডেলিভারি" দেখালে এখানে একটা অপেক্ষমাণ রিটার্ন তৈরি হয়।
 * পণ্য হাতে পেলে "গ্রহণ" করলে তবেই ভালো পণ্য স্টকে যোগ হয়; নষ্টগুলো আলাদা গোনা থাকে।
 */
final class ReturnService
{
    public const STATUSES = ['pending' => 'আসার পথে', 'received' => 'হাতে পেয়েছি'];

    public static function open(array $order, ?array $shipment = null, ?string $reason = null): void
    {
        if (DB::value('SELECT id FROM returns WHERE order_id = ?', [$order['id']])) {
            return;
        }
        $shipment ??= DB::one("SELECT * FROM shipments WHERE order_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$order['id']]);
        try {
            DB::insert('returns', [
                'business_id' => $order['business_id'],
                'order_id' => $order['id'],
                'shipment_id' => $shipment['id'] ?? null,
                'status' => 'pending',
                'reason' => $reason !== null ? mb_substr($reason, 0, 250) : ($shipment['courier_status'] ?? null),
                'return_charge' => (float) ($shipment['return_charge'] ?? 0),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\PDOException $e) {
            if (!str_starts_with((string) $e->getCode(), '23')) {
                throw $e;
            }
        }
    }

    /**
     * পণ্য হাতে পাওয়া।
     * @param array<int,int> $goodQty order_item_id => কতগুলো ভালো অবস্থায় ফেরত এসেছে (বাকি নষ্ট/হারানো)
     */
    public static function receive(int $businessId, int $returnId, array $goodQty, ?string $note = null): void
    {
        DB::transaction(function () use ($businessId, $returnId, $goodQty, $note) {
            $ret = DB::one('SELECT * FROM returns WHERE id = ? AND business_id = ?', [$returnId, $businessId]);
            if (!$ret) {
                throw new \RuntimeException('রিটার্ন পাওয়া যায়নি');
            }
            if ($ret['status'] === 'received') {
                throw new \RuntimeException('এই রিটার্ন আগেই গ্রহণ করা হয়েছে');
            }
            $order = DB::one('SELECT * FROM orders WHERE id = ?', [$ret['order_id']]);
            $restocked = $damaged = 0;
            foreach (DB::all('SELECT * FROM order_items WHERE order_id = ?', [$ret['order_id']]) as $item) {
                $max = (int) $item['qty'];
                $good = max(0, min($max, (int) ($goodQty[(int) $item['id']] ?? $max)));
                if ($item['product_id'] && (int) $order['stock_deducted'] === 1 && $good > 0) {
                    StockService::move($businessId, (int) $item['product_id'], $good, 'return', $order['invoice']);
                }
                $restocked += $good;
                $damaged += $max - $good;
            }
            DB::update('returns', [
                'status' => 'received', 'restocked_qty' => $restocked, 'damaged_qty' => $damaged,
                'note' => $note !== null && $note !== '' ? $note : $ret['note'],
                'received_at' => now(), 'received_by' => Auth::id(), 'updated_at' => now(),
            ], ['id' => $returnId]);
            // পুরো অর্ডার ফেরত এসে স্টকে উঠে গেলে আর "কাটা" নেই
            if ($order['status'] === 'returned') {
                DB::update('orders', ['stock_deducted' => 0], ['id' => $order['id']]);
            }
            Activity::log('return.received', 'order', (int) $order['id'], ['restocked' => $restocked, 'damaged' => $damaged], $businessId);
        });
    }
}
