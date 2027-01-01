<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * ড্যাশবোর্ডের "এখন যা করবেন": আজ হাত দেওয়ার মতো প্রতিটা কাজ, কত টাকা আটকে আছে, আর সামনের কয়েকটা সারি।
 * কাজ মানে এমন কিছু যা এখনই করা যায়। করা হয়ে গেলে (কনফার্ম, কল, বুকিং) নিজে থেকে তালিকা ছাড়ে,
 * তাই তালিকা সত্যিই খালি হতে পারে। যার যে অনুমতি নেই তার কাজ সে দেখে না।
 */
final class Todo
{
    private const ROWS = 3;
    /** এত দিনের বেশি পুরোনো "নতুন" অর্ডার আলাদা: আজকের কাজ নয়, গুছিয়ে ফেলার কাজ */
    private const STALE_DAYS = 3;
    /** বুকিংয়ের এত দিন পরেও ডেলিভারি না হলে খোঁজ নেওয়ার কাজ */
    private const PARCEL_DAYS = 5;
    private const RETURN_DAYS = 3;

    private const CONTACTED = "EXISTS (SELECT 1 FROM sms_logs m WHERE m.order_id = o.id AND m.status IN ('call','whatsapp','phone') AND m.created_at >= ?)";

    /**
     * @param callable(string):bool $can
     * @return array{tasks:array<string,array<string,mixed>>,jobs:int,stuck:float,done:array{confirmed:int,booked:int}}
     */
    public static function forShop(int $b, string $shop, callable $can): array
    {
        $day = today() . ' 00:00:00';
        $ago = fn(int $d) => date('Y-m-d H:i:s', time() - $d * 86400);
        $t = [];
        $stuck = 0.0;
        $add = function (string $key, ?array $sum, array $rows = []) use (&$t) {
            if ($sum && (int) $sum['c'] > 0) {
                $t[$key] = ['count' => (int) $sum['c'], 'money' => (float) $sum['t'], 'rows' => $rows];
            }
        };

        if ($can('orders.confirm')) {
            $stale = $ago(self::STALE_DAYS);
            // একই নম্বরে আজ কথা হয়ে গেলে নিচে, তারপর যে বেশি অপেক্ষায় আছে সে আগে
            $add('advance', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(adv_amount), 0) AS t FROM orders WHERE business_id = ? AND adv_status = 'pending' AND status IN ('new','confirmed','hold')", [$b]),
                DB::all("SELECT * FROM orders WHERE business_id = ? AND adv_status = 'pending' AND status IN ('new','confirmed','hold') ORDER BY id LIMIT " . self::ROWS, [$b]));
            $add('confirm', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(total), 0) AS t FROM orders WHERE business_id = ? AND status = 'new' AND created_at >= ?", [$b, $stale]),
                DB::all("SELECT o.* FROM orders o WHERE o.business_id = ? AND o.status = 'new' AND o.created_at >= ? ORDER BY CASE WHEN " . self::CONTACTED . ' THEN 1 ELSE 0 END, o.id LIMIT ' . self::ROWS, [$b, $stale, $day]));
            // আজ যাকে হোল্ডে রাখা হয়েছে বা কল করা হয়েছে, তাকে কাল মনে করানো হয়
            $add('hold', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(o.total), 0) AS t FROM orders o WHERE o.business_id = ? AND o.status = 'hold' AND o.updated_at < ? AND NOT " . self::CONTACTED, [$b, $day, $day]),
                DB::all("SELECT o.* FROM orders o WHERE o.business_id = ? AND o.status = 'hold' AND o.updated_at < ? AND NOT " . self::CONTACTED . ' ORDER BY o.id DESC LIMIT ' . self::ROWS, [$b, $day, $day]));
            $w = "FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.business_id = ? AND s.status IN ('pending','hold','in_transit') AND o.status IN ('booked','in_transit') AND (s.status = 'hold' OR s.booked_at < ?) AND NOT " . self::CONTACTED;
            $add('parcel', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(s.cod_expected), 0) AS t $w", [$b, $ago(self::PARCEL_DAYS), $day]),
                DB::all("SELECT o.*, s.courier, s.booked_at, s.status AS ship_status $w ORDER BY s.booked_at LIMIT " . self::ROWS, [$b, $ago(self::PARCEL_DAYS), $day]));
            $add('old', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(total), 0) AS t FROM orders WHERE business_id = ? AND status = 'new' AND created_at < ?", [$b, $stale]));
            if (isset($t['old'])) {
                $t['old']['to'] = substr($stale, 0, 10);
            }
        }
        if ($can('courier.book')) {
            $add('ship', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(total), 0) AS t FROM orders WHERE business_id = ? AND status = 'confirmed'", [$b]));
        }
        if ($can('orders.edit')) {
            $cut = IncompleteService::cutoff($b);
            $open = "FROM incomplete_orders WHERE business_id = ? AND status = 'open' AND contacted_at IS NULL AND updated_at <= ?";
            $add('incomplete', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(total), 0) AS t $open", [$b, $cut]),
                DB::all("SELECT id, name, phone, total, updated_at AS created_at $open ORDER BY updated_at DESC LIMIT " . self::ROWS, [$b, $cut]));
            $add('messenger', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(amount), 0) AS t FROM messenger_drafts WHERE business_id = ? AND status = 'pending'", [$b]));
            $add('whatsapp', DB::one('SELECT COUNT(*) AS c, 0 AS t FROM wa_chats WHERE business_id = ? AND unread > 0', [$b]));
        }
        if ($can('products.manage')) {
            $rows = self::stock($b);
            $add('stock', ['c' => count($rows), 't' => array_sum(array_column($rows, 'money'))], array_slice($rows, 0, self::ROWS));
            $add('returns', DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(o.subtotal), 0) AS t FROM returns r JOIN orders o ON o.id = r.order_id WHERE r.business_id = ? AND r.status = 'pending' AND r.created_at < ?", [$b, $ago(self::RETURN_DAYS)]));
        }
        if ($can('cod.manage')) {
            $cod = SettlementService::outstanding($b);
            $late = count(array_filter($cod['rows'], fn($r) => $r['is_overdue']));
            $add('cod', ['c' => $cod['overdue'] > 0 ? $late : 0, 't' => $cod['overdue']]);
            if (isset($t['cod'])) {
                $t['cod']['days'] = $cod['days'];
            }
        }

        // আটকে থাকা টাকা: এক অর্ডার দুবার নয়। সম্ভাব্য বিক্রি (অসম্পূর্ণ, মেসেঞ্জার), পুরোনো অর্ডার আর স্টকের অঙ্ক যোগ হয় না
        foreach (['confirm', 'hold', 'ship', 'parcel', 'cod'] as $k) {
            $stuck += $t[$k]['money'] ?? 0;
        }
        self::decorate($b, $shop, $t);
        $order = ['advance', 'confirm', 'ship', 'whatsapp', 'messenger', 'incomplete', 'hold', 'stock', 'parcel', 'cod', 'returns', 'old'];
        $t = array_merge(array_intersect_key(array_flip($order), $t), $t);
        return ['tasks' => $t, 'jobs' => count($t), 'stuck' => $stuck, 'done' => [
            'confirmed' => (int) DB::value('SELECT COUNT(*) FROM orders WHERE business_id = ? AND confirmed_at >= ?', [$b, $day]),
            'booked' => (int) DB::value("SELECT COUNT(*) FROM shipments WHERE business_id = ? AND booked_at >= ? AND status <> 'cancelled'", [$b, $day]),
        ]];
    }

    /**
     * যে পণ্যের স্টক বাড়ানো দরকার: অপেক্ষায় থাকা অর্ডারের জন্য যথেষ্ট নেই, অথবা শেষের দিকে আর গত ৩০ দিনে বিক্রি হয়েছে।
     * যে পণ্যে কখনো স্টক বসানোই হয়নি সেটা ধরা হয় না, নইলে তালিকা কোনোদিন খালি হতো না।
     * @return list<array<string,mixed>>
     */
    private static function stock(int $b): array
    {
        $rows = DB::all(
            "SELECT p.id, p.name, p.stock, p.low_stock_alert, w.qty AS need, w.orders, w.money FROM products p
             JOIN (SELECT i.product_id, COUNT(*) AS sold,
                          SUM(CASE WHEN o.status IN ('new','confirmed','hold') AND o.stock_deducted = 0 THEN i.qty ELSE 0 END) AS qty,
                          COUNT(DISTINCT CASE WHEN o.status IN ('new','confirmed','hold') AND o.stock_deducted = 0 THEN o.id END) AS orders,
                          SUM(CASE WHEN o.status IN ('new','confirmed','hold') AND o.stock_deducted = 0 THEN i.qty * i.price ELSE 0 END) AS money
                   FROM order_items i JOIN orders o ON o.id = i.order_id
                   WHERE o.business_id = ? AND o.created_at >= ? AND o.status <> 'cancelled' AND i.product_id IS NOT NULL GROUP BY i.product_id) w ON w.product_id = p.id
             WHERE p.business_id = ? AND p.is_active = 1 AND (p.stock < w.qty OR p.stock <= p.low_stock_alert)
               AND EXISTS (SELECT 1 FROM stock_movements m WHERE m.business_id = p.business_id AND m.product_id = p.id AND m.reason IN ('opening','purchase','adjust'))",
            [$b, date('Y-m-d H:i:s', time() - 30 * 86400), $b]
        );
        foreach ($rows as &$r) {
            $r['short'] = max(0, (int) $r['need'] - (int) $r['stock']);
            $r['money'] = $r['short'] > 0 ? (float) $r['money'] : 0.0; // স্টক থাকলে টাকা আটকে নেই
        }
        unset($r);
        usort($rows, fn($x, $y) => [$y['money'], $x['stock']] <=> [$x['money'], $y['stock']]);
        return $rows;
    }

    /** সারিগুলোর পাশে কল/WhatsApp আর ঝুঁকির চিহ্ন */
    private static function decorate(int $b, string $shop, array &$t): void
    {
        $orders = [];
        foreach (['advance', 'confirm', 'hold', 'parcel'] as $k) {
            foreach ($t[$k]['rows'] ?? [] as $o) {
                $orders[(int) $o['id']] = $o;
            }
        }
        $msgs = OrderMessage::forOrders($b, $shop, array_values($orders), AutoCall::latest($b, array_keys($orders)));
        foreach (['advance', 'confirm', 'hold', 'parcel'] as $k) {
            foreach ($t[$k]['rows'] ?? [] as $i => $o) {
                $t[$k]['rows'][$i]['msg'] = $msgs[(int) $o['id']];
                if ($k === 'confirm') {
                    $f = FraudService::check($b, (string) $o['recipient_phone'], false, false);
                    $t[$k]['rows'][$i]['risk'] = in_array($f['level'], ['caution', 'risky'], true) ? $f['level'] : null;
                }
            }
        }
    }
}
