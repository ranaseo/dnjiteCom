<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

/**
 * স্টক: কুরিয়ারে বুক হলে কমে, রিটার্ন হলে ফেরত আসে। প্রতিটা পরিবর্তন stock_movements-এ থাকে।
 */
final class StockService
{
    public static function move(int $businessId, int $productId, int $qty, string $reason, ?string $reference = null): void
    {
        if ($qty === 0) {
            return;
        }
        DB::run('UPDATE products SET stock = stock + ?, updated_at = ? WHERE id = ? AND business_id = ?', [$qty, now(), $productId, $businessId]);
        DB::insert('stock_movements', [
            'business_id' => $businessId,
            'product_id' => $productId,
            'qty' => $qty,
            'reason' => $reason,
            'reference' => $reference,
            'user_id' => Auth::id(),
            'created_at' => now(),
        ]);
    }

    public static function deductForOrder(array $order): void
    {
        if ((int) $order['stock_deducted'] === 1) {
            return;
        }
        foreach (DB::all('SELECT product_id, qty FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$order['id']]) as $i) {
            self::move((int) $order['business_id'], (int) $i['product_id'], -(int) $i['qty'], 'sale', $order['invoice']);
        }
        DB::update('orders', ['stock_deducted' => 1], ['id' => $order['id']]);
    }

    public static function restoreForOrder(array $order, string $reason = 'return'): void
    {
        if ((int) $order['stock_deducted'] !== 1) {
            return;
        }
        foreach (DB::all('SELECT product_id, qty FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$order['id']]) as $i) {
            self::move((int) $order['business_id'], (int) $i['product_id'], (int) $i['qty'], $reason, $order['invoice']);
        }
        DB::update('orders', ['stock_deducted' => 0], ['id' => $order['id']]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function lowStock(int $businessId, int $limit = 10): array
    {
        return DB::all('SELECT id, name, sku, stock, low_stock_alert FROM products WHERE business_id = ? AND is_active = 1 AND stock <= low_stock_alert ORDER BY stock ASC LIMIT ' . (int) $limit, [$businessId]);
    }
}
