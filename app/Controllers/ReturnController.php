<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Services\ReturnService;

final class ReturnController
{
    public function index(Request $req): string
    {
        $b = bid();
        $status = $req->str('status', 'pending');
        if (!isset(ReturnService::STATUSES[$status])) {
            $status = 'pending';
        }
        $rows = DB::all(
            'SELECT r.*, o.invoice, o.recipient_name, o.recipient_phone, o.total, o.status AS order_status, s.courier, s.consignment_id, u.name AS received_by_name
             FROM returns r JOIN orders o ON o.id = r.order_id
             LEFT JOIN shipments s ON s.id = r.shipment_id
             LEFT JOIN users u ON u.id = r.received_by
             WHERE r.business_id = ? AND r.status = ? ORDER BY r.id DESC LIMIT 200',
            [$b, $status]
        );
        $items = [];
        if ($rows) {
            $ids = array_column($rows, 'order_id');
            $in = implode(',', array_fill(0, count($ids), '?'));
            foreach (DB::all("SELECT * FROM order_items WHERE order_id IN ($in) ORDER BY id", $ids) as $i) {
                $items[$i['order_id']][] = $i;
            }
        }
        $counts = [];
        foreach (DB::all('SELECT status, COUNT(*) AS c FROM returns WHERE business_id = ? GROUP BY status', [$b]) as $r) {
            $counts[$r['status']] = (int) $r['c'];
        }
        $summary = DB::one("SELECT COUNT(*) AS n, COALESCE(SUM(return_charge),0) AS charge, COALESCE(SUM(damaged_qty),0) AS damaged FROM returns WHERE business_id = ? AND created_at >= ?", [$b, date('Y-m-d', strtotime('-30 days'))]);
        return view('orders/returns', ['title' => 'রিটার্ন', 'rows' => $rows, 'items' => $items, 'status' => $status, 'counts' => $counts, 'summary' => $summary]);
    }

    public function receive(Request $req, string $id): never
    {
        $good = [];
        foreach ((array) ($req->post['good'] ?? []) as $itemId => $qty) {
            $good[(int) $itemId] = (int) $qty;
        }
        ReturnService::receive(bid(), (int) $id, $good, $req->str('note'));
        flash('success', 'রিটার্ন গ্রহণ করা হয়েছে — ভালো পণ্য স্টকে যোগ হয়েছে');
        back();
    }
}
