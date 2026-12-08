<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Services\IncompleteService;

final class IncompleteController
{
    public function index(Request $req): string
    {
        $b = bid();
        $status = $req->str('status', 'open');
        if (!isset(IncompleteService::STATUSES[$status])) {
            $status = 'open';
        }
        $rows = DB::all('SELECT * FROM incomplete_orders WHERE business_id = ? AND status = ? ORDER BY updated_at DESC LIMIT 200', [$b, $status]);
        $counts = [];
        foreach (DB::all('SELECT status, COUNT(*) AS c FROM incomplete_orders WHERE business_id = ? GROUP BY status', [$b]) as $r) {
            $counts[$r['status']] = (int) $r['c'];
        }
        // আগের অর্ডারের ইতিহাস — চেনা গ্রাহক কি না
        $phones = array_values(array_unique(array_filter(array_column($rows, 'phone'))));
        $history = [];
        if ($phones) {
            $in = implode(',', array_fill(0, count($phones), '?'));
            foreach (DB::all("SELECT recipient_phone, COUNT(*) AS c, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS d FROM orders WHERE business_id = ? AND recipient_phone IN ($in) GROUP BY recipient_phone", array_merge([$b], $phones)) as $h) {
                $history[$h['recipient_phone']] = ['orders' => (int) $h['c'], 'delivered' => (int) $h['d']];
            }
        }
        $hasSnippet = (bool) DB::value("SELECT id FROM integrations WHERE business_id = ? AND type = 'woocommerce' AND public_key IS NOT NULL", [$b]);
        return view('orders/incomplete', ['title' => 'অসম্পূর্ণ অর্ডার', 'rows' => $rows, 'status' => $status, 'counts' => $counts, 'history' => $history, 'hasSnippet' => $hasSnippet]);
    }

    /** অর্ডার ফর্মে তথ্য বসিয়ে খোলা */
    public function convert(Request $req, string $id): never
    {
        $row = DB::one('SELECT * FROM incomplete_orders WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        if (!$row) {
            throw new \App\Core\HttpError(404);
        }
        $items = json_decode((string) $row['items'], true) ?: [];
        $text = trim(implode("\n", array_filter([
            $row['name'], $row['phone'], $row['address'],
            ...array_map(fn($i) => $i['name'] . ' ' . $i['qty'] . 'টা', $items),
        ])));
        $_SESSION['_prefill_order'] = [
            'recipient_name' => (string) $row['name'], 'recipient_phone' => (string) $row['phone'], 'recipient_address' => (string) $row['address'],
            'items' => $items, 'source' => 'website', 'note' => 'অসম্পূর্ণ চেকআউট থেকে', 'raw' => $text,
        ];
        redirect('/orders/create', ['from_incomplete' => $row['id']]);
    }

    public function dismiss(Request $req, string $id): never
    {
        IncompleteService::dismiss(bid(), (int) $id);
        flash('success', 'তালিকা থেকে সরানো হয়েছে');
        back();
    }
}
