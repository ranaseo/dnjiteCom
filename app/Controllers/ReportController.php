<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Services\ProfitService;

final class ReportController
{
    public function profit(Request $req): string
    {
        $b = bid();
        $month = preg_match('/^\d{4}-\d{2}$/', $req->str('month')) ? $req->str('month') : date('Y-m');
        $from = "$month-01";
        $to = date('Y-m-t', strtotime($from));
        $summary = ProfitService::summary($b, $from, min($to, today()));
        // আগের ৬ মাসের তুলনা
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = date('Y-m', strtotime("$from -$i months"));
            $s = ProfitService::summary($b, "$m-01", date('Y-m-t', strtotime("$m-01")));
            $trend[] = ['month' => $m, 'sales' => $s['sales'], 'net' => $s['net'], 'return_rate' => $s['return_rate']];
        }
        // পণ্যভিত্তিক লাভ
        $products = DB::all(
            "SELECT oi.name, SUM(oi.qty) AS qty, SUM(oi.qty * oi.price) AS sales, SUM(oi.qty * oi.cost_at_sale) AS cost
             FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN shipments s ON s.order_id = o.id AND s.status = 'delivered'
             WHERE o.business_id = ? AND s.delivered_at BETWEEN ? AND ? GROUP BY oi.name ORDER BY (SUM(oi.qty * oi.price) - SUM(oi.qty * oi.cost_at_sale)) DESC LIMIT 20",
            [$b, "$from 00:00:00", "$to 23:59:59"]
        );
        $returnsByProduct = DB::all(
            "SELECT oi.name, COUNT(DISTINCT o.id) AS c FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN shipments s ON s.order_id = o.id AND s.status = 'returned'
             WHERE o.business_id = ? AND s.delivered_at BETWEEN ? AND ? GROUP BY oi.name ORDER BY c DESC LIMIT 10",
            [$b, "$from 00:00:00", "$to 23:59:59"]
        );
        $districts = DB::all(
            "SELECT COALESCE(c.district, 'অজানা') AS district,
                SUM(CASE WHEN s.status IN ('delivered','partial') THEN 1 ELSE 0 END) AS ok,
                SUM(CASE WHEN s.status = 'returned' THEN 1 ELSE 0 END) AS ret
             FROM shipments s JOIN orders o ON o.id = s.order_id LEFT JOIN customers c ON c.id = o.customer_id
             WHERE s.business_id = ? AND s.delivered_at BETWEEN ? AND ? GROUP BY COALESCE(c.district, 'অজানা') HAVING COUNT(*) > 0 ORDER BY ret DESC, ok DESC LIMIT 15",
            [$b, "$from 00:00:00", "$to 23:59:59"]
        );
        $daily = ProfitService::adsDaily($b, $from, min($to, today()));
        $fb = ['on' => \App\Services\FacebookAds::connected($b), 'at' => \App\Services\Settings::get($b, 'fbads_synced_at'), 'error' => \App\Services\Settings::get($b, 'fbads_error')];
        return view('reports/profit', compact('daily', 'fb') + compact('summary', 'trend', 'products', 'returnsByProduct', 'districts', 'month') + ['title' => 'লাভ-ক্ষতি']);
    }

    public function activity(Request $req): string
    {
        $rows = DB::all('SELECT a.*, u.name AS user_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.business_id = ? ORDER BY a.id DESC LIMIT 300', [bid()]);
        return view('reports/activity', ['title' => 'কার্যক্রম লগ', 'rows' => $rows]);
    }
}
