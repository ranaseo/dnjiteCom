<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * আসল লাভ = বিক্রি − ক্রয়মূল্য − কুরিয়ার চার্জ − রিটার্ন চার্জ − অন্যান্য খরচ
 * সময়কাল ধরা হয় পার্সেল যেদিন চূড়ান্ত হয়েছে (ডেলিভারড/রিটার্ন) সেই দিন থেকে।
 * আংশিক ডেলিভারিতে বিক্রি = আসলে আদায় হওয়া টাকা + অগ্রিম; ক্রয়মূল্য পুরোটা ধরা হয় (রক্ষণশীল হিসাব)।
 */
final class ProfitService
{
    public const EXPENSE_CATEGORIES = [
        'ads' => 'বিজ্ঞাপন (ফেসবুক/গুগল)',
        'packaging' => 'প্যাকেজিং',
        'salary' => 'বেতন',
        'rent' => 'ভাড়া',
        'utility' => 'বিদ্যুৎ/ইন্টারনেট',
        'sms' => 'SMS/কল',
        'transport' => 'যাতায়াত',
        'other' => 'অন্যান্য',
    ];

    /**
     * @return array{sales:float,cogs:float,courier:float,returns:float,expenses:float,expense_by_category:array<string,float>,net:float,delivered:int,partial:int,returned:int,return_rate:?float,gross:float}
     */
    public static function summary(int $businessId, string $from, string $to): array
    {
        $fromTs = $from . ' 00:00:00';
        $toTs = $to . ' 23:59:59';
        $rows = DB::all(
            "SELECT s.status, s.charge, s.return_charge, s.cod_collected, o.total, o.advance_paid, o.id AS order_id
             FROM shipments s JOIN orders o ON o.id = s.order_id
             WHERE s.business_id = ? AND s.status IN ('delivered','partial','returned') AND s.delivered_at BETWEEN ? AND ?",
            [$businessId, $fromTs, $toTs]
        );
        $sales = $cogs = $courier = $returns = 0.0;
        $delivered = $partial = $returned = 0;
        $soldOrderIds = [];
        $basis = AccountingService::saleBasis($businessId);
        foreach ($rows as $r) {
            $courier += (float) $r['charge'];
            if ($r['status'] === 'returned') {
                $returned++;
                $returns += (float) $r['return_charge'];
                continue;
            }
            if ($r['status'] === 'partial') {
                $partial++;
                if ($basis === 'delivered') {
                    $sales += (float) ($r['cod_collected'] ?? 0) + (float) $r['advance_paid'];
                }
            } else {
                $delivered++;
                if ($basis === 'delivered') {
                    $sales += (float) $r['total'];
                }
            }
            if ($basis === 'delivered') {
                $soldOrderIds[] = (int) $r['order_id'];
            }
        }
        if ($basis !== 'delivered') {
            // কনফার্ম/অর্ডারের দিন ধরে বিক্রি; রিটার্ন আর বাতিল বিক্রি নয়
            [$dateCol, $statusSql] = $basis === 'confirmed'
                ? ['COALESCE(o.confirmed_at, o.created_at)', "o.status IN ('confirmed','booked','in_transit','delivered','partial')"]
                : ['o.created_at', "o.status NOT IN ('cancelled','returned')"];
            foreach (DB::all(
                "SELECT o.id, o.status, o.total, o.advance_paid,
                    (SELECT s2.cod_collected FROM shipments s2 WHERE s2.order_id = o.id AND s2.status = 'partial' ORDER BY s2.id DESC LIMIT 1) AS cod_collected
                 FROM orders o WHERE o.business_id = ? AND $statusSql AND $dateCol BETWEEN ? AND ?",
                [$businessId, $fromTs, $toTs]
            ) as $o) {
                $sales += $o['status'] === 'partial' && $o['cod_collected'] !== null ? (float) $o['cod_collected'] + (float) $o['advance_paid'] : (float) $o['total'];
                $soldOrderIds[] = (int) $o['id'];
            }
        }
        if ($soldOrderIds) {
            foreach (array_chunk($soldOrderIds, 500) as $chunk) {
                $cogs += (float) DB::value('SELECT COALESCE(SUM(qty * cost_at_sale), 0) FROM order_items WHERE order_id IN (' . implode(',', $chunk) . ')');
            }
        }
        $byCat = [];
        foreach (DB::all('SELECT category, SUM(amount) AS total FROM expenses WHERE business_id = ? AND spent_on BETWEEN ? AND ? GROUP BY category', [$businessId, $from, $to]) as $e) {
            $byCat[$e['category']] = (float) $e['total'];
        }
        $expenses = array_sum($byCat);
        $finished = $delivered + $partial + $returned;
        $gross = $sales - $cogs;
        $ads = AccountingService::adSpend($businessId, $from, $to);
        $adsAll = $ads['total'] + (float) ($byCat['ads'] ?? 0);
        $placed = (int) DB::value("SELECT COUNT(*) FROM orders WHERE business_id = ? AND status <> 'cancelled' AND created_at BETWEEN ? AND ?", [$businessId, $fromTs, $toTs]);
        return [
            'sales' => round($sales, 2),
            'cogs' => round($cogs, 2),
            'gross' => round($gross, 2),
            'courier' => round($courier, 2),
            'returns' => round($returns, 2),
            'expenses' => round($expenses, 2),
            'expense_by_category' => $byCat,
            'ad_spend' => $ads['total'],
            'ad_by_platform' => $ads['by_platform'],
            'ads_total' => round($adsAll, 2),
            'roas' => $adsAll > 0 ? round($sales / $adsAll, 2) : null,
            'orders' => $placed,
            'cpa' => $adsAll > 0 && $placed > 0 ? round($adsAll / $placed, 2) : null,
            'sold' => count($soldOrderIds),
            'basis' => $basis,
            'net' => round($gross - $courier - $returns - $expenses - $ads['total'], 2),
            'delivered' => $delivered,
            'partial' => $partial,
            'returned' => $returned,
            'return_rate' => $finished > 0 ? round($returned * 100 / $finished, 1) : null,
        ];
    }

    /**
     * প্রতিদিনের বিজ্ঞাপন খরচ আর সেদিন আসা অর্ডার, পাশাপাশি (নতুন দিন আগে)।
     * অর্ডার ধরা হয় যেদিন এসেছে সেদিনে, কারণ বিজ্ঞাপনের ফল দেখতে সেটাই লাগে; বাতিল অর্ডার বাদ।
     * left = পণ্যের দাম − কেনা দাম − বিজ্ঞাপন (কুরিয়ার, রিটার্ন আর অন্য খরচ বাদে)
     * @return array{rows:list<array<string,mixed>>,total:array<string,mixed>,no_cost:bool}
     */
    public static function adsDaily(int $bid, string $from, string $to): array
    {
        $ts = [$bid, $from . ' 00:00:00', $to . ' 23:59:59'];
        $zero = ['orders' => 0, 'value' => 0.0, 'goods' => 0.0, 'cost' => 0.0, 'usd' => 0.0, 'ads' => 0.0];
        $by = [];
        foreach (DB::all('SELECT ' . DB::dateExpr('created_at') . " AS d, COUNT(*) AS n, SUM(total) AS v, SUM(total - delivery_charge) AS g FROM orders WHERE business_id = ? AND created_at BETWEEN ? AND ? AND status <> 'cancelled' GROUP BY d", $ts) as $r) {
            $by[$r['d']] = ['orders' => (int) $r['n'], 'value' => (float) $r['v'], 'goods' => (float) $r['g']] + $zero;
        }
        $noCost = false;
        foreach (DB::all('SELECT ' . DB::dateExpr('o.created_at') . " AS d, SUM(i.qty * i.cost_at_sale) AS c, SUM(CASE WHEN COALESCE(i.cost_at_sale, 0) = 0 THEN 1 ELSE 0 END) AS z FROM orders o JOIN order_items i ON i.order_id = o.id WHERE o.business_id = ? AND o.created_at BETWEEN ? AND ? AND o.status <> 'cancelled' GROUP BY d", $ts) as $r) {
            $by[$r['d']]['cost'] = (float) $r['c'];
            $noCost = $noCost || (int) $r['z'] > 0;
        }
        foreach (DB::all("SELECT spent_on AS d, SUM(CASE WHEN currency = 'USD' THEN amount ELSE 0 END) AS u, SUM(amount_bdt) AS t FROM ad_spends WHERE business_id = ? AND spent_on BETWEEN ? AND ? GROUP BY spent_on", [$bid, $from, $to]) as $r) {
            $d = substr((string) $r['d'], 0, 10);
            $by[$d] = ['usd' => (float) $r['u'], 'ads' => (float) $r['t']] + ($by[$d] ?? $zero);
        }
        $calc = fn(array $x) => $x + ['cpa' => $x['ads'] > 0 && $x['orders'] > 0 ? $x['ads'] / $x['orders'] : null, 'roas' => $x['ads'] > 0 ? round($x['value'] / $x['ads'], 2) : null, 'left' => $x['goods'] - $x['cost'] - $x['ads']];
        $rows = [];
        $sum = $zero;
        for ($t = strtotime($to); $t >= strtotime($from); $t = strtotime('-1 day', $t)) {
            $x = ($by[date('Y-m-d', $t)] ?? []) + $zero;
            foreach ($zero as $k => $_) {
                $sum[$k] += $x[$k];
            }
            $rows[] = ['date' => date('Y-m-d', $t)] + $calc($x);
        }
        return ['rows' => $rows, 'total' => $calc($sum), 'no_cost' => $noCost];
    }

    /** দিনভিত্তিক অর্ডার ও ডেলিভারি (ড্যাশবোর্ডের চার্টের জন্য) */
    public static function daily(int $businessId, int $days = 14): array
    {
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $orders = [];
        foreach (DB::all('SELECT ' . DB::dateExpr('created_at') . " AS d, COUNT(*) AS c FROM orders WHERE business_id = ? AND created_at >= ? AND status != 'cancelled' GROUP BY d", [$businessId, $from . ' 00:00:00']) as $r) {
            $orders[$r['d']] = (int) $r['c'];
        }
        $done = [];
        foreach (DB::all('SELECT ' . DB::dateExpr('delivered_at') . " AS d, SUM(CASE WHEN status IN ('delivered','partial') THEN 1 ELSE 0 END) AS ok, SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) AS ret FROM shipments WHERE business_id = ? AND delivered_at >= ? GROUP BY d", [$businessId, $from . ' 00:00:00']) as $r) {
            $done[$r['d']] = ['ok' => (int) $r['ok'], 'ret' => (int) $r['ret']];
        }
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', strtotime("$from +$i days"));
            $out[] = ['date' => $d, 'orders' => $orders[$d] ?? 0, 'delivered' => $done[$d]['ok'] ?? 0, 'returned' => $done[$d]['ret'] ?? 0];
        }
        return $out;
    }
}
