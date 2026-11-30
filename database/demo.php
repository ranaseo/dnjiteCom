<?php
/**
 * ডেমো ডেটা: `php bin/console demo`
 * লগইন: 01700000000 / demo1234 — শুধু টেস্ট বা দেখানোর জন্য, আসল সার্ভারে চালাবেন না।
 */
declare(strict_types=1);

use App\Core\DB;
use App\Services\OrderService;
use App\Services\Settings;
use App\Services\SettlementService;
use App\Services\ShipmentService;
use App\Services\StockService;

if (DB::value('SELECT id FROM users WHERE phone = ?', ['01700000000'])) {
    fwrite(STDOUT, "ডেমো ডেটা আগেই আছে।\n");
    return;
}
mt_srand(42);

$uid = DB::insert('users', ['name' => 'রুবেল রানা', 'phone' => '01700000000', 'email' => 'demo@dnjit.com', 'password' => password_hash('demo1234', PASSWORD_DEFAULT), 'is_super_admin' => 1, 'created_at' => now(), 'updated_at' => now()]);
$mod = DB::insert('users', ['name' => 'সাদিয়া (মডারেটর)', 'phone' => '01700000001', 'password' => password_hash('demo1234', PASSWORD_DEFAULT), 'created_at' => now(), 'updated_at' => now()]);
$pack = DB::insert('users', ['name' => 'জসিম (প্যাকার)', 'phone' => '01700000002', 'password' => password_hash('demo1234', PASSWORD_DEFAULT), 'created_at' => now(), 'updated_at' => now()]);

$shops = ['DNJ Shop', 'OwnCare BD', 'Lubab'];
$bids = [];
foreach ($shops as $i => $shop) {
    $bids[$i] = DB::insert('businesses', ['name' => $shop, 'phone' => '0170000000' . $i, 'address' => 'মিরপুর ১০, ঢাকা', 'webhook_token' => random_token(24), 'created_at' => now(), 'updated_at' => now()]);
    DB::insert('business_user', ['business_id' => $bids[$i], 'user_id' => $uid, 'role' => 'owner', 'created_at' => now()]);
}
$b = $bids[0];
DB::insert('business_user', ['business_id' => $b, 'user_id' => $mod, 'role' => 'moderator', 'created_at' => now()]);
DB::insert('business_user', ['business_id' => $b, 'user_id' => $pack, 'role' => 'packer', 'created_at' => now()]);
Settings::set($b, 'invoice_prefix', 'DNJ');
Settings::set($b, 'default_delivery_charge', '120');
Settings::set($b, 'default_return_charge', '60');

$products = [
    ['ব্লক প্রিন্ট থ্রি-পিস', 'TP-101', 1650, 980, 40],
    ['সুতি সালোয়ার কামিজ', 'SK-210', 1250, 720, 25],
    ['জামদানি শাড়ি (হাফ সিল্ক)', 'SR-305', 3200, 2100, 8],
    ['হিজাব — জর্জেট', 'HJ-011', 450, 190, 60],
    ['কাশ্মীরি শাল', 'SH-402', 1850, 1150, 3],
    ['বাচ্চাদের ফ্রক', 'KF-077', 790, 420, 18],
    ['ছেলেদের পাঞ্জাবি', 'PJ-120', 1450, 860, 30],
    ['লেডিস পার্স', 'BG-055', 990, 520, 4],
];
$pids = [];
foreach ($products as [$name, $sku, $price, $cost, $stock]) {
    $id = DB::insert('products', ['business_id' => $b, 'name' => $name, 'sku' => $sku, 'sale_price' => $price, 'cost_price' => $cost, 'stock' => 0, 'low_stock_alert' => 5, 'weight_kg' => 0.5, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    StockService::move($b, $id, $stock + 60, 'opening');
    $pids[] = ['id' => $id, 'price' => $price];
}

$names = ['রহিম উদ্দিন', 'সুমি আক্তার', 'করিম আহমেদ', 'নাসরিন সুলতানা', 'তানভীর হাসান', 'মাহমুদা খাতুন', 'রাকিব হোসেন', 'ফারজানা ইসলাম', 'শাহীন আলম', 'জান্নাতুল ফেরদৌস', 'আরিফুল ইসলাম', 'মিম আক্তার', 'সজীব মিয়া', 'রুমানা পারভীন', 'হাসান মাহমুদ', 'লাবণ্য রায়'];
$addresses = ['বাসা ১২, রোড ৫, মিরপুর ১০, ঢাকা', 'উত্তরা সেক্টর ৭, রোড ১৪, ঢাকা', 'আগ্রাবাদ বাণিজ্যিক এলাকা, চট্টগ্রাম', 'জিন্দাবাজার, সিলেট', 'সাহেব বাজার, রাজশাহী', 'সোনাডাঙ্গা, খুলনা', 'কান্দিরপাড়, কুমিল্লা', 'চরপাড়া মোড়, ময়মনসিংহ', 'ধানমন্ডি ২৭, ঢাকা', 'নারায়ণগঞ্জ সদর, চাষাড়া', 'গাজীপুর চৌরাস্তা, গাজীপুর', 'বগুড়া সদর, সাতমাথা'];
$sources = ['facebook', 'facebook', 'facebook', 'phone', 'website', 'whatsapp', 'woocommerce'];

$phones = [];
for ($i = 0; $i < 60; $i++) {
    $phones[] = '01' . [3, 5, 6, 7, 8, 9][mt_rand(0, 5)] . str_pad((string) mt_rand(10000000, 99999999), 8, '0');
}
$risky = array_slice($phones, 0, 6); // এদের রিটার্ন বেশি

// সাম্প্রতিক দিনে বেশি অর্ডার, পুরোনো দিনে কম; সময় অনুযায়ী সাজানো
$times = [];
for ($n = 0; $n < 170; $n++) {
    $daysAgo = 45 - (int) floor(sqrt(mt_rand(0, 46 * 46 - 1)));
    $times[] = [max(0, $daysAgo), strtotime('-' . max(0, $daysAgo) . ' days today') + mt_rand(9 * 3600, 22 * 3600)];
}
usort($times, fn($a, $b) => $a[1] <=> $b[1]);
$invoice = 1000;
foreach ($times as [$daysAgo, $ts]) {
    $created = date('Y-m-d H:i:s', min($ts, time() - 600));
    $phone = $phones[mt_rand(0, count($phones) - 1)];
    $p = $pids[mt_rand(0, count($pids) - 1)];
    $items = [['product_id' => $p['id'], 'qty' => mt_rand(1, 10) > 8 ? 2 : 1, 'price' => $p['price']]];
    if (mt_rand(1, 10) > 7) {
        $p2 = $pids[mt_rand(0, count($pids) - 1)];
        $items[] = ['product_id' => $p2['id'], 'qty' => 1, 'price' => $p2['price']];
    }
    $invoice++;
    $oid = OrderService::create($b, [
        'recipient_name' => $names[crc32($phone) % count($names)],
        'recipient_phone' => $phone,
        'recipient_address' => $addresses[crc32($phone . 'a') % count($addresses)],
        'delivery_charge' => str_contains($addresses[crc32($phone . 'a') % count($addresses)], 'ঢাকা') ? 70 : 130,
        'discount' => mt_rand(1, 10) > 8 ? 100 : 0,
        'advance_paid' => in_array($phone, $risky, true) ? 130 : 0,
    ], $items, $sources[mt_rand(0, count($sources) - 1)], null, null, 'DNJ' . $invoice);
    DB::update('orders', ['created_at' => $created, 'updated_at' => $created], ['id' => $oid]);

    // অবস্থা ঠিক করি: নতুন অর্ডারগুলো বেশিরভাগ নতুন/কনফার্ম, পুরোনোগুলো কুরিয়ারে
    $order = OrderService::find($b, $oid);
    if ($daysAgo <= 0 && mt_rand(1, 10) > 3) {
        if (mt_rand(1, 10) > 5) {
            DB::update('orders', ['status' => 'confirmed', 'confirmed_at' => $created], ['id' => $oid]);
        }
        continue;
    }
    if (mt_rand(1, 100) <= 6) {
        DB::update('orders', ['status' => 'cancelled'], ['id' => $oid]);
        continue;
    }
    if ($daysAgo <= 1 && mt_rand(1, 10) > 6) {
        DB::update('orders', ['status' => mt_rand(0, 1) ? 'hold' : 'confirmed', 'confirmed_at' => $created], ['id' => $oid]);
        continue;
    }
    $courier = mt_rand(1, 10) > 3 ? 'steadfast' : 'pathao';
    $booked = date('Y-m-d H:i:s', strtotime($created) + 3600 * mt_rand(2, 20));
    $sid = DB::insert('shipments', [
        'business_id' => $b, 'order_id' => $oid, 'courier' => $courier,
        'consignment_id' => (string) mt_rand(10000000, 99999999), 'tracking_code' => strtoupper(substr(md5((string) $oid), 0, 10)),
        'status' => 'pending', 'courier_status' => 'in_review', 'cod_expected' => $order['cod_amount'],
        'charge' => str_contains($order['recipient_address'], 'ঢাকা') ? 60 : 110,
        'booked_at' => $booked, 'created_at' => $booked, 'updated_at' => $booked,
    ]);
    DB::update('orders', ['status' => 'booked', 'confirmed_at' => $created], ['id' => $oid]);
    StockService::deductForOrder(OrderService::find($b, $oid));
    $ship = DB::one('SELECT * FROM shipments WHERE id = ?', [$sid]);
    if ($daysAgo <= 2) {
        if (mt_rand(0, 1)) {
            ShipmentService::applyStatus($ship, 'in_transit', 'in_transit', 'demo');
        }
        continue;
    }
    $returnChance = in_array($phone, $risky, true) ? 70 : 12;
    $roll = mt_rand(1, 100);
    if ($roll <= $returnChance) {
        ShipmentService::applyStatus($ship, 'returned', 'cancelled', 'demo');
    } elseif ($roll <= $returnChance + 4) {
        ShipmentService::applyStatus($ship, 'partial', 'partial_delivered', 'demo', [], round((float) $order['cod_amount'] * 0.5));
    } else {
        ShipmentService::applyStatus($ship, 'delivered', 'delivered', 'demo');
    }
    $final = date('Y-m-d H:i:s', strtotime($booked) + 86400 * mt_rand(1, 4));
    DB::update('shipments', ['delivered_at' => min($final, now())], ['id' => $sid]);
}

// ব্লক করা গ্রাহক
DB::run('UPDATE customers SET is_blocked = 1, block_reason = ? WHERE business_id = ? AND phone = ?', ['৩ বার পার্সেল ফেরত দিয়েছে', $b, $risky[0]]);

// দুটো কুরিয়ার পেমেন্ট (পুরোনো ডেলিভারিগুলোর)
foreach (['steadfast', 'pathao'] as $courier) {
    $rows = DB::all("SELECT s.consignment_id, s.cod_collected, s.charge FROM shipments s WHERE s.business_id = ? AND s.courier = ? AND s.status IN ('delivered','partial') AND s.delivered_at < ? ORDER BY s.id LIMIT 300", [$b, $courier, date('Y-m-d', strtotime('-6 days'))]);
    $csv = "consignment_id,collected_amount,delivery_charge\n";
    foreach ($rows as $i => $r) {
        $collected = (float) $r['cod_collected'] - ($i === 3 ? 200 : 0); // একটায় ইচ্ছে করে গরমিল
        $csv .= "{$r['consignment_id']},{$collected},{$r['charge']}\n";
    }
    $csv .= "99999999,1200,60\n"; // অজানা পার্সেল
    SettlementService::import($b, $courier, $csv, strtoupper($courier) . '-PAY-' . mt_rand(1000, 9999), date('Y-m-d', strtotime('-3 days')), null);
}

// খরচ
$expenses = [['ads', 9000, 'ফেসবুক বুস্ট'], ['ads', 6500, 'ফেসবুক বুস্ট — নতুন কালেকশন'], ['packaging', 2200, 'পলি ব্যাগ ও বক্স'], ['salary', 12000, 'মডারেটর বেতন'], ['rent', 5000, 'গুদাম ভাড়া'], ['utility', 1200, 'ইন্টারনেট'], ['sms', 650, 'SMS রিচার্জ']];
foreach ($expenses as $i => [$cat, $amt, $note]) {
    DB::insert('expenses', ['business_id' => $b, 'category' => $cat, 'amount' => $amt, 'spent_on' => date('Y-m-d', strtotime('-' . ($i * 3) . ' days')), 'note' => $note, 'created_by' => $uid, 'created_at' => now()]);
    DB::insert('expenses', ['business_id' => $b, 'category' => $cat, 'amount' => $amt * 0.9, 'spent_on' => date('Y-m-d', strtotime('-' . (30 + $i * 3) . ' days')), 'note' => $note, 'created_by' => $uid, 'created_at' => now()]);
}

fwrite(STDOUT, "ডেমো তৈরি: লগইন 01700000000 / demo1234\n");
