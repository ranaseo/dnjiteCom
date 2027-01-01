<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Services\Couriers\Couriers;
use App\Services\FraudService;
use App\Services\OrderParser;
use App\Services\OrderService;
use App\Services\SmsService;
use App\Services\OrderMessage;
use App\Services\OrderStatus;
use App\Services\Phone;
use App\Services\Settings;

final class OrderController
{
    public function index(Request $req): string
    {
        $b = bid();
        $status = $req->str('status');
        $q = trim(en_digits($req->str('q')));
        $source = $req->str('source');
        $from = $req->str('from');
        $to = $req->str('to');
        $where = ['o.business_id = ?'];
        $params = [$b];
        if ($status !== '' && isset(OrderStatus::LABELS[$status])) {
            $where[] = 'o.status = ?';
            $params[] = $status;
        }
        if ($source !== '' && isset(OrderService::SOURCES[$source])) {
            $where[] = 'o.source = ?';
            $params[] = $source;
        }
        if ($q !== '') {
            $phone = Phone::normalize($q);
            if ($phone) {
                $where[] = 'o.recipient_phone = ?';
                $params[] = $phone;
            } else {
                $like = DB::like();
                $where[] = "(o.invoice $like ? OR o.recipient_name $like ? OR o.recipient_phone LIKE ? OR s.consignment_id = ?)";
                array_push($params, "%$q%", "%$q%", "%$q%", $q);
            }
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $where[] = 'o.created_at >= ?';
            $params[] = "$from 00:00:00";
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $where[] = 'o.created_at <= ?';
            $params[] = "$to 23:59:59";
        }
        $page = max(1, $req->int('page', 1));
        $per = 50;
        $join = "LEFT JOIN shipments s ON s.id = (SELECT MAX(id) FROM shipments WHERE order_id = o.id)";
        $w = implode(' AND ', $where);
        $total = (int) DB::value("SELECT COUNT(*) FROM orders o $join WHERE $w", $params);
        $orders = DB::all(
            "SELECT o.*, s.courier, s.consignment_id, s.status AS ship_status, c.is_blocked
             FROM orders o $join LEFT JOIN customers c ON c.id = o.customer_id
             WHERE $w ORDER BY o.id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $params
        );
        $counts = [];
        foreach (DB::all('SELECT status, COUNT(*) AS c FROM orders WHERE business_id = ? GROUP BY status', [$b]) as $r) {
            $counts[$r['status']] = (int) $r['c'];
        }
        $calls = \App\Services\AutoCall::latest($b, array_map(fn($o) => (int) $o['id'], $orders));
        return view('orders/index', [
            'msgs' => OrderMessage::forOrders($b, (string) business()['name'], $orders, $calls), 'msgTpls' => OrderMessage::templates($b), 'smsReady' => SmsService::ready($b),
            'title' => 'অর্ডার', 'orders' => $orders, 'counts' => $counts, 'total' => $total,
            'page' => $page, 'pages' => (int) ceil($total / $per),
            'calls' => $calls, 'couriers' => Auth::can('courier.book') ? Couriers::configured($b) : [], 'defaultCourier' => Settings::get($b, 'default_courier', 'steadfast'),
            'filters' => compact('status', 'q', 'source', 'from', 'to'),
        ]);
    }

    public function create(Request $req): string
    {
        // অসম্পূর্ণ অর্ডার থেকে এলে ফর্মে তথ্য বসানো (old() একবারই দেখায়)
        if (isset($_SESSION['_prefill_order'])) {
            $p = $_SESSION['_prefill_order'];
            unset($_SESSION['_prefill_order']);
            $rows = [];
            foreach ($p['items'] as $i) {
                $pid = !empty($i['sku']) ? DB::value('SELECT id FROM products WHERE business_id = ? AND sku = ?', [bid(), $i['sku']]) : null;
                $pid = $pid ?: (!empty($i['pid']) ? DB::value('SELECT id FROM products WHERE business_id = ? AND id = ?', [bid(), (int) $i['pid']]) : null);
                $rows[] = ['product_id' => $pid ?: '', 'name' => $i['name'], 'qty' => $i['qty'], 'price' => $i['qty'] > 0 ? round($i['price'] / $i['qty'], 2) : $i['price']];
            }
            $_SESSION['_old'] = [
                'recipient_name' => $p['recipient_name'], 'recipient_phone' => $p['recipient_phone'], 'recipient_address' => $p['recipient_address'],
                'source' => $p['source'], 'note' => $p['note'],
            ] + ($rows ? ['items' => $rows] : []);
        }
        return view('orders/form', [
            'title' => 'নতুন অর্ডার',
            'order' => null,
            'items' => [],
            'defaultDelivery' => (float) Settings::get(bid(), 'default_delivery_charge', '0'),
            'pathaoReady' => !Auth::isReviewer() && Couriers::make('pathao', bid())->isConfigured(),
            'products' => Auth::isReviewer() ? [] : DB::all('SELECT id, name, sku, sale_price, stock FROM products WHERE business_id = ? AND is_active = 1 ORDER BY name LIMIT 1000', [bid()]),
            'reviewer' => Auth::isReviewer(),
        ]);
    }

    public function store(Request $req): never
    {
        [$data, $items] = $this->input($req);
        $id = OrderService::create(bid(), $data, $items, $req->str('source', 'phone'));
        if ($req->str('confirm_now') === '1' && Auth::can('orders.confirm')) {
            OrderService::changeStatus(OrderService::find(bid(), $id), 'confirmed');
        }
        flash('success', 'অর্ডার সেভ হয়েছে');
        redirect($req->str('after') === 'new' ? '/orders/create' : "/orders/$id");
    }

    /** bKash/Nagad অগ্রিম যাচাই বা বাতিল */
    public function advance(Request $req, string $id): never
    {
        $o = $this->find((int) $id);
        $ok = $req->str('verified') === '1';
        \App\Services\CheckoutRules::setAdvance($o, $ok);
        flash('success', $ok ? 'অগ্রিম যাচাই হয়েছে — COD থেকে কমানো হলো' : 'অগ্রিম "পাওয়া যায়নি" হিসেবে চিহ্নিত — পুরো টাকা COD');
        redirect('/orders/' . $o['id']);
    }

    public function show(Request $req, string $id): string
    {
        $order = $this->find((int) $id);
        $b = bid();
        $calls = DB::all('SELECT * FROM auto_calls WHERE order_id = ? AND business_id = ? ORDER BY id DESC', [$order['id'], $b]);
        return view('orders/show', [
            'msg' => OrderMessage::forOrders($b, (string) business()['name'], [$order], $calls ? [(int) $order['id'] => $calls[0]] : [])[(int) $order['id']], 'msgTpls' => OrderMessage::templates($b), 'smsReady' => SmsService::ready($b),
            'title' => 'অর্ডার ' . $order['invoice'],
            'order' => $order,
            'customer' => DB::one('SELECT * FROM customers WHERE id = ?', [$order['customer_id']]),
            'shipments' => DB::all('SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC', [$order['id']]),
            'events' => DB::all('SELECT e.* FROM shipment_events e JOIN shipments s ON s.id = e.shipment_id WHERE s.order_id = ? ORDER BY e.id DESC', [$order['id']]),
            'activity' => DB::all("SELECT a.*, u.name AS user_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.business_id = ? AND a.subject_type = 'order' AND a.subject_id = ? ORDER BY a.id DESC LIMIT 30", [$b, $order['id']]),
            'duplicates' => OrderService::duplicates($b, $order['recipient_phone'], (int) $order['id']),
            'fraud' => Auth::can('fraud.check') ? FraudService::check($b, $order['recipient_phone'], false, false) : null,
            'couriers' => Couriers::configured($b), 'defaultCourier' => Settings::get($b, 'default_courier', 'steadfast'),
            'calls' => $calls,
            'canCall' => in_array($order['status'], ['new', 'hold'], true) && \App\Services\AutoCall::ready($b),
            'sms' => DB::all('SELECT * FROM sms_logs WHERE order_id = ? ORDER BY id DESC', [$order['id']]),
        ]);
    }

    public function edit(Request $req, string $id): string
    {
        $order = $this->find((int) $id);
        if (!in_array($order['status'], ['new', 'confirmed', 'hold'], true)) {
            flash('error', 'কুরিয়ারে বুক হওয়া অর্ডার এডিট করা যাবে না');
            redirect("/orders/$id");
        }
        return view('orders/form', [
            'title' => 'অর্ডার এডিট ' . $order['invoice'],
            'order' => $order,
            'items' => $order['items'],
            'defaultDelivery' => (float) $order['delivery_charge'],
            'pathaoReady' => Couriers::make('pathao', bid())->isConfigured(),
            'products' => DB::all('SELECT id, name, sku, sale_price, stock FROM products WHERE business_id = ? AND is_active = 1 ORDER BY name LIMIT 1000', [bid()]),
        ]);
    }

    public function update(Request $req, string $id): never
    {
        $order = $this->find((int) $id);
        [$data, $items] = $this->input($req);
        $data['source'] = $req->str('source');
        OrderService::update($order, $data, $items);
        flash('success', 'অর্ডার আপডেট হয়েছে');
        redirect("/orders/$id");
    }

    public function status(Request $req, string $id): Response|string
    {
        $order = $this->find((int) $id);
        $to = $req->str('status');
        if (!isset(OrderStatus::LABELS[$to])) {
            throw new \InvalidArgumentException('অজানা স্ট্যাটাস');
        }
        OrderService::changeStatus($order, $to, $req->str('reason') ?: null);
        if ($req->wantsJson()) {
            return Response::json(['ok' => true, 'status' => $to, 'label' => OrderStatus::label($to)]);
        }
        flash('success', ($req->str('from') === 'todo' ? $order['invoice'] . ': ' : 'স্ট্যাটাস: ') . OrderStatus::label($to));
        redirect($req->str('from') === 'todo' ? '/' : "/orders/$id");
    }

    /** কল, WhatsApp বা ফোনের SMS চাপলে মনে রাখা; 'sms' হলে দোকানের গেটওয়ে দিয়ে এখনই পাঠানো */
    public function message(Request $req, string $id): Response
    {
        $order = $this->find((int) $id);
        $how = $req->str('how');
        $text = trim(str_replace("\r", '', $req->str('text')));
        if (!in_array($how, ['whatsapp', 'phone', 'sms', 'call'], true) || mb_strlen($text) > 1500) {
            throw new \InvalidArgumentException('মেসেজ ঠিক নেই');
        }
        if ($how === 'sms') {
            if ($text === '') {
                throw new \InvalidArgumentException('মেসেজ লিখুন');
            }
            if (!SmsService::ready(bid())) {
                throw new \InvalidArgumentException('আগে সেটিংস থেকে SMS চালু করুন');
            }
            if (!SmsService::send(bid(), (string) $order['recipient_phone'], $text, (int) $order['id'])) {
                throw new \RuntimeException('SMS যায়নি। SMS-এর সেটিংস আর ব্যালেন্স দেখুন');
            }
            return Response::json(['ok' => true]);
        }
        DB::insert('sms_logs', ['business_id' => bid(), 'order_id' => $order['id'], 'phone' => $order['recipient_phone'], 'message' => $how === 'call' ? '' : $text, 'status' => $how, 'created_at' => now()]);
        return Response::json(['ok' => true]);
    }

    public function bulkStatus(Request $req): never
    {
        $to = $req->str('status');
        $ids = array_map('intval', (array) ($req->post['ids'] ?? []));
        if (!$ids || !isset(OrderStatus::LABELS[$to])) {
            throw new \InvalidArgumentException('অর্ডার ও স্ট্যাটাস বাছাই করুন');
        }
        $ok = 0;
        $fail = [];
        foreach ($ids as $id) {
            $o = OrderService::find(bid(), $id);
            if (!$o) {
                continue;
            }
            try {
                OrderService::changeStatus($o, $to);
                $ok++;
            } catch (\RuntimeException $e) {
                $fail[] = $o['invoice'];
            }
        }
        flash('success', bn($ok) . 'টা অর্ডার "' . OrderStatus::label($to) . '" করা হয়েছে');
        if ($fail) {
            flash('error', 'বদলানো যায়নি: ' . implode(', ', array_slice($fail, 0, 10)));
        }
        back();
    }

    /** মেসেজ পেস্ট করলে ফর্ম পূরণের জন্য JSON */
    public function parse(Request $req): Response
    {
        $p = OrderParser::parse($req->str('text'));
        $dupes = $p['phone'] ? OrderService::duplicates(bid(), $p['phone']) : [];
        $customer = $p['phone'] ? DB::one('SELECT name, address, is_blocked FROM customers WHERE business_id = ? AND phone = ?', [bid(), $p['phone']]) : null;
        return Response::json(['ok' => true, 'parsed' => $p, 'duplicates' => $dupes, 'customer' => $customer]);
    }

    private function find(int $id): array
    {
        $o = OrderService::find(bid(), $id);
        if (!$o) {
            throw new HttpError(404);
        }
        return $o;
    }

    /** @return array{0:array,1:array} */
    private function input(Request $req): array
    {
        $name = $req->str('recipient_name');
        $phone = $req->str('recipient_phone');
        $address = $req->str('recipient_address');
        if ($name === '' || $address === '') {
            throw new \InvalidArgumentException('নাম ও ঠিকানা দিন');
        }
        if (!Phone::normalize($phone)) {
            throw new \InvalidArgumentException('সঠিক মোবাইল নম্বর দিন (01XXXXXXXXX)');
        }
        if (mb_strlen($address) < 10) {
            throw new \InvalidArgumentException('ঠিকানা আরেকটু বিস্তারিত দিন (কুরিয়ারের জন্য অন্তত ১০ অক্ষর)');
        }
        $items = [];
        $raw = (array) ($req->post['items'] ?? []);
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = [
                'product_id' => (int) en_digits((string) ($row['product_id'] ?? '')) ?: null,
                'name' => trim((string) ($row['name'] ?? '')),
                'qty' => (int) en_digits((string) ($row['qty'] ?? '0')),
                'price' => (float) str_replace(',', '', en_digits((string) ($row['price'] ?? '0'))),
            ];
        }
        $data = [
            'recipient_name' => mb_substr($name, 0, 150),
            'recipient_phone' => $phone,
            'recipient_address' => mb_substr($address, 0, 500),
            'delivery_charge' => $req->num('delivery_charge'),
            'discount' => $req->num('discount'),
            'advance_paid' => $req->num('advance_paid'),
            'note' => $req->str('note') ?: null,
            'courier_note' => mb_substr($req->str('courier_note'), 0, 255) ?: null,
            'pathao_city_id' => $req->int('pathao_city_id') ?: null,
            'pathao_zone_id' => $req->int('pathao_zone_id') ?: null,
            'pathao_area_id' => $req->int('pathao_area_id') ?: null,
        ];
        return [$data, $items];
    }
}
