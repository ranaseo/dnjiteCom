<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Services\Couriers\Couriers;
use App\Services\SettlementService;

final class CodController
{
    public function index(Request $req): string
    {
        $b = bid();
        return view('cod/index', [
            'title' => 'COD হিসাব',
            'out' => SettlementService::outstanding($b),
            'settlements' => DB::all('SELECT * FROM settlements WHERE business_id = ? ORDER BY id DESC LIMIT 50', [$b]),
            'received' => (float) DB::value('SELECT COALESCE(SUM(amount_received),0) FROM settlements WHERE business_id = ? AND received_at >= ?', [$b, date('Y-m-01')]),
        ]);
    }

    public function importForm(Request $req): string
    {
        return view('cod/import', ['title' => 'পেমেন্ট স্টেটমেন্ট আপলোড']);
    }

    public function import(Request $req): never
    {
        $courier = $req->str('courier');
        if (!isset(Couriers::ALL[$courier])) {
            throw new \InvalidArgumentException('কুরিয়ার বাছাই করুন');
        }
        $csv = $req->str('csv_text');
        $file = $req->files['csv'] ?? null;
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            if ($file['size'] > 5 * 1024 * 1024) {
                throw new \InvalidArgumentException('ফাইল ৫ MB-এর বেশি');
            }
            $csv = (string) file_get_contents($file['tmp_name']);
        }
        if (trim($csv) === '') {
            throw new \InvalidArgumentException('CSV ফাইল দিন অথবা টেক্সট পেস্ট করুন');
        }
        $date = $req->str('received_at');
        $r = SettlementService::import(
            bid(), $courier, $csv, $req->str('reference') ?: null,
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
            $req->str('amount_received') !== '' ? $req->num('amount_received') : null,
            $req->str('note') ?: null
        );
        flash('success', sprintf('%sটা পার্সেল মিলেছে, %sটায় টাকার গরমিল, %sটা পাওয়া যায়নি', bn($r['matched']), bn($r['mismatch']), bn($r['not_found'])));
        redirect('/cod/' . $r['settlement_id']);
    }

    public function show(Request $req, string $id): string
    {
        $s = DB::one('SELECT * FROM settlements WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404);
        $lines = DB::all(
            "SELECT l.*, o.invoice, o.id AS order_id FROM settlement_lines l LEFT JOIN shipments sh ON sh.id = l.shipment_id LEFT JOIN orders o ON o.id = sh.order_id WHERE l.settlement_id = ? ORDER BY CASE l.match_status WHEN 'mismatch' THEN 0 WHEN 'not_found' THEN 1 WHEN 'duplicate' THEN 2 ELSE 3 END, l.id",
            [$s['id']]
        );
        return view('cod/show', ['title' => 'পেমেন্ট #' . $s['id'], 's' => $s, 'lines' => $lines]);
    }
}
