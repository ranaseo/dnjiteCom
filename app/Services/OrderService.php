<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

final class OrderService
{
    public const SOURCES = [
        'phone' => 'ফোন',
        'facebook' => 'ফেসবুক/মেসেঞ্জার',
        'whatsapp' => 'WhatsApp',
        'instagram' => 'Instagram',
        'website' => 'ওয়েবসাইট',
        'woocommerce' => 'WooCommerce',
        'pos' => 'দোকান (POS)',
        'other' => 'অন্যান্য',
    ];

    public static function nextInvoice(int $businessId): string
    {
        return DB::transaction(function () use ($businessId) {
            $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) Settings::get($businessId, 'invoice_prefix', 'DNJ')) ?: 'DNJ');
            $seq = (int) Settings::get($businessId, 'invoice_seq', '1000');
            do {
                $seq++;
                $inv = $prefix . $seq;
            } while (DB::value('SELECT 1 FROM orders WHERE business_id = ? AND invoice = ?', [$businessId, $inv]));
            Settings::set($businessId, 'invoice_seq', (string) $seq);
            return $inv;
        });
    }

    public static function upsertCustomer(int $businessId, string $name, string $phone, string $address, ?string $district = null): int
    {
        $existing = DB::one('SELECT id FROM customers WHERE business_id = ? AND phone = ?', [$businessId, $phone]);
        if ($existing) {
            DB::update('customers', array_filter(['name' => $name ?: null, 'address' => $address ?: null, 'district' => $district, 'updated_at' => now()], fn($v) => $v !== null), ['id' => $existing['id']]);
            return (int) $existing['id'];
        }
        return DB::insert('customers', [
            'business_id' => $businessId, 'name' => $name ?: 'গ্রাহক', 'phone' => $phone, 'address' => $address,
            'district' => $district, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param array{recipient_name:string,recipient_phone:string,recipient_address:string,delivery_charge?:float,discount?:float,advance_paid?:float,note?:?string,courier_note?:?string,pathao_city_id?:?int,pathao_zone_id?:?int,pathao_area_id?:?int} $data
     * @param array<int,array{product_id?:?int,name?:string,qty:int,price:float}> $items
     */
    public static function create(int $businessId, array $data, array $items, string $source = 'phone', ?string $externalId = null, ?int $integrationId = null, ?string $invoice = null): int
    {
        return DB::transaction(function () use ($businessId, $data, $items, $source, $externalId, $integrationId, $invoice) {
            $phone = Phone::normalize($data['recipient_phone']) ?? throw new \InvalidArgumentException('ফোন নম্বর সঠিক নয়');
            $district = OrderParser::detectDistrict($data['recipient_address']);
            $customerId = self::upsertCustomer($businessId, $data['recipient_name'], $phone, $data['recipient_address'], $district);
            $items = self::normalizeItems($businessId, $items);
            $totals = self::totals($items, (float) ($data['delivery_charge'] ?? 0), (float) ($data['discount'] ?? 0), (float) ($data['advance_paid'] ?? 0));
            $id = DB::insert('orders', [
                'business_id' => $businessId,
                'customer_id' => $customerId,
                'invoice' => $invoice ?? self::nextInvoice($businessId),
                'source' => array_key_exists($source, self::SOURCES) ? $source : 'other',
                'external_id' => $externalId,
                'integration_id' => $integrationId,
                'status' => 'new',
                'recipient_name' => $data['recipient_name'],
                'recipient_phone' => $phone,
                'recipient_address' => $data['recipient_address'],
                'pathao_city_id' => $data['pathao_city_id'] ?? null,
                'pathao_zone_id' => $data['pathao_zone_id'] ?? null,
                'pathao_area_id' => $data['pathao_area_id'] ?? null,
                'note' => $data['note'] ?? null,
                'courier_note' => $data['courier_note'] ?? null,
                'created_by' => Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ] + $totals);
            self::saveItems($id, $items);
            Activity::log('order.created', 'order', $id, ['source' => $source], $businessId);
            DB::afterCommit(fn() => Events::orderCreated($id));
            return $id;
        });
    }

    public static function update(array $order, array $data, array $items): void
    {
        if (!in_array($order['status'], ['new', 'confirmed', 'hold'], true)) {
            throw new \RuntimeException('কুরিয়ারে বুক হওয়া অর্ডার এডিট করা যাবে না');
        }
        DB::transaction(function () use ($order, $data, $items) {
            $bid = (int) $order['business_id'];
            $phone = Phone::normalize($data['recipient_phone']) ?? throw new \InvalidArgumentException('ফোন নম্বর সঠিক নয়');
            $district = OrderParser::detectDistrict($data['recipient_address']);
            $customerId = self::upsertCustomer($bid, $data['recipient_name'], $phone, $data['recipient_address'], $district);
            $items = self::normalizeItems($bid, $items);
            $totals = self::totals($items, (float) ($data['delivery_charge'] ?? 0), (float) ($data['discount'] ?? 0), (float) ($data['advance_paid'] ?? 0));
            DB::update('orders', [
                'customer_id' => $customerId,
                'recipient_name' => $data['recipient_name'],
                'recipient_phone' => $phone,
                'recipient_address' => $data['recipient_address'],
                'pathao_city_id' => $data['pathao_city_id'] ?? null,
                'pathao_zone_id' => $data['pathao_zone_id'] ?? null,
                'pathao_area_id' => $data['pathao_area_id'] ?? null,
                'source' => array_key_exists($data['source'] ?? '', self::SOURCES) ? $data['source'] : $order['source'],
                'note' => $data['note'] ?? null,
                'courier_note' => $data['courier_note'] ?? null,
                'updated_at' => now(),
            ] + $totals, ['id' => $order['id']]);
            DB::delete('order_items', ['order_id' => $order['id']]);
            self::saveItems((int) $order['id'], $items);
            Activity::log('order.updated', 'order', (int) $order['id'], [], $bid);
        });
    }

    /** @return array{subtotal:float,delivery_charge:float,discount:float,advance_paid:float,total:float,cod_amount:float} */
    public static function totals(array $items, float $delivery, float $discount, float $advance): array
    {
        $subtotal = 0.0;
        foreach ($items as $i) {
            $subtotal += (int) $i['qty'] * (float) $i['price'];
        }
        $total = max(0.0, $subtotal + $delivery - $discount);
        return [
            'subtotal' => round($subtotal, 2),
            'delivery_charge' => round($delivery, 2),
            'discount' => round($discount, 2),
            'advance_paid' => round($advance, 2),
            'total' => round($total, 2),
            'cod_amount' => round(max(0.0, $total - $advance), 2),
        ];
    }

    /** পণ্য থেকে নাম ও ক্রয়মূল্য বসায়; খালি লাইন বাদ দেয় */
    private static function normalizeItems(int $businessId, array $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $qty = max(0, (int) ($i['qty'] ?? 0));
            $pid = !empty($i['product_id']) ? (int) $i['product_id'] : null;
            $product = $pid ? DB::one('SELECT * FROM products WHERE id = ? AND business_id = ?', [$pid, $businessId]) : null;
            $name = trim((string) ($i['name'] ?? '')) ?: ($product['name'] ?? '');
            if ($qty === 0 || $name === '') {
                continue;
            }
            $price = isset($i['price']) && $i['price'] !== '' ? (float) $i['price'] : (float) ($product['sale_price'] ?? 0);
            $out[] = [
                'product_id' => $product ? (int) $product['id'] : null,
                'name' => mb_substr($name, 0, 200),
                'qty' => $qty,
                'price' => $price,
                'cost_at_sale' => (float) ($i['cost_at_sale'] ?? $product['cost_price'] ?? 0),
            ];
        }
        if (!$out) {
            throw new \InvalidArgumentException('অন্তত একটা পণ্য দিন');
        }
        return $out;
    }

    private static function saveItems(int $orderId, array $items): void
    {
        foreach ($items as $i) {
            DB::insert('order_items', ['order_id' => $orderId] + $i);
        }
    }

    /** $sms = false: কনফার্মের সাথে সাথেই বুকিং হলে গ্রাহকের কাছে দুটো SMS না গিয়ে শুধু বুকিংয়েরটা যায় */
    public static function changeStatus(array $order, string $to, ?string $reason = null, bool $sms = true): void
    {
        $from = (string) $order['status'];
        if ($from === $to) {
            return;
        }
        if (!OrderStatus::canMove($from, $to)) {
            throw new \RuntimeException(sprintf('"%s" থেকে "%s" করা যাবে না', OrderStatus::label($from), OrderStatus::label($to)));
        }
        if (in_array($from, ['booked', 'in_transit'], true)) {
            // কুরিয়ারের অবস্থা হাতে বদলানো — শিপমেন্টেও লিখে রাখি
            $s = DB::one("SELECT * FROM shipments WHERE order_id = ? AND status NOT IN ('cancelled') ORDER BY id DESC LIMIT 1", [$order['id']]);
            if ($s) {
                $map = ['in_transit' => 'in_transit', 'delivered' => 'delivered', 'partial' => 'partial', 'returned' => 'returned'];
                ShipmentService::applyStatus($s, $map[$to], 'manual:' . $to, 'manual', ['reason' => $reason]);
                return;
            }
        }
        $upd = ['status' => $to, 'updated_at' => now()];
        if ($to === 'confirmed' && !$order['confirmed_at']) {
            $upd['confirmed_at'] = now();
        }
        DB::update('orders', $upd, ['id' => $order['id']]);
        Activity::log('order.status', 'order', (int) $order['id'], ['from' => $from, 'to' => $to, 'reason' => $reason], (int) $order['business_id']);
        if ($to === 'confirmed' && $sms) {
            SmsService::forOrder((int) $order['id'], 'confirmed');
        }
        $oid = (int) $order['id'];
        DB::afterCommit(fn() => Events::orderStatusChanged($oid, $from, $to));
    }

    /** একই নম্বরে গত ৩ দিনে খোলা অর্ডার আছে কি না */
    public static function duplicates(int $businessId, string $phone, ?int $excludeId = null): array
    {
        return DB::all(
            "SELECT id, invoice, status, total, created_at FROM orders WHERE business_id = ? AND recipient_phone = ? AND status IN ('new','confirmed','hold') AND created_at >= ? AND id != ? ORDER BY id DESC LIMIT 5",
            [$businessId, $phone, date('Y-m-d H:i:s', time() - 3 * 86400), $excludeId ?? 0]
        );
    }

    public static function find(int $businessId, int $id): ?array
    {
        $o = DB::one('SELECT * FROM orders WHERE id = ? AND business_id = ?', [$id, $businessId]);
        if ($o) {
            $o['items'] = DB::all('SELECT oi.*, p.weight_kg, p.sku FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?', [$id]);
        }
        return $o;
    }
}
