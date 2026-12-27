<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Services\IncompleteService;
use App\Services\Settings;

final class IncompleteController
{
    public function index(Request $req): string
    {
        $b = bid();
        $status = $req->str('status', 'open');
        if (!isset(IncompleteService::STATUSES[$status])) {
            $status = 'open';
        }
        $cut = IncompleteService::cutoff($b);
        // যাদের যোগাযোগ করা হয়নি তারা আগে, তারপর নতুন থেকে পুরোনো
        $rows = DB::all("SELECT i.*, u.name AS contacted_name FROM incomplete_orders i LEFT JOIN users u ON u.id = i.contacted_by WHERE i.business_id = ? AND i.status = ? AND (i.status <> 'open' OR i.updated_at <= ?)
            ORDER BY CASE WHEN i.status = 'open' AND i.contacted_at IS NOT NULL THEN 1 ELSE 0 END, i.updated_at DESC LIMIT 200", [$b, $status, $cut]);
        $counts = [];
        foreach (DB::all("SELECT status, COUNT(*) AS c FROM incomplete_orders WHERE business_id = ? AND (status <> 'open' OR updated_at <= ?) GROUP BY status", [$b, $cut]) as $r) {
            $counts[$r['status']] = (int) $r['c'];
        }
        $typing = (int) DB::value("SELECT COUNT(*) FROM incomplete_orders WHERE business_id = ? AND status = 'open' AND updated_at > ?", [$b, $cut]);
        // যোগাযোগের পরে আসা অর্ডারই শুধু গোনা হয়
        $won = DB::one("SELECT COUNT(*) AS c, COALESCE(SUM(o.total), 0) AS t FROM incomplete_orders i JOIN orders o ON o.id = i.order_id WHERE i.business_id = ? AND i.status = 'converted' AND i.contacted_at IS NOT NULL AND o.created_at >= i.contacted_at AND o.created_at >= ? AND o.status NOT IN ('cancelled','returned')", [$b, date('Y-m-d H:i:s', time() - 30 * 86400)]);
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
        $shop = DB::one('SELECT * FROM businesses WHERE id = ?', [$b]);
        $hosts = array_values(array_filter(array_map(fn($x) => preg_replace('/^www\./', '', strtolower((string) parse_url((string) $x['url'], PHP_URL_HOST))), DB::all("SELECT url FROM integrations WHERE business_id = ? AND type = 'woocommerce' AND url IS NOT NULL", [$b]))));
        $tpl = (string) Settings::get($b, 'incomplete_message', IncompleteService::DEFAULT_MESSAGE);
        foreach ($rows as &$r) {
            $r['wa'] = 'https://wa.me/88' . $r['phone'] . '?text=' . rawurlencode(IncompleteService::message($r, (string) $shop['name'], $tpl, IncompleteService::link($r, $shop, $hosts)));
        }
        unset($r);
        $hasSnippet = $hasSnippet || (int) $shop['store_enabled'] === 1;
        return view('orders/incomplete', ['title' => 'অসম্পূর্ণ অর্ডার', 'rows' => $rows, 'status' => $status, 'counts' => $counts, 'history' => $history, 'hasSnippet' => $hasSnippet,
            'typing' => $typing, 'won' => $won, 'delay' => IncompleteService::delay($b), 'template' => $tpl]);
    }

    /** অর্ডার ফর্মে তথ্য বসিয়ে খোলা */
    public function convert(Request $req, string $id): never
    {
        $row = DB::one('SELECT * FROM incomplete_orders WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        if (!$row) {
            throw new \App\Core\HttpError(404);
        }
        $items = json_decode((string) $row['items'], true) ?: [];
        foreach ($items as &$i) {
            if (($i['options'] ?? '') !== '') {
                $i['name'] .= ' (' . $i['options'] . ')';
            }
        }
        unset($i);
        $text = trim(implode("\n", array_filter([
            $row['name'], $row['phone'], $row['address'],
            ...array_map(fn($i) => $i['name'] . ' ' . $i['qty'] . 'টা', $items),
        ])));
        $_SESSION['_prefill_order'] = [
            'recipient_name' => (string) $row['name'], 'recipient_phone' => (string) $row['phone'], 'recipient_address' => (string) $row['address'],
            'items' => $items, 'source' => 'website', 'note' => 'অসম্পূর্ণ চেকআউট থেকে' . ($row['details'] ? ' · ' . $row['details'] : ''), 'raw' => $text,
        ];
        redirect('/orders/create', ['from_incomplete' => $row['id']]);
    }

    /** কল/WhatsApp বোতাম চাপার খবর (ব্রাউজার পেছনে পাঠায়) */
    public function contact(Request $req, string $id): Response
    {
        return Response::json(['ok' => IncompleteService::contacted(bid(), (int) $id, $req->str('how'), Auth::id())]);
    }

    public function settings(Request $req): never
    {
        $m = trim(str_replace("\r", '', (string) ($req->post['incomplete_message'] ?? '')));
        Settings::set(bid(), 'incomplete_message', $m === '' || $m === IncompleteService::DEFAULT_MESSAGE ? '' : mb_substr($m, 0, 1000));
        Settings::set(bid(), 'incomplete_delay', (string) max(5, min(240, (int) en_digits($req->str('incomplete_delay', '15')))));
        flash('success', 'সেভ হয়েছে');
        redirect('/incomplete-orders');
    }

    public function dismiss(Request $req, string $id): never
    {
        IncompleteService::dismiss(bid(), (int) $id);
        flash('success', 'তালিকা থেকে সরানো হয়েছে');
        back();
    }
}
