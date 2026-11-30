<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Services\Activity;
use App\Services\FraudService;
use App\Services\Phone;

final class CustomerController
{
    public function fraud(Request $req): string
    {
        $phone = Phone::normalize($req->str('phone'));
        $result = null;
        if ($req->str('phone') !== '' && !$phone) {
            flash('error', 'সঠিক মোবাইল নম্বর দিন');
        }
        if ($phone) {
            $result = FraudService::check(bid(), $phone, $req->str('refresh') === '1');
        }
        $customer = $phone ? DB::one('SELECT * FROM customers WHERE business_id = ? AND phone = ?', [bid(), $phone]) : null;
        return view('customers/fraud', ['title' => 'ফ্রড চেক', 'phone' => $phone, 'result' => $result, 'customer' => $customer]);
    }

    public function fraudJson(Request $req): Response
    {
        $phone = Phone::normalize($req->str('phone'));
        if (!$phone) {
            return Response::json(['ok' => false, 'error' => 'সঠিক মোবাইল নম্বর দিন'], 422);
        }
        $r = FraudService::check(bid(), $phone, $req->str('refresh') === '1');
        $r['ok'] = true;
        $r['level_label'] = FraudService::LEVELS[$r['level']][0];
        $r['advice'] = FraudService::LEVELS[$r['level']][2];
        return Response::json($r);
    }

    public function index(Request $req): string
    {
        $b = bid();
        $q = trim(en_digits($req->str('q')));
        $where = 'c.business_id = ?';
        $params = [$b];
        if ($q !== '') {
            $where .= ' AND (c.name ' . DB::like() . ' ? OR c.phone LIKE ?)';
            array_push($params, "%$q%", "%$q%");
        }
        if ($req->str('blocked') === '1') {
            $where .= ' AND c.is_blocked = 1';
        }
        $rows = DB::all(
            "SELECT c.*,
                (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS orders_count,
                (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status IN ('delivered','partial')) AS delivered,
                (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status = 'returned') AS returned,
                (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.customer_id = c.id AND o.status IN ('delivered','partial')) AS spent
             FROM customers c WHERE $where ORDER BY c.id DESC LIMIT 200",
            $params
        );
        return view('customers/index', ['title' => 'গ্রাহক', 'customers' => $rows, 'q' => $q]);
    }

    public function show(Request $req, string $id): string
    {
        $c = DB::one('SELECT * FROM customers WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404);
        return view('customers/show', [
            'title' => $c['name'],
            'customer' => $c,
            'orders' => DB::all('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC', [$c['id']]),
            'fraud' => FraudService::check(bid(), $c['phone'], false, false),
        ]);
    }

    public function block(Request $req, string $id): never
    {
        $c = DB::one('SELECT * FROM customers WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404);
        $block = $req->str('block') === '1';
        DB::update('customers', ['is_blocked' => $block ? 1 : 0, 'block_reason' => $block ? ($req->str('reason') ?: null) : null, 'updated_at' => now()], ['id' => $c['id']]);
        Activity::log($block ? 'customer.blocked' : 'customer.unblocked', 'customer', (int) $c['id'], ['reason' => $req->str('reason')]);
        flash('success', $block ? 'গ্রাহক ব্লক করা হয়েছে — এই নম্বরের অর্ডার কুরিয়ারে বুক হবে না' : 'ব্লক তুলে নেওয়া হয়েছে');
        back();
    }
}
