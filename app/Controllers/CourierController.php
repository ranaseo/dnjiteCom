<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\SmsService;
use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Services\Couriers\Couriers;
use App\Services\Couriers\PathaoDriver;
use App\Services\FraudService;
use App\Services\OrderService;
use App\Services\Settings;
use App\Services\ShipmentService;

final class CourierController
{
    /** বুকিং ডেস্ক: কনফার্ম অর্ডার বাছাই করে একসাথে বুক */
    public function index(Request $req): string
    {
        $b = bid();
        $orders = DB::all(
            "SELECT o.*, c.is_blocked FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.business_id = ? AND o.status = 'confirmed' ORDER BY o.confirmed_at ASC, o.id ASC LIMIT 500",
            [$b]
        );
        foreach ($orders as &$o) {
            $f = FraudService::check($b, $o['recipient_phone'], false, false);
            $o['fraud_level'] = $f['level'];
            $o['fraud_rate'] = $f['rate'];
        }
        unset($o);
        $recent = DB::all(
            "SELECT s.*, o.invoice, o.recipient_name, o.recipient_phone FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.business_id = ? AND s.booked_at >= ? ORDER BY s.id DESC LIMIT 100",
            [$b, date('Y-m-d 00:00:00', strtotime('-2 days'))]
        );
        return view('courier/index', [
            'title' => 'কুরিয়ার বুকিং',
            'orders' => $orders,
            'all' => $req->str('all') === '1',
            'recent' => $recent,
            'couriers' => Couriers::configured($b),
            'default' => Settings::get($b, 'default_courier', 'steadfast'),
        ]);
    }

    public function book(Request $req): never
    {
        $ids = array_map('intval', (array) ($req->post['ids'] ?? []));
        $courier = $req->str('courier');
        if (!$ids) {
            throw new \InvalidArgumentException('অন্তত একটা অর্ডার বাছাই করুন');
        }
        if (!isset(Couriers::ALL[$courier])) {
            throw new \InvalidArgumentException('কুরিয়ার বাছাই করুন');
        }
        // অর্ডারের পাতা বা তালিকা থেকে এক ধাপে: নতুন/হোল্ড অর্ডার আগে কনফার্ম, তারপর বুকিং
        $wait = [];
        if ($req->str('confirm') === '1') {
            if (!Auth::can('orders.confirm')) {
                throw new \App\Core\HttpError(403);
            }
            if (!Couriers::make($courier, bid())->isConfigured()) {
                throw new \InvalidArgumentException('আগে সেটিংস থেকে ' . Couriers::ALL[$courier] . '-এর API কী দিন');
            }
            foreach (array_unique($ids) as $id) {
                $o = OrderService::find(bid(), $id);
                if ($o && in_array($o['status'], ['new', 'hold'], true) && (int) DB::value('SELECT is_blocked FROM customers WHERE id = ?', [$o['customer_id']]) !== 1) {
                    OrderService::changeStatus($o, 'confirmed', null, false);
                    $wait[] = $id;
                }
            }
        }
        $r = ShipmentService::book(bid(), $ids, $courier);
        foreach ($wait as $id) {
            if (isset($r['failed'][$id])) {
                SmsService::forOrder($id, 'confirmed'); // বুক হয়নি, কিন্তু কনফার্ম হয়েছে
            }
        }
        if ($r['booked']) {
            flash('success', bn($r['booked']) . 'টা পার্সেল ' . Couriers::ALL[$courier] . '-এ বুক হয়েছে');
        }
        foreach (array_merge(array_values($r['failed']), array_values($r['skipped'])) as $msg) {
            flash('error', $msg);
        }
        if ($r['booked'] && $req->str('print') === '1') {
            $sids = DB::all('SELECT id FROM shipments WHERE order_id IN (' . implode(',', $ids) . ') AND business_id = ? AND booked_at >= ?', [bid(), date('Y-m-d H:i:s', time() - 600)]);
            redirect('/labels', ['ids' => implode(',', array_column($sids, 'id'))]);
        }
        if ($req->str('from') === 'order') {
            redirect('/orders/' . $ids[0]);
        }
        $req->str('from') === 'orders' ? back() : redirect('/courier');
    }

    public function sync(Request $req): never
    {
        $r = ShipmentService::sync(bid(), 300, 0);
        flash('success', sprintf('%sটা পার্সেল চেক হয়েছে, %sটার অবস্থা বদলেছে%s', bn($r['checked']), bn($r['changed']), $r['errors'] ? ' (' . bn($r['errors']) . 'টায় সমস্যা)' : ''));
        back();
    }

    public function shipments(Request $req): string
    {
        $b = bid();
        $status = $req->str('status');
        $courier = $req->str('courier');
        $where = 's.business_id = ?';
        $params = [$b];
        if ($status !== '') {
            $where .= ' AND s.status = ?';
            $params[] = $status;
        }
        if ($courier !== '') {
            $where .= ' AND s.courier = ?';
            $params[] = $courier;
        }
        $rows = DB::all("SELECT s.*, o.invoice, o.recipient_name, o.recipient_phone FROM shipments s JOIN orders o ON o.id = s.order_id WHERE $where ORDER BY s.id DESC LIMIT 300", $params);
        $stats = DB::all("SELECT courier, status, COUNT(*) AS c FROM shipments WHERE business_id = ? AND booked_at >= ? GROUP BY courier, status", [$b, date('Y-m-d', strtotime('-60 days'))]);
        $perf = [];
        foreach ($stats as $s) {
            $perf[$s['courier']][$s['status']] = (int) $s['c'];
        }
        return view('courier/shipments', ['title' => 'পার্সেল ট্র্যাকিং', 'rows' => $rows, 'perf' => $perf, 'status' => $status, 'courier' => $courier]);
    }

    public function labels(Request $req): string
    {
        $ids = array_filter(array_map('intval', explode(',', $req->str('ids'))));
        $orderIds = array_filter(array_map('intval', explode(',', $req->str('orders'))));
        $b = bid();
        $rows = [];
        if ($ids) {
            $rows = DB::all('SELECT s.*, o.id AS oid FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.business_id = ? AND s.id IN (' . implode(',', $ids) . ') ORDER BY s.id', [$b]);
        } elseif ($orderIds) {
            $rows = DB::all('SELECT s.*, o.id AS oid FROM orders o LEFT JOIN shipments s ON s.id = (SELECT MAX(id) FROM shipments WHERE order_id = o.id) WHERE o.business_id = ? AND o.id IN (' . implode(',', $orderIds) . ') ORDER BY o.id', [$b]);
        }
        $labels = [];
        foreach ($rows as $r) {
            $labels[] = ['shipment' => $r, 'order' => OrderService::find($b, (int) $r['oid'])];
        }
        return view('courier/labels', ['labels' => $labels, 'business' => business(), 'size' => $req->str('size', 'a4')], null);
    }

    public function pathaoLocations(Request $req): Response
    {
        $type = $req->str('type');
        $parent = $req->int('parent');
        if (!in_array($type, ['cities', 'zones', 'areas'], true)) {
            return Response::json(['ok' => false], 422);
        }
        $driver = new PathaoDriver(bid());
        if (!$driver->isConfigured()) {
            return Response::json(['ok' => false, 'error' => 'Pathao সেটআপ করা হয়নি'], 422);
        }
        $list = \App\Core\Cache::remember("pathao:$type:$parent", 7 * 86400, fn() => $driver->locations($type, $parent)) ?: [];
        $idKey = ['cities' => 'city_id', 'zones' => 'zone_id', 'areas' => 'area_id'][$type];
        $nameKey = ['cities' => 'city_name', 'zones' => 'zone_name', 'areas' => 'area_name'][$type];
        $out = array_map(fn($x) => ['id' => $x[$idKey] ?? null, 'name' => $x[$nameKey] ?? ''], $list);
        return Response::json(['ok' => true, 'items' => $out]);
    }
}
