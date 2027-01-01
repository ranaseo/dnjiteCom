<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\OrderMessage;
use App\Services\ProfitService;
use App\Services\SettlementService;
use App\Services\SmsService;
use App\Services\Todo;

final class DashboardController
{
    public function index(Request $req): string
    {
        $b = bid();
        $today = today();
        $counts = [];
        foreach (DB::all('SELECT status, COUNT(*) AS c FROM orders WHERE business_id = ? GROUP BY status', [$b]) as $r) {
            $counts[$r['status']] = (int) $r['c'];
        }
        $todayOrders = (int) DB::value("SELECT COUNT(*) FROM orders WHERE business_id = ? AND created_at >= ? AND status != 'cancelled'", [$b, "$today 00:00:00"]);
        $todayValue = (float) DB::value("SELECT COALESCE(SUM(total),0) FROM orders WHERE business_id = ? AND created_at >= ? AND status != 'cancelled'", [$b, "$today 00:00:00"]);
        $monthFrom = date('Y-m-01');
        $profit = Auth::can('reports.profit') ? ProfitService::summary($b, $monthFrom, $today) : null;
        $cod = Auth::can('cod.manage') ? SettlementService::outstanding($b) : null;
        return view('dashboard/index', [
            'counts' => $counts,
            'todayOrders' => $todayOrders,
            'todayValue' => $todayValue,
            'profit' => $profit,
            'cod' => $cod,
            'daily' => ProfitService::daily($b, 14),
            'todo' => Todo::forShop($b, (string) business()['name'], fn(string $p) => Auth::can($p)),
            'msgTpls' => OrderMessage::templates($b), 'smsReady' => SmsService::ready($b),
            'recent' => DB::all('SELECT id, invoice, recipient_name, recipient_phone, total, status, source, created_at FROM orders WHERE business_id = ? ORDER BY id DESC LIMIT 8', [$b]),
            'title' => 'ড্যাশবোর্ড',
        ]);
    }
}
