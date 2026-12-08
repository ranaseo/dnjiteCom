<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\DB;

/**
 * WooCommerce webhook (order.created / order.updated) থেকে অর্ডার আনে।
 * WooCommerce প্রতিটা webhook-এ X-WC-Webhook-Signature পাঠায় = base64(HMAC-SHA256(body, secret))।
 */
final class WooImporter
{
    public static function verify(string $raw, ?string $signature, string $secret): bool
    {
        if (!$signature || $secret === '') {
            return false;
        }
        return hash_equals(base64_encode(hash_hmac('sha256', $raw, $secret, true)), $signature);
    }

    public static function secretFor(array $integration): string
    {
        return (string) ($integration['secret'] ? Crypto::decrypt($integration['secret']) : '');
    }

    /** @return array{action:string,order_id:?int,message:string} */
    public static function handle(array $integration, array $p): array
    {
        $bid = (int) $integration['business_id'];
        $extId = isset($p['id']) ? (string) $p['id'] : null;
        if ($extId === null) {
            return ['action' => 'ignored', 'order_id' => null, 'message' => 'no order id'];
        }
        $existing = DB::one('SELECT * FROM orders WHERE business_id = ? AND integration_id = ? AND external_id = ?', [$bid, $integration['id'], $extId]);
        $wooStatus = (string) ($p['status'] ?? '');

        if ($existing) {
            // Woo-তে বাতিল হলে এখানেও বাতিল (যদি এখনো কুরিয়ারে না গিয়ে থাকে)
            if (in_array($wooStatus, ['cancelled', 'failed', 'refunded'], true) && in_array($existing['status'], ['new', 'confirmed', 'hold'], true)) {
                DB::update('orders', ['status' => 'cancelled', 'updated_at' => now()], ['id' => $existing['id']]);
                Events::orderStatusChanged((int) $existing['id'], (string) $existing['status'], 'cancelled');
                return ['action' => 'cancelled', 'order_id' => (int) $existing['id'], 'message' => 'cancelled from Woo'];
            }
            return ['action' => 'exists', 'order_id' => (int) $existing['id'], 'message' => 'already imported'];
        }
        if (in_array($wooStatus, ['cancelled', 'failed', 'refunded', 'trash', 'checkout-draft'], true)) {
            return ['action' => 'ignored', 'order_id' => null, 'message' => "status $wooStatus"];
        }

        $ship = $p['shipping'] ?? [];
        $bill = $p['billing'] ?? [];
        $name = trim(($ship['first_name'] ?? '') . ' ' . ($ship['last_name'] ?? '')) ?: trim(($bill['first_name'] ?? '') . ' ' . ($bill['last_name'] ?? ''));
        $phone = Phone::normalize($ship['phone'] ?? '') ?? Phone::normalize($bill['phone'] ?? '');
        $addrSrc = !empty($ship['address_1']) ? $ship : $bill;
        $address = implode(', ', array_filter([
            $addrSrc['address_1'] ?? '', $addrSrc['address_2'] ?? '', $addrSrc['city'] ?? '', self::stateName($addrSrc['state'] ?? ''),
        ], fn($x) => trim((string) $x) !== ''));
        if (!$phone) {
            return ['action' => 'rejected', 'order_id' => null, 'message' => 'invalid phone'];
        }

        $items = [];
        foreach ($p['line_items'] ?? [] as $li) {
            $sku = trim((string) ($li['sku'] ?? ''));
            $product = $sku !== '' ? DB::one('SELECT id FROM products WHERE business_id = ? AND sku = ?', [$bid, $sku]) : null;
            $qty = max(1, (int) ($li['quantity'] ?? 1));
            $items[] = [
                'product_id' => $product['id'] ?? null,
                'name' => (string) ($li['name'] ?? 'পণ্য'),
                'qty' => $qty,
                'price' => round((float) ($li['total'] ?? 0) / $qty, 2),
            ];
        }
        if (!$items) {
            $items[] = ['name' => 'ওয়েবসাইট অর্ডার #' . ($p['number'] ?? $extId), 'qty' => 1, 'price' => (float) ($p['total'] ?? 0) - (float) ($p['shipping_total'] ?? 0)];
        }
        $paid = in_array($wooStatus, ['processing', 'completed'], true) && ($p['payment_method'] ?? 'cod') !== 'cod' ? (float) ($p['total'] ?? 0) : 0.0;

        try {
            $orderId = self::createOrder($bid, $integration, $p, $extId, $name, $phone, $address, $items, $paid);
        } catch (\PDOException $e) {
            // order.created আর order.updated একসাথে এলে দ্বিতীয়টা অনন্য-সূচিতে আটকায় — সেটা আগেরটাই
            if (str_starts_with((string) $e->getCode(), '23')) {
                $dup = DB::one('SELECT id FROM orders WHERE integration_id = ? AND external_id = ?', [$integration['id'], $extId]);
                if ($dup) {
                    return ['action' => 'exists', 'order_id' => (int) $dup['id'], 'message' => 'already imported'];
                }
            }
            throw $e;
        }
        DB::update('integrations', ['last_received_at' => now()], ['id' => $integration['id']]);
        return ['action' => 'created', 'order_id' => $orderId, 'message' => 'ok'];
    }

    private static function createOrder(int $bid, array $integration, array $p, string $extId, string $name, string $phone, string $address, array $items, float $paid): int
    {
        return OrderService::create($bid, [
            'recipient_name' => $name ?: 'গ্রাহক',
            'recipient_phone' => $phone,
            'recipient_address' => $address ?: '—',
            'delivery_charge' => (float) ($p['shipping_total'] ?? 0),
            'discount' => (float) ($p['discount_total'] ?? 0),
            'advance_paid' => $paid,
            'note' => trim('Woo #' . ($p['number'] ?? $extId) . ' ' . ($p['customer_note'] ?? '')),
        ], $items, 'woocommerce', $extId, (int) $integration['id']);
    }

    /** WooCommerce-এর বাংলাদেশি জেলা কোড (BD-13 ইত্যাদি) নয়, সাধারণ নাম থাকলে সেটাই রাখি */
    private static function stateName(string $state): string
    {
        return preg_match('/^BD-\d+$/', $state) ? '' : $state;
    }
}
