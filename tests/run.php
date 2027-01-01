<?php
/**
 * স্বয়ংক্রিয় টেস্ট — কোনো লাইব্রেরি ছাড়া। চালান: php tests/run.php
 * আলাদা in-memory SQLite ডেটাবেসে চলে, আসল ডেটায় হাত দেয় না।
 * কুরিয়ার API-র উত্তর নকল (HttpClient::fake) — নেটওয়ার্ক লাগে না।
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\DB;
use App\Core\HttpClient;
use App\Core\Migrator;
use App\Core\Request;
use App\Kernel;
use App\Services\FacebookAds;
use App\Services\Todo;
use App\Services\WebPush;
use App\Services\PhoneNotice;
use App\Services\OrderMessage;
use App\Services\AutoCall;
use App\Services\Couriers\StatusMap;
use App\Services\FraudService;
use App\Services\OrderParser;
use App\Services\OrderService;
use App\Services\Permissions;
use App\Services\Phone;
use App\Services\ProfitService;
use App\Services\Settings;
use App\Services\SettlementService;
use App\Services\ShipmentService;
use App\Services\WooImporter;
use App\Services\StockService;
use App\Services\Events;
use App\Services\Telegram;
use App\Services\Tracking;
use App\Services\Outbox;

App\Core\Env::set('APP_KEY', Crypto::generateKey());
App\Core\Env::set('APP_URL', 'http://test.local');
App\Core\Env::set('APP_DEBUG', 'true');
if ($url = getenv('TEST_DATABASE_URL')) {
    App\Core\Env::set('DATABASE_URL', $url);
    DB::connect(DB::configFromEnv());
    if (DB::driver() === 'pgsql') {
        DB::pdo()->exec('DROP SCHEMA public CASCADE; CREATE SCHEMA public');
    }
    echo 'ডেটাবেস: ' . DB::driver() . "\n";
} else {
    DB::connect(['driver' => 'sqlite', 'database' => ':memory:']);
}
Migrator::run(require BASE_PATH . '/database/schema.php');
$_SESSION = [];

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ✓ $name\n";
    } else {
        $fail++;
        echo "  ✗ $name" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}
function section(string $t): void
{
    echo "\n$t\n";
}
function makeBusiness(string $name, string $phone, string $role = 'owner'): array
{
    $uid = DB::insert('users', ['name' => $name, 'phone' => $phone, 'password' => password_hash('secret123', PASSWORD_DEFAULT), 'created_at' => now(), 'updated_at' => now()]);
    $bid = DB::insert('businesses', ['name' => $name . ' Shop', 'phone' => $phone, 'webhook_token' => random_token(24), 'created_at' => now(), 'updated_at' => now()]);
    DB::insert('business_user', ['business_id' => $bid, 'user_id' => $uid, 'role' => $role, 'created_at' => now()]);
    return ['uid' => $uid, 'bid' => $bid, 'token' => DB::value('SELECT webhook_token FROM businesses WHERE id = ?', [$bid])];
}
function actAs(int $uid, int $bid): void
{
    $_SESSION = ['user_id' => $uid, 'business_id' => $bid, '_csrf' => 'tok'];
    Auth::refresh();
}
function http(string $method, string $path, array $post = [], array $headers = [], string $raw = ''): App\Core\Response
{
    $parts = parse_url($path);
    parse_str($parts['query'] ?? '', $q);
    if ($method === 'POST' && !isset($post['_token']) && !str_starts_with($path, '/webhook')) {
        $post['_token'] = $_SESSION['_csrf'] ?? '';
    }
    $req = new Request($method, $parts['path'], $q, $post, array_change_key_case($headers, CASE_LOWER) + ['host' => 'test.local'], $raw);
    Auth::refresh();
    return Kernel::handle($req);
}
function sampleOrder(int $bid, string $phone = '01712345678', float $price = 1000, ?int $productId = null): int
{
    return OrderService::create($bid, [
        'recipient_name' => 'রহিম', 'recipient_phone' => $phone,
        'recipient_address' => 'বাসা ১২, রোড ৫, মিরপুর ১০, ঢাকা', 'delivery_charge' => 100,
    ], [['product_id' => $productId, 'name' => 'থ্রি-পিস', 'qty' => 2, 'price' => $price]]);
}

// ---------------------------------------------------------------
section('ফোন নম্বর');
check('বাংলা অঙ্ক ও +88', Phone::normalize('+৮৮০১৭১২-৩৪৫৬৭৮') === '01712345678');
check('দেশের কোড ছাড়া ১০ অঙ্ক', Phone::normalize('1812345678') === '01812345678');
check('ভুল অপারেটর কোড বাতিল', Phone::normalize('01212345678') === null);
check('ছোট নম্বর বাতিল', Phone::normalize('0171234') === null);

section('মেসেজ পার্সার');
$p = OrderParser::parse("নাম: রহিম উদ্দিন\nফোন: ০১৭১২-৩৪৫৬৭৮\nঠিকানা: বাসা ১২, রোড ৫, মিরপুর ১০, ঢাকা\nপরিমাণ: ২ পিস\nমোট: ১২৫০ টাকা");
check('লেবেলসহ বাংলা', $p['name'] === 'রহিম উদ্দিন' && $p['phone'] === '01712345678' && $p['qty'] === 2 && $p['amount'] === 1250.0 && $p['district'] === 'Dhaka', json_encode($p, JSON_UNESCAPED_UNICODE));
$p = OrderParser::parse('Rahim 01712345678 Mirpur 10, Dhaka');
check('এক লাইনের ইংরেজি', $p['name'] === 'Rahim' && $p['address'] === 'Mirpur 10, Dhaka');
$p = OrderParser::parse("Salam bhai\nAmar nam Sumi Akter\n01912345678\nHouse 5, Road 3, Uttara, Dhaka\n1 ta");
check('Banglish ও শুভেচ্ছা বাদ', $p['name'] === 'Sumi Akter' && $p['qty'] === 1 && str_starts_with($p['address'], 'House 5'));
$p = OrderParser::parse("আমার নাম নুসরাত\n01812334455\nবাসা ৩৪, ধানমন্ডি, ঢাকা\nব্লক প্রিন্ট থ্রি-পিস ২ পিস");
check('পণ্যের লাইন ঠিকানায় যায় না', $p['product'] === 'ব্লক প্রিন্ট থ্রি-পিস' && $p['qty'] === 2 && !str_contains($p['address'], 'থ্রি-পিস'), json_encode($p, JSON_UNESCAPED_UNICODE));
check('জেলা: চট্টগ্রাম', OrderParser::detectDistrict('আগ্রাবাদ, চট্টগ্রাম') === 'Chattogram');

section('স্ট্যাটাস ম্যাপ');
check('Steadfast cancelled = রিটার্ন', StatusMap::steadfast('cancelled') === 'returned');
check('Steadfast delivered_approval_pending = ডেলিভারড', StatusMap::steadfast('delivered_approval_pending') === 'delivered');
check('Pathao webhook order.delivered', StatusMap::pathao('order.delivered') === 'delivered');
check('Pathao Delivery Failed = পথে', StatusMap::pathao('Delivery Failed') === 'in_transit');
check('Pathao Partial Delivery', StatusMap::pathao('Partial_Delivery') === 'partial');
check('Pathao Pickup Cancelled = বুকিং বাতিল', StatusMap::pathao('Pickup Cancelled') === 'cancelled');

// ---------------------------------------------------------------
$A = makeBusiness('আলিফ', '01711111111');
$B = makeBusiness('বর্ণ', '01822222222');
actAs($A['uid'], $A['bid']);
$pid = DB::insert('products', ['business_id' => $A['bid'], 'name' => 'থ্রি-পিস', 'sku' => 'TP-1', 'sale_price' => 1000, 'cost_price' => 600, 'stock' => 10, 'created_at' => now(), 'updated_at' => now()]);

section('অর্ডার');
$oid = sampleOrder($A['bid'], '01712345678', 1000, $pid);
$o = OrderService::find($A['bid'], $oid);
check('মোট ও COD হিসাব', (float) $o['subtotal'] === 2000.0 && (float) $o['total'] === 2100.0 && (float) $o['cod_amount'] === 2100.0);
check('ক্রয়মূল্য লক হয়েছে', (float) $o['items'][0]['cost_at_sale'] === 600.0);
check('ইনভয়েস তৈরি', str_starts_with($o['invoice'], 'DNJ'));
$t = OrderService::totals([['qty' => 1, 'price' => 500]], 120, 50, 120);
check('ছাড় ও অগ্রিম বাদে COD', $t['total'] === 570.0 && $t['cod_amount'] === 450.0);
$threw = false;
try { OrderService::changeStatus($o, 'delivered'); } catch (RuntimeException $e) { $threw = true; }
check('নতুন অর্ডার সরাসরি ডেলিভারড করা যায় না', $threw);
OrderService::changeStatus($o, 'confirmed');
check('কনফার্ম হলো', DB::value('SELECT status FROM orders WHERE id = ?', [$oid]) === 'confirmed');
$dupe = sampleOrder($A['bid'], '01712345678');
check('ডুপ্লিকেট ধরা', count(OrderService::duplicates($A['bid'], '01712345678', $dupe)) === 1);
OrderService::changeStatus(OrderService::find($A['bid'], $dupe), 'cancelled');

// ---------------------------------------------------------------
section('Steadfast বুকিং (নকল API)');
Settings::set($A['bid'], 'steadfast_api_key', 'KEY123');
Settings::set($A['bid'], 'steadfast_secret_key', 'SEC456');
check('গোপন কী এনক্রিপ্ট করে রাখা', !str_contains((string) DB::value('SELECT value FROM settings WHERE ' . DB::ident('key') . " = 'steadfast_api_key'"), 'KEY123'));
Settings::flush();
check('এনক্রিপ্ট করা কী আবার পড়া যায়', Settings::get($A['bid'], 'steadfast_api_key') === 'KEY123');
HttpClient::fake(function ($method, $url, $headers, $body) {
    if (str_ends_with($url, '/create_order')) {
        return ['status' => 200, 'body' => json_encode(['status' => 200, 'consignment' => ['consignment_id' => 1424107, 'tracking_code' => '15BAEB8A', 'status' => 'in_review']])];
    }
    return ['status' => 404, 'body' => '{}'];
});
$r = ShipmentService::book($A['bid'], [$oid], 'steadfast');
$sent = HttpClient::$sent[0] ?? [];
check('একটা পার্সেল বুক হলো', $r['booked'] === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
check('সঠিক হেডার গেল', ($sent['headers']['Api-Key'] ?? '') === 'KEY123' && ($sent['headers']['Secret-Key'] ?? '') === 'SEC456');
check('সঠিক URL ও COD', str_starts_with($sent['url'] ?? '', 'https://portal.packzy.com/api/v1/create_order') && ($sent['body']['cod_amount'] ?? 0) == 2100);
$ship = DB::one('SELECT * FROM shipments WHERE order_id = ?', [$oid]);
check('শিপমেন্ট সেভ', $ship['consignment_id'] === '1424107' && $ship['tracking_code'] === '15BAEB8A');
check('অর্ডার বুকড', DB::value('SELECT status FROM orders WHERE id = ?', [$oid]) === 'booked');
check('স্টক কমেছে (১০ → ৮)', (int) DB::value('SELECT stock FROM products WHERE id = ?', [$pid]) === 8);
$r2 = ShipmentService::book($A['bid'], [$oid], 'steadfast');
check('একই অর্ডার দ্বিতীয়বার বুক হয় না', $r2['booked'] === 0 && count($r2['skipped']) === 1);

// বাল্ক বুকিং: একটা সফল, একটা ব্যর্থ
$o2 = sampleOrder($A['bid'], '01911111111');
$o3 = sampleOrder($A['bid'], '01922222222');
foreach ([$o2, $o3] as $x) { OrderService::changeStatus(OrderService::find($A['bid'], $x), 'confirmed'); }
$inv2 = DB::value('SELECT invoice FROM orders WHERE id = ?', [$o2]);
$inv3 = DB::value('SELECT invoice FROM orders WHERE id = ?', [$o3]);
HttpClient::fake(fn($m, $url, $h, $body) => str_ends_with($url, '/bulk-order/extended')
    ? ['status' => 200, 'body' => json_encode(['status' => 200, 'data' => [
        ['invoice' => $inv2, 'consignment_id' => 555, 'tracking_code' => 'AAA', 'status' => 'success'],
        ['invoice' => $inv3, 'status' => 'error', 'error' => ['The recipient address must be at least 10 characters.']],
    ]])]
    : ['status' => 500, 'body' => '']);
$r = ShipmentService::book($A['bid'], [$o2, $o3], 'steadfast');
check('বাল্ক: ১টা সফল, ১টা ব্যর্থ', $r['booked'] === 1 && count($r['failed']) === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
check('বাল্ক বডি একটা তালিকা', is_array(HttpClient::$sent[0]['body']) && count(HttpClient::$sent[0]['body']) === 2 && isset(HttpClient::$sent[0]['body'][0]['invoice']));
check('ব্যর্থটা কনফার্মেই থাকলো', DB::value('SELECT status FROM orders WHERE id = ?', [$o3]) === 'confirmed');

section('ব্লক করা গ্রাহক');
DB::run('UPDATE customers SET is_blocked = 1 WHERE business_id = ? AND phone = ?', [$A['bid'], '01922222222']);
$r = ShipmentService::book($A['bid'], [$o3], 'steadfast');
check('ব্লক গ্রাহকের অর্ডার বুক হয় না', $r['booked'] === 0 && count($r['skipped']) === 1);

// ---------------------------------------------------------------
section('Steadfast webhook');
HttpClient::fake(null);
$path = '/webhook/steadfast/' . $A['token'];
$payload = json_encode(['consignment_id' => '1424107', 'invoice' => $o['invoice'], 'status' => 'delivered', 'cod_amount' => 2100, 'updated_at' => '2026-11-30 10:00:00']);
$res = http('POST', $path, [], ['Authorization' => 'Bearer wrong', 'Content-Type' => 'application/json'], $payload);
check('টোকেন সেট না থাকলে/ভুল হলে ৪০১', $res->status === 401);
Settings::set($A['bid'], 'steadfast_webhook_token', 'hook-secret');
$res = http('POST', $path, [], ['Authorization' => 'Bearer hook-secret', 'Content-Type' => 'application/json'], $payload);
check('সঠিক টোকেনে ২০০', $res->status === 200, $res->body);
check('অর্ডার ডেলিভারড', DB::value('SELECT status FROM orders WHERE id = ?', [$oid]) === 'delivered');
check('আদায় টাকা সেভ', (float) DB::value('SELECT cod_collected FROM shipments WHERE order_id = ?', [$oid]) === 2100.0);
$events = (int) DB::value('SELECT COUNT(*) FROM shipment_events WHERE shipment_id = ?', [$ship['id']]);
http('POST', $path, [], ['Authorization' => 'Bearer hook-secret', 'Content-Type' => 'application/json'], $payload);
check('একই webhook দুবার এলে নতুন ইভেন্ট হয় না', (int) DB::value('SELECT COUNT(*) FROM shipment_events WHERE shipment_id = ?', [$ship['id']]) === $events);
$old = json_encode(['consignment_id' => '1424107', 'status' => 'pending', 'updated_at' => '2026-11-29 09:00:00']);
http('POST', $path, [], ['Authorization' => 'Bearer hook-secret', 'Content-Type' => 'application/json'], $old);
check('দেরিতে আসা পুরোনো ইভেন্ট উপেক্ষা', DB::value('SELECT status FROM shipments WHERE id = ?', [$ship['id']]) === 'delivered');
$res = http('POST', '/webhook/steadfast/' . $B['token'], [], ['Authorization' => 'Bearer hook-secret', 'Content-Type' => 'application/json'], $payload);
check('অন্য দোকানের টোকেনে কাজ হয় না', $res->status === 401);
actAs($A['uid'], $A['bid']);
http('POST', '/settings/steadfast', ['steadfast_api_key' => Settings::masked($A['bid'], 'steadfast_api_key'), 'steadfast_secret_key' => '', 'steadfast_webhook_token' => '', 'return_charge_steadfast' => '']);
Settings::flush();
check('ফাঁকা/মাস্ক করা গোপন ঘর সেভ করলে আগের মান থাকে', Settings::get($A['bid'], 'steadfast_webhook_token') === 'hook-secret' && Settings::get($A['bid'], 'steadfast_secret_key') === 'SEC456');
http('POST', '/settings/steadfast', ['steadfast_webhook_token' => 'new-hook']);
Settings::flush();
check('নতুন মান দিলে বদলায়', Settings::get($A['bid'], 'steadfast_webhook_token') === 'new-hook');
http('POST', '/settings/steadfast-token');
Settings::flush();
$gen = (string) Settings::get($A['bid'], 'steadfast_webhook_token');
check('প্যানেল নিজে টোকেন তৈরি করে (Steadfast-এর অনুমোদিত অক্ষরে)', $gen !== 'new-hook' && strlen($gen) >= 40 && preg_match('/^[A-Za-z0-9_-]+$/', $gen) === 1);
$page = http('GET', '/settings?tab=couriers');
check('কুরিয়ার পেজে টোকেন কপির জন্য দেখায়', str_contains($page->body, 'id="sfToken"') && str_contains($page->body, $gen));
$_SESSION['_pathao_stores'][$A['bid']] = [['id' => 555001, 'name' => 'A-এর স্টোর']];
$pageA = http('GET', '/settings?tab=couriers');
$_SESSION['user_id'] = $B['uid'];
$_SESSION['business_id'] = $B['bid']; // সেশনে A-এর স্টোর তালিকা রেখেই দোকান বদল
$pageB = http('GET', '/settings?tab=couriers');
check('Pathao স্টোরের তালিকা দোকান আলাদা রাখে', str_contains($pageA->body, '555001') && !str_contains($pageB->body, '555001'));
actAs($A['uid'], $A['bid']);
Settings::set($A['bid'], 'steadfast_webhook_token', 'hook-secret');

section('রিটার্ন হলে স্টক ফেরত');
$sid2 = (int) DB::value('SELECT id FROM shipments WHERE order_id = ?', [$o2]);
Settings::set($A['bid'], 'default_return_charge', '60');
ShipmentService::applyStatus(DB::one('SELECT * FROM shipments WHERE id = ?', [$sid2]), 'returned', 'cancelled', 'test');
check('অর্ডার রিটার্ন', DB::value('SELECT status FROM orders WHERE id = ?', [$o2]) === 'returned');
check('রিটার্ন তালিকায় অপেক্ষমাণ', DB::value('SELECT status FROM returns WHERE order_id = ?', [$o2]) === 'pending');
check('রিটার্ন চার্জ বসেছে', (float) DB::value('SELECT return_charge FROM shipments WHERE id = ?', [$sid2]) === 60.0);
ShipmentService::applyStatus(DB::one('SELECT * FROM shipments WHERE id = ?', [$sid2]), 'in_transit', 'x', 'test');
check('চূড়ান্ত অবস্থা থেকে পেছনে যায় না', DB::value('SELECT status FROM shipments WHERE id = ?', [$sid2]) === 'returned');

// ---------------------------------------------------------------
section('Pathao (নকল API)');
foreach (['pathao_client_id' => 'cid', 'pathao_client_secret' => 'csec', 'pathao_username' => 'm@x.com', 'pathao_password' => 'pw', 'pathao_store_id' => '777'] as $k => $v) {
    Settings::set($A['bid'], $k, $v);
}
$o4 = sampleOrder($A['bid'], '01633333333');
OrderService::changeStatus(OrderService::find($A['bid'], $o4), 'confirmed');
$tokenCalls = 0;
HttpClient::fake(function ($m, $url, $h, $body) use (&$tokenCalls) {
    if (str_ends_with($url, '/issue-token')) {
        $tokenCalls++;
        return ['status' => 200, 'body' => json_encode(['token_type' => 'Bearer', 'expires_in' => 432000, 'access_token' => 'AT1', 'refresh_token' => 'RT1'])];
    }
    if (str_ends_with($url, '/aladdin/api/v1/orders')) {
        if (($h['Authorization'] ?? '') !== 'Bearer AT1') {
            return ['status' => 401, 'body' => '{"message":"Unauthorized"}'];
        }
        return ['status' => 200, 'body' => json_encode(['message' => 'Order Created Successfully', 'type' => 'success', 'code' => 200, 'data' => ['consignment_id' => 'DA0912ABCD', 'merchant_order_id' => $body['merchant_order_id'], 'order_status' => 'Pending', 'delivery_fee' => 110]])];
    }
    return ['status' => 404, 'body' => '{}'];
});
$r = ShipmentService::book($A['bid'], [$o4], 'pathao');
$orderReq = array_values(array_filter(HttpClient::$sent, fn($s) => str_ends_with($s['url'], '/orders')))[0] ?? [];
check('Pathao বুক হলো', $r['booked'] === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
check('password grant দিয়ে টোকেন', ($tokenCalls === 1) && (HttpClient::$sent[0]['body']['grant_type'] ?? '') === 'password');
check('store_id, delivery_type, ওজন', ($orderReq['body']['store_id'] ?? 0) === 777 && ($orderReq['body']['delivery_type'] ?? 0) === 48 && ($orderReq['body']['item_weight'] ?? 0) >= 0.5);
check('ডেলিভারি চার্জ সেভ', (float) DB::value('SELECT charge FROM shipments WHERE order_id = ?', [$o4]) === 110.0);
check('টোকেন ক্যাশ হয়েছে', Settings::get($A['bid'], 'pathao_access_token') === 'AT1');

section('Pathao webhook');
HttpClient::fake(null);
Settings::set($A['bid'], 'pathao_webhook_secret', 'pth-secret');
$res = http('POST', '/webhook/pathao/' . $A['token'], [], ['Content-Type' => 'application/json'], json_encode(['event' => 'webhook_integration']));
check('ইন্টিগ্রেশন চ্যালেঞ্জে ২০২ ও হেডার', $res->status === 202 && isset($res->headers['X-Pathao-Merchant-Webhook-Integration-Secret']));
$res = http('POST', '/webhook/pathao/' . $A['token'], [], ['Content-Type' => 'application/json', 'X-Pathao-Signature' => 'bad'], json_encode(['consignment_id' => 'DA0912ABCD', 'event' => 'order.delivered']));
check('ভুল সিগনেচারে ৪০১', $res->status === 401);
$res = http('POST', '/webhook/pathao/' . $A['token'], [], ['Content-Type' => 'application/json', 'X-Pathao-Signature' => 'pth-secret'], json_encode(['consignment_id' => 'DA0912ABCD', 'event' => 'order.delivered', 'collected_amount' => 2100]));
check('সঠিক সিগনেচারে ডেলিভারড', $res->status === 202 && DB::value('SELECT status FROM orders WHERE id = ?', [$o4]) === 'delivered');

// ---------------------------------------------------------------
section('ফ্রড চেক');
HttpClient::fake(function ($m, $url) {
    if (str_contains($url, '/fraud_check/score/')) {
        return ['status' => 200, 'body' => json_encode(['status' => 200, 'phone' => '01755555555', 'score' => 20, 'level' => 'low', 'delivered_count' => 8, 'cancelled_count' => 2])];
    }
    if (str_contains($url, '/user/success')) {
        return ['status' => 200, 'body' => json_encode(['type' => 'success', 'data' => ['customer' => ['total_delivery' => 5, 'successful_delivery' => 4]]])];
    }
    if (str_ends_with($url, '/issue-token')) {
        return ['status' => 200, 'body' => json_encode(['access_token' => 'AT1', 'refresh_token' => 'RT1', 'expires_in' => 432000])];
    }
    return ['status' => 404, 'body' => '{}'];
});
$f = FraudService::check($A['bid'], '01755555555');
check('দুই কুরিয়ার মিলিয়ে (৮+৪)/(১০+৫) = ৮০%', $f['delivered'] === 12 && $f['total'] === 15 && $f['rate'] === 80 && $f['level'] === 'safe', json_encode($f, JSON_UNESCAPED_UNICODE));
check('নতুন Steadfast endpoint ব্যবহার', (bool) array_filter(HttpClient::$sent, fn($s) => str_contains($s['url'], '/fraud_check/score/01755555555')));
$calls = count(HttpClient::$sent);
FraudService::check($A['bid'], '01755555555');
check('২৪ ঘণ্টার ক্যাশ — আবার API কল হয় না', count(HttpClient::$sent) === $calls);
HttpClient::fake(null);
// নেটওয়ার্ক ডেটা: B দোকানের রিটার্ন A দেখতে পাবে (শুধু সংখ্যা)
actAs($B['uid'], $B['bid']);
$bo = sampleOrder($B['bid'], '01788888888');
OrderService::changeStatus(OrderService::find($B['bid'], $bo), 'confirmed');
$bs = DB::insert('shipments', ['business_id' => $B['bid'], 'order_id' => $bo, 'courier' => 'redx', 'consignment_id' => 'X1', 'status' => 'pending', 'cod_expected' => 100, 'created_at' => now()]);
ShipmentService::applyStatus(DB::one('SELECT * FROM shipments WHERE id = ?', [$bs]), 'returned', 'returned', 'test');
DB::run('UPDATE customers SET is_blocked = 1 WHERE business_id = ? AND phone = ?', [$B['bid'], '01788888888']);
actAs($A['uid'], $A['bid']);
$f = FraudService::check($A['bid'], '01788888888', false, false);
check('অন্য দোকানের রিটার্ন নেটওয়ার্কে গোনা হয়', $f['returned'] === 1 && $f['blocked_by'] === 1 && $f['level'] === 'risky');

// ---------------------------------------------------------------
section('WooCommerce webhook');
$intToken = random_token(18);
$secret = 'woo-secret';
DB::insert('integrations', ['business_id' => $A['bid'], 'type' => 'woocommerce', 'name' => 'Site', 'token' => $intToken, 'secret' => Crypto::encrypt($secret), 'is_active' => 1, 'created_at' => now()]);
$woo = json_encode([
    'id' => 9001, 'number' => '9001', 'status' => 'processing', 'payment_method' => 'cod', 'total' => '2120.00', 'shipping_total' => '120.00', 'discount_total' => '0',
    'billing' => ['first_name' => 'Karim', 'last_name' => 'Ahmed', 'phone' => '+8801766666666', 'address_1' => 'House 7, Road 2', 'city' => 'Dhanmondi', 'state' => 'BD-13'],
    'shipping' => ['first_name' => '', 'last_name' => '', 'address_1' => '', 'city' => ''],
    'line_items' => [['name' => 'থ্রি-পিস', 'sku' => 'TP-1', 'quantity' => 2, 'total' => '2000.00']],
]);
$sig = base64_encode(hash_hmac('sha256', $woo, $secret, true));
$res = http('POST', '/webhook/woocommerce/' . $intToken, [], ['Content-Type' => 'application/json', 'X-WC-Webhook-Signature' => 'nope', 'X-WC-Webhook-Topic' => 'order.created'], $woo);
check('ভুল সিগনেচারে ৪০১', $res->status === 401);
$res = http('POST', '/webhook/woocommerce/' . $intToken, [], ['Content-Type' => 'application/json', 'X-WC-Webhook-Signature' => $sig, 'X-WC-Webhook-Topic' => 'order.created'], $woo);
$wo = DB::one("SELECT * FROM orders WHERE external_id = '9001'");
check('অর্ডার তৈরি', $res->status === 200 && $wo !== null, $res->body);
check('ফোন, ডেলিভারি চার্জ, SKU মিলেছে', $wo && $wo['recipient_phone'] === '01766666666' && (float) $wo['delivery_charge'] === 120.0 && (int) DB::value('SELECT product_id FROM order_items WHERE order_id = ?', [$wo['id']]) === $pid);
http('POST', '/webhook/woocommerce/' . $intToken, [], ['Content-Type' => 'application/json', 'X-WC-Webhook-Signature' => $sig, 'X-WC-Webhook-Topic' => 'order.created'], $woo);
check('একই অর্ডার দুবার আসে না', (int) DB::value("SELECT COUNT(*) FROM orders WHERE external_id = '9001'") === 1);
$res = http('POST', '/webhook/woocommerce/' . $intToken, ['webhook_id' => '12'], ['Content-Type' => 'application/x-www-form-urlencoded'], 'webhook_id=12');
check('WooCommerce ping-এ ২০০', $res->status === 200);
$intId = (int) DB::value('SELECT id FROM integrations WHERE token = ?', [$intToken]);
$dupBlocked = false;
try {
    OrderService::create($A['bid'], ['recipient_name' => 'X', 'recipient_phone' => '01766666666', 'recipient_address' => 'ঢাকা'], [['name' => 'x', 'qty' => 1, 'price' => 1]], 'woocommerce', '9001', $intId);
} catch (\PDOException $e) {
    $dupBlocked = str_starts_with((string) $e->getCode(), '23');
}
check('একসাথে দুটো webhook এলেও ডাটাবেস দ্বিতীয় কপি আটকায়', $dupBlocked && (int) DB::value("SELECT COUNT(*) FROM orders WHERE external_id = '9001'") === 1);
$wooCancel = json_encode(array_merge(json_decode($woo, true), ['status' => 'cancelled']));
$res = http('POST', '/webhook/woocommerce/' . $intToken, [], ['Content-Type' => 'application/json', 'X-WC-Webhook-Signature' => base64_encode(hash_hmac('sha256', $wooCancel, $secret, true)), 'X-WC-Webhook-Topic' => 'order.updated'], $wooCancel);
check('Woo-তে বাতিল (order.updated) হলে প্যানেলেও বাতিল', DB::value("SELECT status FROM orders WHERE external_id = '9001'") === 'cancelled', $res->body);

// ---------------------------------------------------------------
section('COD মিলানো');
$cid1 = DB::value('SELECT consignment_id FROM shipments WHERE order_id = ?', [$oid]);
$csv = "Consignment ID,Collected Amount,Delivery Charge\n$cid1,2000,60\n00000,500,60\n";
$r = SettlementService::import($A['bid'], 'steadfast', $csv, 'PAY-1', today(), 1880.0);
check('গরমিল ধরা (২১০০ পাওনা, ২০০০ এসেছে)', $r['mismatch'] === 1 && $r['not_found'] === 1, json_encode($r));
check('নিট = আদায় − চার্জ', (float) DB::value('SELECT settled_amount FROM shipments WHERE consignment_id = ?', [$cid1]) === 1940.0);
$r = SettlementService::import($A['bid'], 'steadfast', $csv, 'PAY-1', today(), null);
check('একই পার্সেল দ্বিতীয়বার "আগেই পেয়েছেন"', $r['duplicate'] === 1);
$csv2 = "consignment_id;cod;fee\n555;2100;60\n";
$r = SettlementService::import($A['bid'], 'steadfast', $csv2, null, null, null);
check('সেমিকোলন CSV', $r['matched'] + $r['mismatch'] + $r['not_found'] === 1);

// ---------------------------------------------------------------
section('লাভের হিসাব');
$fresh = makeBusiness('গ', '01633333000');
$pp = DB::insert('products', ['business_id' => $fresh['bid'], 'name' => 'X', 'sale_price' => 1000, 'cost_price' => 600, 'stock' => 5, 'created_at' => now(), 'updated_at' => now()]);
$x1 = OrderService::create($fresh['bid'], ['recipient_name' => 'ক', 'recipient_phone' => '01511111111', 'recipient_address' => 'মিরপুর ১০, ঢাকা ১২১৬', 'delivery_charge' => 100], [['product_id' => $pp, 'qty' => 1, 'price' => 1000]]);
$x2 = OrderService::create($fresh['bid'], ['recipient_name' => 'খ', 'recipient_phone' => '01522222222', 'recipient_address' => 'মিরপুর ১০, ঢাকা ১২১৬', 'delivery_charge' => 100], [['product_id' => $pp, 'qty' => 1, 'price' => 1000]]);
foreach ([[$x1, 'delivered'], [$x2, 'returned']] as [$xid, $st]) {
    $sid = DB::insert('shipments', ['business_id' => $fresh['bid'], 'order_id' => $xid, 'courier' => 'steadfast', 'consignment_id' => 'P' . $xid, 'status' => 'pending', 'cod_expected' => 1100, 'charge' => 60, 'created_at' => now()]);
    ShipmentService::applyStatus(DB::one('SELECT * FROM shipments WHERE id = ?', [$sid]), $st, $st, 'test');
}
DB::run('UPDATE shipments SET return_charge = 50 WHERE order_id = ?', [$x2]);
DB::insert('expenses', ['business_id' => $fresh['bid'], 'category' => 'ads', 'amount' => 200, 'spent_on' => today(), 'created_at' => now()]);
$s = ProfitService::summary($fresh['bid'], date('Y-m-01'), today());
// বিক্রি ১১০০ − ক্রয় ৬০০ − কুরিয়ার (৬০+৬০) − রিটার্ন ৫০ − খরচ ২০০ = ১৩০
check('আসল লাভ = ১৩০', $s['net'] === 130.0, json_encode($s));
check('রিটার্ন হার ৫০%', $s['return_rate'] === 50.0);

// ---------------------------------------------------------------
section('নিরাপত্তা ও অনুমতি (HTTP)');
actAs($A['uid'], $A['bid']);
$res = http('GET', '/orders/' . $bo);
check('অন্য দোকানের অর্ডার দেখা যায় না (৪০৪)', $res->status === 404);
$res = http('POST', '/orders/' . $oid . '/status', ['status' => 'cancelled', '_token' => 'wrong']);
check('CSRF টোকেন ছাড়া POST আটকায় (৪১৯)', $res->status === 419);
$packer = DB::insert('users', ['name' => 'প্যাকার', 'phone' => '01700000099', 'password' => password_hash('x', PASSWORD_DEFAULT), 'created_at' => now(), 'updated_at' => now()]);
DB::insert('business_user', ['business_id' => $A['bid'], 'user_id' => $packer, 'role' => 'packer', 'created_at' => now()]);
actAs($packer, $A['bid']);
check('প্যাকার সেটিংস দেখতে পারে না (৪০৩)', http('GET', '/settings')->status === 403);
check('প্যাকার লাভ দেখতে পারে না (৪০৩)', http('GET', '/reports/profit')->status === 403);
check('প্যাকার অর্ডার দেখতে পারে', http('GET', '/orders')->status === 200);
actAs($A['uid'], $A['bid']);
Permissions::save($A['bid'], ['packer' => ['orders.view', 'labels.print', 'reports.profit']]);
actAs($packer, $A['bid']);
check('মালিক অনুমতি দিলে প্যাকার লাভ দেখে', http('GET', '/reports/profit')->status === 200);
$_SESSION = [];
Auth::refresh();
check('লগইন ছাড়া রিডাইরেক্ট', http('GET', '/orders')->status === 302);
$res = http('POST', '/login', ['_token' => 'tok', 'login' => '01711111111', 'password' => 'bad'] );
check('ভুল পাসওয়ার্ডে লগইন হয় না', !isset($_SESSION['user_id']));
$_SESSION['_csrf'] = 'tok';
http('POST', '/login', ['_token' => 'tok', 'login' => '০১৭১১১১১১১১', 'password' => 'secret123']);
check('বাংলা অঙ্কের নম্বরে লগইন', ($_SESSION['user_id'] ?? null) === $A['uid']);

// ---------------------------------------------------------------
section('রিটার্ন: হাতে পেলে তবেই স্টক');
actAs($A['uid'], $A['bid']);
$rp = DB::insert('products', ['business_id' => $A['bid'], 'name' => 'রিটার্ন-পণ্য', 'sku' => 'RT-1', 'sale_price' => 500, 'cost_price' => 300, 'stock' => 10, 'low_stock_alert' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
$ro = OrderService::create($A['bid'], ['recipient_name' => 'করিম', 'recipient_phone' => '01933333333', 'recipient_address' => 'বাসা ৫, রোড ২, ধানমন্ডি, ঢাকা', 'delivery_charge' => 80], [['product_id' => $rp, 'name' => 'রিটার্ন-পণ্য', 'qty' => 3, 'price' => 500]]);
OrderService::changeStatus(OrderService::find($A['bid'], $ro), 'confirmed');
StockService::deductForOrder(OrderService::find($A['bid'], $ro));
$rs = DB::insert('shipments', ['business_id' => $A['bid'], 'order_id' => $ro, 'courier' => 'steadfast', 'consignment_id' => 'RT9', 'status' => 'in_transit', 'cod_expected' => 1580, 'created_at' => now(), 'updated_at' => now()]);
DB::update('orders', ['status' => 'in_transit'], ['id' => $ro]);
check('বুকিংয়ের পর স্টক ৭', (int) DB::value('SELECT stock FROM products WHERE id = ?', [$rp]) === 7);
ShipmentService::applyStatus(DB::one('SELECT * FROM shipments WHERE id = ?', [$rs]), 'returned', 'cancelled', 'test');
check('কুরিয়ার রিটার্ন দেখালে স্টক এখনো ৭ (পণ্য হাতে আসেনি)', (int) DB::value('SELECT stock FROM products WHERE id = ?', [$rp]) === 7);
$ret = DB::one('SELECT * FROM returns WHERE order_id = ?', [$ro]);
check('রিটার্ন তৈরি, চার্জসহ', $ret && $ret['status'] === 'pending' && (float) $ret['return_charge'] === 60.0);
$itemId = (int) DB::value('SELECT id FROM order_items WHERE order_id = ?', [$ro]);
$res = http('POST', '/returns/' . $ret['id'] . '/receive', ['good' => [$itemId => 2], 'note' => '১টা ছেঁড়া']);
$ret = DB::one('SELECT * FROM returns WHERE order_id = ?', [$ro]);
check('গ্রহণ: ২টা ভালো স্টকে, ১টা নষ্ট', $res->status === 302 && (int) DB::value('SELECT stock FROM products WHERE id = ?', [$rp]) === 9 && $ret['status'] === 'received' && (int) $ret['damaged_qty'] === 1);
$res = http('POST', '/returns/' . $ret['id'] . '/receive', ['good' => [$itemId => 3]]);
check('একই রিটার্ন দুবার গ্রহণ হয় না', (int) DB::value('SELECT stock FROM products WHERE id = ?', [$rp]) === 9);
check('রিটার্ন পেজ', http('GET', '/returns')->status === 200 && http('GET', '/returns?status=received')->status === 200);

// ---------------------------------------------------------------
section('বিজ্ঞাপন ট্র্যাকিং (Meta/TikTok/GA4)');
foreach (['meta_pixel_id' => '123456789012345', 'meta_capi_token' => 'EAAtoken', 'tiktok_pixel_code' => 'CTT123', 'tiktok_access_token' => 'tt-token', 'ga4_measurement_id' => 'G-ABC123', 'ga4_api_secret' => 'gasecret', 'meta_event_confirmed' => 'Lead'] as $k => $v) {
    Settings::set($A['bid'], $k, $v);
}
$calls = [];
HttpClient::fake(function ($m, $url, $h, $body) use (&$calls) {
    $calls[] = ['url' => $url, 'headers' => $h, 'body' => $body];
    if (str_contains($url, 'graph.facebook.com')) {
        return ['status' => 200, 'body' => '{"events_received":1}'];
    }
    if (str_contains($url, 'tiktok')) {
        return ['status' => 200, 'body' => '{"code":0,"message":"OK"}'];
    }
    if (str_contains($url, 'google-analytics')) {
        return ['status' => 204, 'body' => ''];
    }
    if (str_contains($url, 'api.telegram.org')) {
        return ['status' => 200, 'body' => '{"ok":true}'];
    }
    return ['status' => 404, 'body' => '{}'];
});
$to = OrderService::create($A['bid'], ['recipient_name' => 'Sumon Ahmed', 'recipient_phone' => '01944444444', 'recipient_address' => 'বাসা ১, মিরপুর, ঢাকা', 'delivery_charge' => 100], [['product_id' => $rp, 'name' => 'রিটার্ন-পণ্য', 'qty' => 2, 'price' => 500]]);
OrderService::changeStatus(OrderService::find($A['bid'], $to), 'confirmed');
check('কনফার্মে শুধু Meta-র Lead জমা (বাকিদের কনফার্ম ইভেন্ট ফাঁকা)', DB::value("SELECT COUNT(*) FROM outbox WHERE business_id = ? AND ref = ?", [$A['bid'], "order:$to:confirmed"]) == 1);
$d = Outbox::drain(5, 50);
$meta = array_values(array_filter($calls, fn($c) => str_contains($c['url'], 'graph.facebook.com')))[0] ?? null;
check('Meta-তে পাঠানো হলো', $d['sent'] >= 1 && $meta && str_contains($meta['url'], '/123456789012345/events'));
check('ফোন 8801… করে SHA-256', $meta && $meta['body']['data'][0]['user_data']['ph'][0] === hash('sha256', '8801944444444'));
check('নামের প্রথম অংশ হ্যাশ, কাঁচা নাম যায় না', $meta && $meta['body']['data'][0]['user_data']['fn'][0] === hash('sha256', 'sumon') && !str_contains(json_encode($meta['body']), 'Sumon'));
check('মূল্য ও মুদ্রা', $meta && $meta['body']['data'][0]['custom_data']['value'] == 1100 && $meta['body']['data'][0]['custom_data']['currency'] === 'BDT' && $meta['body']['data'][0]['event_name'] === 'Lead');
$ts = DB::insert('shipments', ['business_id' => $A['bid'], 'order_id' => $to, 'courier' => 'steadfast', 'consignment_id' => 'TR1', 'status' => 'in_transit', 'cod_expected' => 1100, 'created_at' => now(), 'updated_at' => now()]);
DB::update('orders', ['status' => 'in_transit'], ['id' => $to]);
$calls = [];
ShipmentService::applyStatus(DB::one('SELECT * FROM shipments WHERE id = ?', [$ts]), 'delivered', 'delivered', 'test');
Outbox::drain(5, 50);
$byHost = fn($h) => array_values(array_filter($calls, fn($c) => str_contains($c['url'], $h)));
check('ডেলিভারিতে তিন প্ল্যাটফর্মেই গেল', count($byHost('graph.facebook.com')) === 1 && count($byHost('tiktok')) === 1 && count($byHost('google-analytics')) === 1);
check('Meta Purchase, TikTok CompletePayment, GA4 purchase', ($byHost('graph.facebook.com')[0]['body']['data'][0]['event_name'] ?? '') === 'Purchase'
    && ($byHost('tiktok')[0]['body']['data'][0]['event'] ?? '') === 'CompletePayment' && ($byHost('google-analytics')[0]['body']['events'][0]['name'] ?? '') === 'purchase');
check('TikTok ফোন +8801… হ্যাশ, টোকেন হেডারে', ($byHost('tiktok')[0]['body']['data'][0]['user']['phone'] ?? '') === hash('sha256', '+8801944444444') && ($byHost('tiktok')[0]['headers']['Access-Token'] ?? '') === 'tt-token');
check('GA4 transaction_id = ইনভয়েস', ($byHost('google-analytics')[0]['body']['events'][0]['params']['transaction_id'] ?? '') === DB::value('SELECT invoice FROM orders WHERE id = ?', [$to]));
$calls = [];
Events::orderStatusChanged($to, 'in_transit', 'delivered');
Outbox::drain(5, 50);
check('একই ইভেন্ট দুবার যায় না', count($calls) === 0);

// ব্যর্থ হলে পরে আবার, ভুল টোকেন হলে থামে
HttpClient::fake(fn($m, $url) => str_contains($url, 'graph.facebook.com') ? ['status' => 500, 'body' => '{"error":{"message":"temporary"}}'] : ['status' => 400, 'body' => '{"code":40001,"message":"bad token"}']);
$tf = sampleOrder($A['bid'], '01955555555');
OrderService::changeStatus(OrderService::find($A['bid'], $tf), 'confirmed');
Outbox::drain(5, 50);
$row = DB::one('SELECT * FROM outbox WHERE ref = ? AND kind = ?', ["order:$tf:confirmed", 'meta']);
check('সাময়িক ভুলে আবার চেষ্টার সারিতে', $row['status'] === 'pending' && (int) $row['attempts'] === 1 && $row['next_at'] > now() && str_contains($row['last_error'], 'temporary'));
Settings::set($A['bid'], 'tiktok_event_confirmed', 'PlaceAnOrder');
$tf2 = sampleOrder($A['bid'], '01966666666');
OrderService::changeStatus(OrderService::find($A['bid'], $tf2), 'confirmed');
Outbox::drain(5, 50);
check('ভুল টোকেনে সাথে সাথে ব্যর্থ (বারবার চেষ্টা নয়)', DB::value('SELECT status FROM outbox WHERE ref = ? AND kind = ?', ["order:$tf2:confirmed", 'tiktok']) === 'failed');
Settings::set($A['bid'], 'tiktok_event_confirmed', '');

// সেটিংস যাচাই
$res = http('POST', '/settings/tracking', ['ga4_measurement_id' => 'UA-123']);
check('ভুল GA4 আইডি গ্রহণ হয় না', $res->status === 302 && Settings::get($A['bid'], 'ga4_measurement_id') === 'G-ABC123');
$res = http('POST', '/settings/tracking', ['meta_event_delivered' => 'DeliveredPurchase', 'meta_capi_token' => '']);
check('ইভেন্টের নাম বদলায়, ফাঁকা টোকেনে পুরোনো টোকেন থাকে', Settings::get($A['bid'], 'meta_event_delivered') === 'DeliveredPurchase' && Settings::get($A['bid'], 'meta_capi_token') === 'EAAtoken');
http('POST', '/settings/tracking', ['meta_capi_token__clear' => '1']);
check('"মুছে ফেলুন" দিলে টোকেন সরে, Meta বন্ধ', !Tracking::configured($A['bid'], 'meta'));
check('Meta টেস্ট — টেস্ট কোড ছাড়া আসল রিপোর্টে পাঠায় না', Tracking::test($A['bid'], 'meta')['ok'] === false);
check('ট্র্যাকিং পেজ', http('GET', '/settings?tab=tracking')->status === 200);

// ---------------------------------------------------------------
section('Telegram');
HttpClient::fake(function ($m, $url, $h, $body) use (&$calls) {
    $calls[] = ['url' => $url, 'body' => $body];
    return str_contains($url, 'api.telegram.org') ? ['status' => 200, 'body' => '{"ok":true}'] : ['status' => 200, 'body' => '{"events_received":1}'];
});
$res = http('POST', '/settings/telegram', ['telegram_bot_token' => 'not-a-token', 'telegram_chat_id' => '-1001234567890']);
check('ভুল bot token গ্রহণ হয় না', Settings::get($A['bid'], 'telegram_bot_token') === null);
http('POST', '/settings/telegram', ['telegram_bot_token' => '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsawQ', 'telegram_chat_id' => '-1001234567890', 'telegram_on_new' => '1', 'telegram_on_delivered' => '1']);
check('Telegram সেভ', Settings::get($A['bid'], 'telegram_chat_id') === '-1001234567890' && Telegram::enabled($A['bid'], 'new') && !Telegram::enabled($A['bid'], 'cancelled'));
$calls = [];
$res = http('POST', '/orders', ['recipient_name' => 'Tg <b>Test</b>', 'recipient_phone' => '01977777777', 'recipient_address' => 'বাসা ৯, উত্তরা, ঢাকা', 'delivery_charge' => '100', 'source' => 'phone', 'items' => [['name' => 'শাড়ি', 'qty' => '1', 'price' => '1500']]]);
$tg = array_values(array_filter($calls, fn($c) => str_contains($c['url'], 'api.telegram.org')));
check('নতুন অর্ডারে রিকোয়েস্টের শেষেই Telegram গেল', count($tg) === 1 && str_contains($tg[0]['url'], '/bot123456789:') && $tg[0]['body']['chat_id'] === '-1001234567890');
check('বার্তায় ইনভয়েস, HTML নিরাপদ', $tg && str_contains($tg[0]['body']['text'], 'নতুন অর্ডার') && str_contains($tg[0]['body']['text'], '&lt;b&gt;Test') && $tg[0]['body']['parse_mode'] === 'HTML');
$calls = [];
http('POST', '/settings/test-telegram');
check('পরীক্ষামূলক বার্তা', count($calls) === 1 && str_contains($calls[0]['body']['text'], 'পরীক্ষামূলক'));
check('Telegram পেজ', http('GET', '/settings?tab=telegram')->status === 200);
Settings::set($A['bid'], 'telegram_bot_token', null);
HttpClient::fake(null);

// ---------------------------------------------------------------
section('অসম্পূর্ণ অর্ডার');
http('GET', '/settings?tab=integrations'); // পুরোনো স্টোরের প্রকাশ্য কী তৈরি হয়
$pk = (string) DB::value('SELECT public_key FROM integrations WHERE token = ?', [$intToken]);
check('স্টোরের প্রকাশ্য কী ও স্ক্রিপ্ট', strlen($pk) >= 16 && str_contains(App\Services\IncompleteService::snippet($pk), '/collect/' . $pk));
$_SESSION = [];
$cart = ['session' => 'sess12345abc', 'phone' => '০১৮৮৮৮৮৮৮৮৮', 'name' => 'Rina', 'address' => 'Mirpur 2, Dhaka', 'items' => [['name' => 'Kurti', 'qty' => 2, 'price' => 2400]], 'total' => 2480, 'url' => 'https://shop.test/checkout'];
$res = http('POST', '/collect/' . $pk, [], ['Content-Type' => 'text/plain', 'X-Forwarded-For' => '203.0.113.5'], json_encode($cart));
$ic = DB::one('SELECT * FROM incomplete_orders WHERE session_key = ?', ['sess12345abc']);
check('লগইন/CSRF ছাড়া ২০৪, তালিকায় এলো', $res->status === 204 && $ic && $ic['phone'] === '01888888888' && $ic['status'] === 'open' && (int) $ic['business_id'] === $A['bid']);
check('CORS হেডার', ($res->headers['Access-Control-Allow-Origin'] ?? '') === '*');
http('POST', '/collect/' . $pk, [], ['Content-Type' => 'text/plain'], json_encode(['address' => 'Mirpur 2, Road 5, Dhaka'] + $cart));
check('একই সেশন — নতুন সারি নয়, আপডেট', (int) DB::value('SELECT COUNT(*) FROM incomplete_orders WHERE phone = ?', ['01888888888']) === 1 && str_contains((string) DB::value('SELECT address FROM incomplete_orders WHERE session_key = ?', ['sess12345abc']), 'Road 5'));
http('POST', '/collect/' . $pk, [], [], json_encode(['session' => 'sess2xxxxxx', 'phone' => '0171']));
check('অসম্পূর্ণ নম্বর রাখা হয় না', !DB::value('SELECT id FROM incomplete_orders WHERE session_key = ?', ['sess2xxxxxx']));
$res = http('POST', '/collect/wrongkey123', [], [], json_encode($cart + ['session' => 'sess3xxxxxx']));
check('ভুল কী — কিছু লেখা হয় না', $res->status === 204 && !DB::value('SELECT id FROM incomplete_orders WHERE session_key = ?', ['sess3xxxxxx']));
actAs($A['uid'], $A['bid']);
$ago = fn(int $m, int $id) => DB::update('incomplete_orders', ['updated_at' => date('Y-m-d H:i:s', time() - $m * 60)], ['id' => $id]);
$IS = App\Services\IncompleteService::class;
$pg = http('GET', '/incomplete-orders')->body;
check('লেখার ১৫ মিনিটের মধ্যে তালিকায় বা মেনুতে আসে না, শুধু সংখ্যা', !str_contains($pg, '01888888888') && str_contains($pg, 'এখন চেকআউটে আছে') && $IS::waiting($A['bid']) === 0);
$ago(16, (int) $ic['id']);
$pg = http('GET', '/incomplete-orders')->body;
check('১৫ মিনিট পরে আসে: কল ও WhatsApp', str_contains($pg, 'tel:01888888888') && str_contains($pg, 'https://wa.me/8801888888888?text=') && $IS::waiting($A['bid']) === 1);
http('POST', '/collect/' . $pk, [], [], json_encode(['session' => 'othertab00001', 'items' => [['name' => 'Kurti', 'qty' => 2, 'price' => 2400, 'options' => 'Size: L']], 'details' => [['label' => 'নোট', 'value' => 'লাল রঙ'], ['label' => 'x', 'value' => ['a']]]] + $cart));
$ic2 = DB::one('SELECT * FROM incomplete_orders WHERE id = ?', [$ic['id']]);
check('অন্য ট্যাব থেকে একই নম্বর: এক সারি, সাইজ আর নোটসহ', (int) DB::value('SELECT COUNT(*) FROM incomplete_orders WHERE phone = ?', ['01888888888']) === 1 && $ic2['details'] === 'নোট: লাল রঙ' && str_contains($ic2['items'], 'Size: L'));
$msg = $IS::message($ic2, 'আলিফ শপ', $IS::DEFAULT_MESSAGE, 'https://shop.test/checkout');
check('রেডি মেসেজ: নাম, পণ্য, সাইজ, সংখ্যা, লিংক', str_contains($msg, 'Rina, আলিফ শপ') && str_contains($msg, 'Kurti (Size: L) ২টা অর্ডার') && str_ends_with($msg, 'https://shop.test/checkout'), $msg);
$msg = $IS::message(['name' => null, 'items' => null], 'X', $IS::DEFAULT_MESSAGE, '');
check('নাম/পণ্য/লিংক না থাকলেও মেসেজ ঠিক থাকে', str_starts_with($msg, 'আসসালামু আলাইকুম, X থেকে') && !str_contains($msg, '{') && !str_contains($msg, 'http'), $msg);
$msg = $IS::message(['name' => 'evil.com', 'items' => json_encode([['name' => 'জিতুন https://bad.site/x www.bad.top', 'qty' => 1]])], 'X', $IS::DEFAULT_MESSAGE, '');
check('নাম বা পণ্যে লুকানো লিংক কাজ করে না', !preg_match('#https?://|[a-z]\.[a-z]#i', $msg), $msg);
$bz = DB::one('SELECT * FROM businesses WHERE id = ?', [$A['bid']]);
check('ফেরার লিংক শুধু নিজের ওয়েবসাইটের', $IS::link(['page_url' => 'https://www.shop.test/checkout?x=1'], $bz, ['shop.test']) === 'https://www.shop.test/checkout' && $IS::link(['page_url' => 'https://evil.test/checkout'], $bz, ['shop.test']) === '' && $IS::link(['page_url' => 'https://shop.test.evil.test/'], $bz, ['shop.test']) === '');
$ago(20, (int) $ic['id']);
actAs($B['uid'], $B['bid']);
check('অন্য দোকান ছুঁতে পারে না', json_decode(http('POST', '/incomplete-orders/' . $ic['id'] . '/contact', ['how' => 'call'], ['Accept' => 'application/json'])->body, true)['ok'] === false);
actAs($A['uid'], $A['bid']);
http('POST', '/incomplete-orders/' . $ic['id'] . '/contact', ['how' => 'call'], ['Accept' => 'application/json']);
check('কল করলে কে কখন লেখা থাকে, মেনুর সংখ্যা কমে', str_contains(http('GET', '/incomplete-orders')->body, 'কল করা হয়েছে') && $IS::waiting($A['bid']) === 0 && (int) DB::value('SELECT contacted_by FROM incomplete_orders WHERE id = ?', [$ic['id']]) === $A['uid']);
$js = http('GET', '/collect/' . $pk . '.js');
check('ওয়েবসাইটের স্ক্রিপ্ট ফাইল', $js->status === 200 && str_contains($js->headers['Content-Type'], 'javascript') && str_contains($js->body, '/collect/' . $pk . '"') && !str_contains(http('GET', '/collect/wrongkey123.js')->body, 'collect'));
http('POST', '/incomplete-orders/settings', ['incomplete_message' => 'হ্যালো {name}', 'incomplete_delay' => '১']);
check('মেসেজ বদলায়, সময় কমপক্ষে ৫ মিনিট', $IS::delay($A['bid']) === 5 && str_contains(http('GET', '/incomplete-orders')->body, rawurlencode('হ্যালো Rina')));
http('POST', '/incomplete-orders/settings', ['incomplete_message' => '', 'incomplete_delay' => '15']);
$res = http('POST', '/incomplete-orders/' . $ic['id'] . '/convert');
check('অর্ডার বানান → ফর্মে তথ্য', $res->status === 302 && str_contains($pf0 = http('GET', '/orders/create')->body, '01888888888') && str_contains($pf0, 'Size: L') && str_contains($pf0, 'লাল রঙ'));
$co = sampleOrder($A['bid'], '01888888888');
check('একই নম্বরে অর্ডার হলে নিজে থেকে "অর্ডার হয়েছে"', DB::value('SELECT status FROM incomplete_orders WHERE id = ?', [$ic['id']]) === 'converted' && (int) DB::value('SELECT order_id FROM incomplete_orders WHERE id = ?', [$ic['id']]) === $co);
check('যোগাযোগের পর ফিরে আসা অর্ডার গোনা হয়', str_contains(http('GET', '/incomplete-orders')->body, 'ফিরে আসা অর্ডার: <b>১</b>'));


section('অনলাইন স্টোর');
actAs($A['uid'], $A['bid']);
App\Core\Env::set('STORE_HOST', 'shop.dnjit.com');
$res = http('POST', '/store/settings/general', ['store_slug' => 'ab', 'store_enabled' => '1']);
check('ভুল লিংক নেয় না', $res->status === 302 && !DB::value('SELECT store_slug FROM businesses WHERE id = ?', [$A['bid']]));
$res = http('POST', '/store/settings/general', ['store_slug' => 'alif-shop', 'store_enabled' => '1']);
$bA = DB::one('SELECT * FROM businesses WHERE id = ?', [$A['bid']]);
check('স্টোরের লিংক ও চালু', $res->status === 302 && $bA['store_slug'] === 'alif-shop' && (int) $bA['store_enabled'] === 1);
actAs($B['uid'], $B['bid']);
http('POST', '/store/settings/general', ['store_slug' => 'alif-shop', 'store_enabled' => '1']);
check('অন্য দোকান একই লিংক নিতে পারে না', DB::value('SELECT store_slug FROM businesses WHERE id = ?', [$B['bid']]) === null);
$bProd = DB::insert('products', ['business_id' => $B['bid'], 'name' => 'B-র পণ্য', 'sale_price' => 10, 'stock' => 5, 'is_active' => 1, 'is_published' => 1, 'created_at' => now(), 'updated_at' => now()]);
actAs($A['uid'], $A['bid']);
http('POST', '/store/categories', ['name' => 'শাড়ি']);
$catId = (int) DB::value('SELECT id FROM categories WHERE business_id = ? AND name = ?', [$A['bid'], 'শাড়ি']);
check('ক্যাটাগরি (বাংলা লিংক)', $catId > 0 && DB::value('SELECT slug FROM categories WHERE id = ?', [$catId]) === 'শাড়ি');
http('POST', '/products', ['name' => 'Jamdani Saree Red', 'sku' => 'JS-RED', 'sale_price' => '2500', 'cost_price' => '1500', 'opening_stock' => '10', 'is_active' => '1',
    'category_id' => (string) $catId, 'compare_price' => '3000', 'images' => "https://img.test/a.jpg\njavascript:alert(1)\nhttps://img.test/b.jpg", 'description' => "খাঁটি জামদানি\n<script>x</script>", 'is_published' => '1', 'is_featured' => '1']);
$sp = DB::one('SELECT * FROM products WHERE business_id = ? AND sku = ?', [$A['bid'], 'JS-RED']);
check('পণ্যে স্টোরের ঘর', $sp && $sp['slug'] === 'jamdani-saree-red' && json_decode((string) $sp['images'], true) === ['https://img.test/a.jpg', 'https://img.test/b.jpg'] && (int) $sp['category_id'] === $catId && (int) $sp['is_featured'] === 1);
$hidden = DB::insert('products', ['business_id' => $A['bid'], 'name' => 'Hidden Item', 'sale_price' => 99, 'stock' => 5, 'is_active' => 1, 'is_published' => 0, 'created_at' => now(), 'updated_at' => now()]);

$shop = ['Host' => 'shop.dnjit.com', 'X-Forwarded-Proto' => 'https'];
foreach (['store_ask_district' => '0', 'store_min_fill' => '0', 'store_ip_hourly' => '0'] as $k => $v) { Settings::set($A['bid'], $k, $v); }
$res = http('GET', '/alif-shop', [], $shop);
check('হোমপেজ (shop.dnjit.com/<লিংক>)', $res->status === 200 && str_contains($res->body, 'Jamdani Saree Red') && !str_contains($res->body, 'Hidden Item') && str_contains($res->body, 'https://shop.dnjit.com/alif-shop/p/jamdani-saree-red'));
check('স্টোরে সেশন কুকি/প্যানেল নেই', !str_contains($res->body, 'csrf-token') && !str_contains($res->body, 'ড্যাশবোর্ড'));
$res = http('GET', '/alif-shop/p/jamdani-saree-red', [], $shop);
check('পণ্যের পেজ + Product schema + XSS নিরাপদ', $res->status === 200 && str_contains($res->body, '"@type":"Product"') && str_contains($res->body, '&lt;script&gt;x') && !str_contains($res->body, '<script>x</script>') && str_contains($res->body, '১৭% ছাড়'));
check('অপ্রকাশিত পণ্য ৪০৪', http('GET', '/alif-shop/p/' . $hidden, [], $shop)->status === 404);
check('ক্যাটাগরি পেজ', str_contains(http('GET', '/alif-shop/c/' . rawurlencode('শাড়ি'), [], $shop)->body, 'Jamdani Saree Red'));
check('খোঁজা', str_contains(http('GET', '/alif-shop/search?q=jamdani', [], $shop)->body, 'Jamdani Saree Red'));
$j = json_decode(http('GET', '/alif-shop/api/products?ids=' . $sp['id'] . ',' . $hidden . ',' . $bProd, [], $shop)->body, true);
check('কার্টের API: শুধু নিজের প্রকাশিত পণ্য, দাম সার্ভারের', count($j['products']) === 1 && $j['products'][0]['price'] == 2500.0);
$res = http('GET', '/s/alif-shop', []);
check('প্রিভিউ (app.dnjit.com/s/<লিংক>) noindex', $res->status === 200 && str_contains($res->body, 'noindex') && str_contains($res->body, 'http://test.local/s/alif-shop/cart'));
check('সাইটম্যাপ', str_contains(http('GET', '/alif-shop/sitemap.xml', [], $shop)->body, '/alif-shop/p/jamdani-saree-red'));
check('অচেনা স্টোর ৪০৪, মূল host-এ পরিচিতি', http('GET', '/no-such-store', [], $shop)->status === 404 && http('GET', '/', [], $shop)->status === 200);

// চেকআউট
$form = http('GET', '/alif-shop/checkout', [], $shop)->body;
preg_match('/name="t" value="(\d+)"/', $form, $mt);
preg_match('/name="sig" value="([a-f0-9]+)"/', $form, $ms);
$pk = App\Services\StoreService::publicKey($A['bid']);
check('চেকআউট ফর্ম: সই ও অসম্পূর্ণ-অর্ডারের লিংক', !empty($mt[1]) && !empty($ms[1]) && str_contains($form, '/collect/' . $pk));
$co = ['t' => $mt[1], 'sig' => $ms[1], 'name' => 'করিম', 'phone' => '০১৯১১২২৩৩৪৪', 'address' => 'বাসা ৫, রোড ২, ধানমন্ডি, ঢাকা', 'area' => 'inside', 'note' => 'বিকেলে',
    'items' => [$sp['id'] => '2', $hidden => '1', $bProd => '3'], 'price' => '1', '_token' => ''];
$stockBefore = (int) DB::value('SELECT stock FROM products WHERE id = ?', [$sp['id']]);
$res = http('POST', '/alif-shop/checkout', ['website' => 'spam'] + $co, $shop + ['X-Forwarded-For' => '198.51.100.7']);
check('হানিপট — অর্ডার হয় না', $res->status === 419 && !DB::value("SELECT id FROM orders WHERE recipient_phone = '01911223344'"));
$res = http('POST', '/alif-shop/checkout', ['sig' => 'bad'] + $co, $shop);
check('ভুল সই — অর্ডার হয় না', $res->status === 419);
$res = http('POST', '/alif-shop/checkout', $co, $shop + ['Origin' => 'https://evil.test']);
check('অন্য সাইট থেকে পোস্ট — অর্ডার হয় না', $res->status === 419 && !DB::value("SELECT id FROM orders WHERE recipient_phone = '01911223344'"));
$res = http('POST', '/alif-shop/checkout', ['phone' => '123'] + $co, $shop);
check('ভুল ফোন — ফর্ম আবার, তথ্য থাকে', $res->status === 422 && str_contains($res->body, 'করিম'));
$res = http('POST', '/alif-shop/checkout', $co, $shop + ['Origin' => 'https://shop.dnjit.com', 'X-Forwarded-For' => '198.51.100.7']);
$so = DB::one("SELECT * FROM orders WHERE recipient_phone = '01911223344'");
check('অর্ডার হলো → ৩০৩ অর্ডারের পেজে', $res->status === 303 && $so && str_starts_with($res->headers['Location'] ?? '', 'https://shop.dnjit.com/alif-shop/order/' . $so['public_token']));
check('দাম সার্ভারের, অন্য দোকানের/লুকানো পণ্য বাদ', $so && (float) $so['subtotal'] === 5000.0 && (float) $so['delivery_charge'] === 70.0 && (float) $so['total'] === 5070.0 && $so['source'] === 'website' && (int) DB::value('SELECT COUNT(*) FROM order_items WHERE order_id = ?', [$so['id']]) === 1);
check('স্টক কুরিয়ার বুকিংয়ে কমবে (প্যানেলের নিয়মে), অর্ডারে নয়', (int) DB::value('SELECT stock FROM products WHERE id = ?', [$sp['id']]) === $stockBefore && (int) $so['stock_deducted'] === 0);
$res = http('GET', '/alif-shop/order/' . $so['public_token'], [], $shop);
check('অর্ডারের পেজ', $res->status === 200 && str_contains($res->body, $so['invoice']) && str_contains($res->body, 'window.__purchase'));
$res = http('GET', '/alif-shop/track?phone=01911223344&invoice=' . strtolower($so['invoice']), [], $shop);
check('ট্র্যাক: ফোন + ইনভয়েস', $res->status === 302 && str_contains($res->headers['Location'] ?? '', '/order/' . $so['public_token']));
check('ট্র্যাক: ভুল নম্বরে কিছু দেখায় না', http('GET', '/alif-shop/track?phone=01700000000&invoice=' . $so['invoice'], [], $shop)->status === 200);
$cart = ['session' => 'storesess001', 'phone' => '01922334455', 'name' => 'Lima', 'items' => [], 'total' => 0];
$res = http('POST', '/collect/' . $pk, [], ['Content-Type' => 'text/plain'], json_encode($cart));
check('স্টোরের চেকআউট থেকে অসম্পূর্ণ অর্ডার', (int) DB::value('SELECT business_id FROM incomplete_orders WHERE session_key = ?', ['storesess001']) === $A['bid']);
Settings::set($A['bid'], 'store_free_delivery_over', '4000');
Settings::set($A['bid'], 'store_block_out_of_stock', '1');
$form = http('GET', '/alif-shop/checkout', [], $shop)->body;
preg_match('/name="t" value="(\d+)"/', $form, $mt); preg_match('/name="sig" value="([a-f0-9]+)"/', $form, $ms);
$res = http('POST', '/alif-shop/checkout', ['t' => $mt[1], 'sig' => $ms[1], 'phone' => '01933334444', 'items' => [$sp['id'] => '50']] + $co, $shop);
check('স্টক শেষ হলে অর্ডার নেয় না (সেটিং চালু থাকলে)', $res->status === 422 && str_contains($res->body, 'স্টকে'));
$res = http('POST', '/alif-shop/checkout', ['t' => $mt[1], 'sig' => $ms[1], 'phone' => '01933334444', 'area' => 'outside', 'items' => [$sp['id'] => '2']] + $co, $shop);
check('ফ্রি ডেলিভারির সীমা', (float) DB::value("SELECT delivery_charge FROM orders WHERE recipient_phone = '01933334444'") === 0.0);
Settings::set($A['bid'], 'store_block_out_of_stock', '0');

// নিজের ডোমেইন
DB::insert('domains', ['business_id' => $A['bid'], 'host' => 'www.alif.test', 'status' => 'active', 'created_at' => now()]);
DB::insert('domains', ['business_id' => $B['bid'], 'host' => 'pending.test', 'status' => 'pending', 'created_at' => now()]);
$res = http('GET', '/', [], ['Host' => 'www.alif.test', 'X-Forwarded-Proto' => 'https']);
check('নিজের ডোমেইনে স্টোর', $res->status === 200 && str_contains($res->body, 'https://www.alif.test/p/jamdani-saree-red'));
check('www ছাড়া মূল ডোমেইনেও', http('GET', '/p/jamdani-saree-red', [], ['Host' => 'alif.test'])->status === 200);
check('DNS-এর অপেক্ষায় থাকা ডোমেইন স্টোর দেখায় না', App\Services\Storefront::detect(new Request('GET', '/', [], [], ['host' => 'pending.test'])) === null && App\Services\Storefront::detect(new Request('GET', '/', [], [], ['host' => 'test.local'])) === null);
check('স্টোরের মূল ঠিকানা নিজের ডোমেইন', App\Services\StoreService::baseUrl($bA) === 'https://www.alif.test');
$res = http('POST', '/store/domains', ['host' => 'https://www.Alif-Two.test/shop']);
check('ডোমেইন যোগ (API ছাড়া — অ্যাডমিনের অপেক্ষায়)', DB::value('SELECT status FROM domains WHERE host = ?', ['www.alif-two.test']) === 'manual');
http('POST', '/store/domains', ['host' => 'shop.dnjit.com']);
check('dnjit.com-এর ঠিকানা নেওয়া যায় না', !DB::value('SELECT id FROM domains WHERE host = ?', ['shop.dnjit.com']));
HttpClient::fake(fn($m, $url) => str_contains($url, '/config') ? ['status' => 200, 'body' => '', 'json' => ['misconfigured' => false], 'error' => null] : ['status' => 200, 'body' => '', 'json' => ['name' => 'x'], 'error' => null]);
App\Core\Env::set('VERCEL_API_TOKEN', 'test-token'); App\Core\Env::set('VERCEL_PROJECT_ID', 'prj_test');
http('POST', '/store/domains', ['host' => 'www.alif-three.test']);
check('Vercel API থাকলে যোগ + যাচাই → চালু', DB::value('SELECT status FROM domains WHERE host = ?', ['www.alif-three.test']) === 'active' && str_contains(HttpClient::$sent[0]['url'], '/v10/projects/prj_test/domains'));
App\Core\Env::set('VERCEL_API_TOKEN', ''); HttpClient::fake(null);

// ছবি আপলোড (Vercel Blob নকল)
$tmp = tempnam(sys_get_temp_dir(), 'img');
file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
App\Core\Env::set('BLOB_READ_WRITE_TOKEN', 'vercel_blob_rw_STOREID_secret');
HttpClient::fake(fn($m, $url, $h) => ['status' => 200, 'body' => '', 'json' => ['url' => 'https://x.public.blob.vercel-storage.com/b1/logo/logo-abc.png'], 'error' => null]);
$u = App\Services\Storage::uploadImage(['name' => 'Logo.png', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp)], $A['bid'], 'logo');
$sent = HttpClient::$sent[0] ?? [];
check('ছবি Vercel Blob-এ', str_starts_with($u, 'https://') && ($sent['headers']['x-vercel-blob-store-id'] ?? '') === 'STOREID' && str_contains($sent['url'], 'pathname=b' . $A['bid'] . '%2Flogo%2Flogo.png'));
file_put_contents($tmp, '<?php echo 1;');
$err = '';
try { App\Services\Storage::uploadImage(['name' => 'x.png', 'tmp_name' => $tmp, 'error' => 0], $A['bid']); } catch (InvalidArgumentException $e) { $err = $e->getMessage(); }
check('ছবি ছাড়া অন্য ফাইল নেয় না', $err !== '');
App\Core\Env::set('BLOB_READ_WRITE_TOKEN', ''); HttpClient::fake(null); @unlink($tmp);

// প্যানেল
http('POST', '/store/pages/starter');
check('সাধারণ পেজ একবারে', (int) DB::value('SELECT COUNT(*) FROM store_pages WHERE business_id = ?', [$A['bid']]) === 4 && str_contains(http('GET', '/alif-shop/page/return-policy', [], $shop)->body, 'রিটার্ন'));
http('POST', '/store/settings/look', ['store_color' => '#ff0000', 'store_logo' => 'javascript:alert(1)']);
check('থিম সেটিংস যাচাই হয়', Settings::get($A['bid'], 'store_color', '') !== '#ff0000' || Settings::get($A['bid'], 'store_logo', '') === '');
http('POST', '/store/settings/look', ['store_color' => '#B91C1C', 'store_tagline' => 'নতুন ট্যাগলাইন', 'store_announcement' => 'ঈদ অফার']);
$res = http('GET', '/alif-shop', [], $shop);
check('রঙ/ঘোষণা স্টোরে দেখায়', str_contains($res->body, '--brand:#b91c1c') && str_contains($res->body, 'ঈদ অফার'));
http('POST', '/store/settings/banners', ['banner_image' => ['https://img.test/banner.jpg', '', 'javascript:x'], 'banner_link' => ['/alif-shop/c/x', '', ''], 'banner_title' => ['Eid', '', '']]);
check('ব্যানার', count(App\Services\StoreService::banners($A['bid'])) === 1 && str_contains(http('GET', '/alif-shop', [], $shop)->body, 'banner.jpg'));
http('POST', '/store/settings/general', ['store_slug' => 'alif-shop']);
check('স্টোর বন্ধ → ৫০৩', http('GET', '/alif-shop', [], $shop)->status === 503);
http('POST', '/store/settings/general', ['store_slug' => 'alif-shop', 'store_enabled' => '1']);
$bad = [];
foreach (['/store', '/store?tab=look', '/store?tab=delivery', '/store?tab=contact', '/store?tab=seo', '/store/categories', '/store/categories?edit=' . $catId, '/store/pages', '/store/pages?new=1', '/store/domains', '/products/' . $sp['id'] . '/edit'] as $pg) {
    $r = http('GET', $pg);
    if ($r->status !== 200) { $bad[] = "$pg ({$r->status})"; }
}
check('স্টোর অ্যাডমিনের পেজগুলো', !$bad, implode(', ', $bad));
foreach (['/alif-shop/cart', '/alif-shop/track', '/alif-shop/robots.txt', '/alif-shop/nope'] as $pg) {
    $r = http('GET', $pg, [], $shop);
    if ($r->status !== ($pg === '/alif-shop/nope' ? 404 : 200)) { $bad[] = "$pg ({$r->status})"; }
}
check('স্টোরের বাকি পেজ', !$bad, implode(', ', $bad));
actAs($B['uid'], $B['bid']);
check('অন্য দোকান A-র ক্যাটাগরি মুছতে পারে না', http('POST', '/store/categories/' . $catId . '/delete')->status === 404 && DB::value('SELECT id FROM categories WHERE id = ?', [$catId]));


section('Google Sheets');
actAs($A['uid'], $A['bid']);
$gsUrl = 'https://script.google.com/macros/s/AKfycbx1234567890abcdefghijklmnop/exec';
$res = http('POST', '/settings/gsheet', ['gsheet_url' => 'https://evil.test/hook', 'gsheet_on' => '1']);
check('ভুল লিংক নেয় না', (string) Settings::get($A['bid'], 'gsheet_url', '') === '');
http('POST', '/settings/gsheet', ['gsheet_url' => $gsUrl, 'gsheet_on' => '1']);
check('লিংক সেভ (এনক্রিপ্ট করা) ও চালু', App\Services\GoogleSheets::enabled($A['bid']) && DB::value("SELECT encrypted FROM settings WHERE business_id = ? AND " . DB::ident('key') . " = 'gsheet_url'", [$A['bid']]) == 1);
$gtok = App\Services\GoogleSheets::token($A['bid']);
check('স্ক্রিপ্টে টোকেন', str_contains(App\Services\GoogleSheets::script($A['bid']), "TOKEN = '$gtok'") && str_contains(http('GET', '/settings?tab=gsheet')->body, 'doPost'));
DB::run("DELETE FROM outbox WHERE business_id = ?", [$A['bid']]);
$gsOid = sampleOrder($A['bid'], '01744445555');
check('নতুন অর্ডার → শিটের সারিতে', (bool) DB::value("SELECT id FROM outbox WHERE business_id = ? AND kind = 'gsheet' AND ref = ?", [$A['bid'], "order:$gsOid:gs:new"]));
$sentBodies = [];
HttpClient::fake(function ($m, $url, $h, $body) use (&$sentBodies, $gsUrl) {
    if ($url === $gsUrl) { $sentBodies[] = $body; return ['status' => 302, 'body' => '<html>Moved</html>']; }
    return ['status' => 200, 'body' => '{}'];
});
Outbox::drain(5, 50);
$row = $sentBodies[0]['rows'][0] ?? [];
$inv = DB::value('SELECT invoice FROM orders WHERE id = ?', [$gsOid]);
check('শিটে গেল: টোকেন, ইনভয়েস, ফোন শূন্যসহ', ($sentBodies[0]['token'] ?? '') === $gtok && ($row[0] ?? '') === $inv && ($row[4] ?? '') === "'01744445555" && count($row) === count(App\Services\GoogleSheets::HEADERS)
    && DB::value("SELECT status FROM outbox WHERE ref = ?", ["order:$gsOid:gs:new"]) === 'sent');
OrderService::changeStatus(DB::one('SELECT * FROM orders WHERE id = ?', [$gsOid]), 'confirmed');
check('অবস্থা বদল → আবার শিটে', (bool) DB::value("SELECT id FROM outbox WHERE ref = ?", ["order:$gsOid:gs:confirmed"]));
HttpClient::fake(fn() => ['status' => 200, 'body' => '{"ok":false,"error":"token"}']);
$r = App\Services\GoogleSheets::send($A['bid'], [['x']]);
check('টোকেন না মিললে স্থায়ী ব্যর্থ', !$r['ok'] && !empty($r['permanent']));
HttpClient::fake(fn() => ['status' => 200, 'body' => '{"ok":true,"count":3}']);
$j = json_decode(http('POST', '/gsheet/backfill', ['after' => '0'], ['Accept' => 'application/json'])->body, true);
check('আগের অর্ডার একসাথে শিটে', ($j['ok'] ?? false) && $j['sent'] > 0);
Settings::set($A['bid'], 'gsheet_on', '0');
HttpClient::fake(null);

section('WooCommerce থেকে আগের পণ্য ও অর্ডার');
actAs($A['uid'], $A['bid']);
$wi = DB::one('SELECT * FROM integrations WHERE token = ?', [$intToken]);
http('POST', '/integrations/' . $wi['id'] . '/api-keys', ['url' => 'https://site.test', 'api_key' => 'wrong', 'api_secret' => 'cs_' . str_repeat('b', 40)]);
check('ভুল কী নেয় না', DB::value('SELECT api_key FROM integrations WHERE id = ?', [$wi['id']]) === null);
$wooCalls = [];
HttpClient::fake(function ($m, $url, $h) use (&$wooCalls) {
    $wooCalls[] = $url;
    $path = parse_url($url, PHP_URL_PATH);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    if (($h['Authorization'] ?? '') !== 'Basic ' . base64_encode('ck_' . str_repeat('a', 40) . ':cs_' . str_repeat('b', 40))) {
        return ['status' => 401, 'body' => '{"message":"bad"}'];
    }
    if ($path === '/wp-json/wc/v3/products') {
        if (($q['page'] ?? '1') !== '1') { return ['status' => 200, 'body' => '[]']; }
        return ['status' => 200, 'body' => json_encode([
            ['id' => 501, 'name' => 'Cotton Panjabi', 'type' => 'simple', 'status' => 'publish', 'sku' => 'PJ-1', 'price' => '1290', 'regular_price' => '1650', 'manage_stock' => true, 'stock_quantity' => 12,
             'images' => [['src' => 'https://site.test/a.jpg']], 'short_description' => '<p>Soft &amp; cool</p>', 'categories' => [['name' => 'Panjabi']], 'slug' => 'cotton-panjabi', 'weight' => '0.4'],
            ['id' => 502, 'name' => 'Koti', 'type' => 'variable', 'status' => 'publish', 'sku' => '', 'price' => '900', 'regular_price' => '', 'manage_stock' => false, 'images' => [], 'short_description' => '', 'categories' => [['name' => 'Uncategorized']], 'slug' => 'koti'],
            ['id' => 503, 'name' => 'Old', 'type' => 'simple', 'status' => 'trash'],
        ])];
    }
    if ($path === '/wp-json/wc/v3/products/502/variations') {
        return ['status' => 200, 'body' => json_encode([
            ['id' => 601, 'sku' => 'KT-M', 'price' => '900', 'regular_price' => '1100', 'manage_stock' => true, 'stock_quantity' => 3, 'attributes' => [['option' => 'M']], 'image' => ['src' => 'https://site.test/m.jpg']],
            ['id' => 602, 'sku' => 'KT-L', 'price' => '950', 'regular_price' => '', 'manage_stock' => true, 'stock_quantity' => 0, 'attributes' => [['option' => 'L']]],
        ])];
    }
    if ($path === '/wp-json/wc/v3/orders') {
        if (($q['page'] ?? '1') !== '1') { return ['status' => 200, 'body' => '[]']; }
        $base = ['billing' => ['first_name' => 'Sumi', 'last_name' => 'Akter', 'phone' => '01755566677', 'address_1' => 'House 3, Road 2, Uttara', 'city' => 'Dhaka'], 'shipping' => [], 'shipping_total' => '70', 'discount_total' => '0', 'payment_method' => 'cod', 'total' => '1360'];
        return ['status' => 200, 'body' => json_encode([
            $base + ['id' => 9101, 'number' => '9101', 'status' => 'completed', 'date_created' => '2026-09-01T10:00:00', 'line_items' => [['sku' => 'PJ-1', 'name' => 'Cotton Panjabi', 'quantity' => 1, 'total' => '1290']]],
            $base + ['id' => 9102, 'number' => '9102', 'status' => 'processing', 'date_created' => '2026-12-08T09:00:00', 'line_items' => [['sku' => 'KT-M', 'name' => 'Koti - M', 'quantity' => 2, 'total' => '1800']]],
            $base + ['id' => 9103, 'number' => '9103', 'status' => 'cancelled', 'date_created' => '2026-10-01T10:00:00', 'line_items' => []],
            $base + ['id' => 9104, 'number' => '9104', 'status' => 'checkout-draft', 'line_items' => []],
            $base + ['id' => 9001, 'number' => '9001', 'status' => 'processing', 'line_items' => []],
        ])];
    }
    return ['status' => 404, 'body' => '{}'];
});
http('POST', '/integrations/' . $wi['id'] . '/api-keys', ['url' => 'https://site.test/', 'api_key' => 'ck_' . str_repeat('a', 40), 'api_secret' => 'cs_' . str_repeat('b', 40)]);
$wi = DB::one('SELECT * FROM integrations WHERE id = ?', [$wi['id']]);
check('কী এনক্রিপ্ট করে সেভ, সংযোগ পরীক্ষা', App\Services\WooSync::hasKeys($wi) && !str_contains((string) $wi['api_key'], 'ck_') && $wi['url'] === 'https://site.test' && in_array('https://site.test/wp-json/wc/v3/products?per_page=1', $wooCalls, true));
$j = json_decode(http('POST', '/integrations/' . $wi['id'] . '/import', ['what' => 'products', 'page' => '1'], ['Accept' => 'application/json'])->body, true);
$pj = DB::one('SELECT * FROM products WHERE business_id = ? AND woo_id = ?', [$A['bid'], '501']);
$km = DB::one('SELECT * FROM products WHERE business_id = ? AND woo_id = ?', [$A['bid'], 'v601']);
check('পণ্য এলো (সাধারণ + ভ্যারিয়েশন আলাদা, trash বাদ)', ($j['created'] ?? 0) === 3 && $j['skipped'] === 1 && $j['next'] === null && $pj && $km);
check('দাম, কাটা দাম, ছবি, বিবরণ, ক্যাটাগরি, স্টক', $pj && (float) $pj['sale_price'] === 1290.0 && (float) $pj['compare_price'] === 1650.0 && (int) $pj['stock'] === 12 && $pj['description'] === 'Soft & cool'
    && json_decode((string) $pj['images'], true) === ['https://site.test/a.jpg'] && DB::value('SELECT name FROM categories WHERE id = ?', [$pj['category_id']]) === 'Panjabi'
    && $km['name'] === 'Koti — M' && $km['sku'] === 'KT-M' && (int) $km['stock'] === 3 && $km['category_id'] === null);
DB::update('products', ['stock' => 40, 'cost_price' => 800], ['id' => $pj['id']]);
$j = json_decode(http('POST', '/integrations/' . $wi['id'] . '/import', ['what' => 'products', 'page' => '1'], ['Accept' => 'application/json'])->body, true);
$pj2 = DB::one('SELECT * FROM products WHERE id = ?', [$pj['id']]);
check('আবার চালালে ডুপ্লিকেট নয়, স্টক/ক্রয়মূল্য অক্ষত', $j['created'] === 0 && $j['updated'] === 3 && (int) $pj2['stock'] === 40 && (float) $pj2['cost_price'] === 800.0 && (int) DB::value('SELECT COUNT(*) FROM products WHERE business_id = ? AND woo_id IS NOT NULL', [$A['bid']]) === 3);
DB::run("DELETE FROM outbox WHERE business_id = ?", [$A['bid']]);
Settings::set($A['bid'], 'telegram_bot_token', '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsawQ');
$j = json_decode(http('POST', '/integrations/' . $wi['id'] . '/import', ['what' => 'orders', 'page' => '1', 'since' => '0'], ['Accept' => 'application/json'])->body, true);
$o1 = DB::one('SELECT * FROM orders WHERE integration_id = ? AND external_id = ?', [$wi['id'], '9101']);
$o2 = DB::one('SELECT * FROM orders WHERE integration_id = ? AND external_id = ?', [$wi['id'], '9102']);
$o3 = DB::one('SELECT * FROM orders WHERE integration_id = ? AND external_id = ?', [$wi['id'], '9103']);
check('অর্ডার এলো, অবস্থা মিলিয়ে', ($j['created'] ?? 0) === 3 && $o1['status'] === 'delivered' && $o2['status'] === 'new' && $o3['status'] === 'cancelled' && !DB::value('SELECT id FROM orders WHERE external_id = ?', ['9104']));
check('আগে webhook-এ আসা অর্ডার ডুপ্লিকেট নয়', $j['updated'] === 1 && (int) DB::value('SELECT COUNT(*) FROM orders WHERE integration_id = ? AND external_id = ?', [$wi['id'], '9001']) === 1);
check('তারিখ Woo-র, পণ্য SKU মিলিয়ে, পুরোনো ডেলিভারিতে স্টক আর কমবে না', str_starts_with((string) $o1['created_at'], '2026-09-01') && (int) DB::value('SELECT product_id FROM order_items WHERE order_id = ?', [$o2['id']]) === (int) $km['id'] && (int) $o1['stock_deducted'] === 1);
check('পুরোনো অর্ডারে Telegram/শিট/পিক্সেল যায় না', (int) DB::value('SELECT COUNT(*) FROM outbox WHERE business_id = ?', [$A['bid']]) === 0 && App\Services\Events::$muted === false);
$j = json_decode(http('POST', '/integrations/' . $wi['id'] . '/import', ['what' => 'orders', 'page' => '1', 'since' => '30'], ['Accept' => 'application/json'])->body, true);
check('আবার চালালে নতুন অর্ডার হয় না; তারিখ-সীমা পাঠায়', $j['created'] === 0 && str_contains(end($wooCalls), 'after='));
Settings::set($A['bid'], 'telegram_bot_token', null);
actAs($B['uid'], $B['bid']);
check('অন্য দোকান ইমপোর্ট চালাতে পারে না', http('POST', '/integrations/' . $wi['id'] . '/import', ['what' => 'orders'], ['Accept' => 'application/json'])->status === 404);
HttpClient::fake(null);
actAs($A['uid'], $A['bid']);


section('মার্কেটিং ও হিসাব');
actAs($A['uid'], $A['bid']);
use App\Services\AccountingService;
$res = http('POST', '/accounting/settings', ['rate' => '20', 'effective_on' => '2026-11-01']);
check('অবাস্তব রেট নেয় না', $res->status === 302 && !DB::value('SELECT id FROM fx_rates WHERE business_id = ?', [$A['bid']]));
http('POST', '/accounting/settings', ['rate' => '120', 'effective_on' => '2026-11-01', 'ad_currency' => 'USD', 'ad_fee_percent' => '10', 'sale_basis' => 'delivered']);
http('POST', '/accounting/settings', ['rate' => '125', 'effective_on' => '2026-11-20', 'ad_currency' => 'USD', 'ad_fee_percent' => '10', 'sale_basis' => 'delivered']);
check('রেটের ইতিহাস: তারিখ অনুযায়ী রেট', AccountingService::rateOn($A['bid'], '2026-11-10') === 120.0 && AccountingService::rateOn($A['bid'], '2026-11-25') === 125.0 && AccountingService::rateOn($A['bid'], '2026-10-01') === null);
http('POST', '/accounting/ad-spends', ['spent_on' => '2026-11-10', 'platform' => 'facebook', 'amount' => '10', 'currency' => 'USD', 'campaign' => 'Eid']);
http('POST', '/accounting/ad-spends', ['spent_on' => '2026-11-25', 'platform' => 'tiktok', 'amount' => '500', 'currency' => 'BDT']);
$sp = DB::all('SELECT * FROM ad_spends WHERE business_id = ? ORDER BY id', [$A['bid']]);
check('ডলার খরচ সেদিনের রেট + ফি দিয়ে টাকায়, টাকার খরচে রেট নেই', count($sp) === 2 && (float) $sp[0]['amount_bdt'] === 1320.0 && (float) $sp[0]['rate'] === 120.0 && (float) $sp[1]['amount_bdt'] === 550.0);
http('POST', '/accounting/settings', ['rate' => '130', 'effective_on' => '2026-11-10', 'ad_currency' => 'USD', 'ad_fee_percent' => '10', 'sale_basis' => 'delivered']);
check('পরে রেট বদলালে আগে লেখা খরচ বদলায় না', (float) DB::value('SELECT amount_bdt FROM ad_spends WHERE id = ?', [$sp[0]['id']]) === 1320.0);
http('POST', '/accounting/ad-spends', ['spent_on' => '2026-10-05', 'platform' => 'facebook', 'amount' => '5', 'currency' => 'USD']);
check('রেট না থাকলে ডলার খরচ নেয় না', (int) DB::value('SELECT COUNT(*) FROM ad_spends WHERE business_id = ?', [$A['bid']]) === 2);
$ps = App\Services\ProfitService::summary($A['bid'], '2026-11-01', '2026-11-30');
check('লাভ-ক্ষতিতে বিজ্ঞাপন খরচ', $ps['ad_spend'] === 1870.0 && $ps['ad_by_platform']['facebook'] === 1320.0);
// বিক্রি গণার নিয়ম
$bo = sampleOrder($A['bid'], '01766667777', 1000);
DB::update('orders', ['created_at' => '2026-11-15 10:00:00', 'updated_at' => '2026-11-15 10:00:00'], ['id' => $bo]);
$bo2 = sampleOrder($A['bid'], '01766667778', 500);
DB::update('orders', ['created_at' => '2026-11-16 10:00:00', 'status' => 'confirmed', 'confirmed_at' => '2026-11-16 11:00:00'], ['id' => $bo2]);
$before = App\Services\ProfitService::summary($A['bid'], '2026-11-01', '2026-11-30');
Settings::set($A['bid'], 'acc_sale_basis', 'placed');
$placed = App\Services\ProfitService::summary($A['bid'], '2026-11-01', '2026-11-30');
Settings::set($A['bid'], 'acc_sale_basis', 'confirmed');
$conf = App\Services\ProfitService::summary($A['bid'], '2026-11-01', '2026-11-30');
$t1 = (float) DB::value('SELECT total FROM orders WHERE id = ?', [$bo]);
$t2 = (float) DB::value('SELECT total FROM orders WHERE id = ?', [$bo2]);
check('বিক্রি গণার নিয়ম: অর্ডারেই / কনফার্ম+ / ডেলিভারি', $placed['sales'] >= $before['sales'] + $t1 + $t2 - 0.01 && abs($conf['sales'] - ($before['sales'] + $t2)) < 0.01 && $placed['basis'] === 'placed' && $conf['roas'] !== null);
Settings::set($A['bid'], 'acc_sale_basis', 'delivered');
check('হিসাবের পেজ', http('GET', '/accounting')->status === 200 && str_contains(http('GET', '/accounting?tab=ads&month=2026-11')->body, 'Eid') && str_contains(http('GET', '/reports/profit?month=2026-11')->body, 'ROAS'));
actAs($B['uid'], $B['bid']);
http('POST', '/accounting/ad-spends/' . $sp[0]['id'] . '/delete');
check('অন্য দোকান খরচ মুছতে পারে না', (bool) DB::value('SELECT id FROM ad_spends WHERE id = ?', [$sp[0]['id']]));
actAs($A['uid'], $A['bid']);


section('চেকআউটের নিয়ম (ডেলিভারি, সুরক্ষা, ঘর, অগ্রিম)');
actAs($A['uid'], $A['bid']);
$shop = ['Host' => 'shop.dnjit.com', 'X-Forwarded-Proto' => 'https'];
$sp = DB::one('SELECT * FROM products WHERE business_id = ? AND sku = ?', [$A['bid'], 'JS-RED']);
DB::update('products', ['stock' => 500], ['id' => $sp['id']]);
$coForm = function () use ($shop) {
    $f = http('GET', '/alif-shop/checkout', [], $shop)->body;
    preg_match('/name="t" value="(\d+)"/', $f, $a); preg_match('/name="sig" value="([a-f0-9]+)"/', $f, $b);
    return ['t' => $a[1] ?? '', 'sig' => $b[1] ?? '', 'body' => $f];
};
$co2 = function (array $over) use ($coForm, $shop, $sp) {
    $f = $coForm();
    $post = $over + ['t' => $f['t'], 'sig' => $f['sig'], 'name' => 'Nadia Islam', 'phone' => '01811112222', 'address' => 'House 7, Road 3', 'items' => [$sp['id'] => '1']];
    return http('POST', '/alif-shop/checkout', $post, $shop + ['Origin' => 'https://shop.dnjit.com']);
};
$lastOrder = fn(string $phone) => DB::one('SELECT * FROM orders WHERE business_id = ? AND recipient_phone = ? ORDER BY id DESC LIMIT 1', [$A['bid'], $phone]);
foreach (['store_ask_district' => '1', 'store_dup_hours' => '24', 'store_dup_block' => '1', 'store_free_delivery_over' => '0', 'store_min_fill' => '0', 'store_ip_hourly' => '0'] as $k => $v) { Settings::set($A['bid'], $k, $v); }
$f = $coForm();
check('চেকআউটে জেলা/থানা তালিকা (৬৪ জেলা)', str_contains($f['body'], 'data-geo') && substr_count($f['body'], '<option') > 64 && str_contains($f['body'], 'ধানমন্ডি'));
$res = $co2(['district' => 'ঢাকা', 'thana' => 'ধানমন্ডি', 'phone' => '01811110001']);
$o = $lastOrder('01811110001');
check('ঢাকার ভেতরের থানা → ভেতরের চার্জ, ঠিকানায় থানা-জেলা', $res->status === 303 && $o && (float) $o['delivery_charge'] === 70.0 && str_ends_with((string) $o['recipient_address'], 'ধানমন্ডি, ঢাকা'));
$co2(['district' => 'ঢাকা', 'thana' => 'সাভার', 'phone' => '01811110002']);
check('ঢাকা জেলার বাইরের থানা (সাভার) → বাইরের চার্জ', (float) ($lastOrder('01811110002')['delivery_charge'] ?? 0) === 130.0);
$res = $co2(['district' => 'ঢাকা', 'thana' => 'Nowhere', 'phone' => '01811110003']);
check('ভুল থানা নেয় না', $res->status === 422 && !$lastOrder('01811110003'));
Settings::set($A['bid'], 'store_delivery_mode', 'flat'); Settings::set($A['bid'], 'store_delivery_flat', '99');
$co2(['phone' => '01811110004', 'address' => 'House 9, Road 4, Rajshahi']);
check('সারা দেশে এক চার্জ', (float) ($lastOrder('01811110004')['delivery_charge'] ?? 0) === 99.0);
Settings::set($A['bid'], 'store_delivery_mode', 'zones');
// সুরক্ষা
$res = $co2(['district' => 'ঢাকা', 'thana' => 'ধানমন্ডি', 'phone' => '01811110001']);
check('একই নম্বরে ২৪ ঘণ্টায় আবার অর্ডার আটকায়', $res->status === 429 && str_contains($res->body, $o['invoice']));
$res = $co2(['district' => 'ঢাকা', 'thana' => 'ধানমন্ডি', 'phone' => '01811110001', 'again' => (string) $o['public_token']]);
check('"আরেকটি অর্ডার" টোকেন থাকলে আটকায় না', $res->status === 303);
$co2(['district' => 'ঢাকা', 'thana' => 'মিরপুর', 'phone' => '01811110010', 'device' => 'devABCDEFGH123']);
$res = $co2(['district' => 'ঢাকা', 'thana' => 'মিরপুর', 'phone' => '01811110011', 'device' => 'devABCDEFGH123']);
check('একই ফোন/ব্রাউজার থেকে অন্য নম্বরেও আটকায়', $res->status === 429 && !$lastOrder('01811110011'));
Settings::set($A['bid'], 'store_dup_block', '0');
$res = $co2(['district' => 'ঢাকা', 'thana' => 'মিরপুর', 'phone' => '01811110011', 'device' => 'devABCDEFGH123']);
$wo = $lastOrder('01811110011');
check('ব্লক বন্ধ থাকলে অর্ডার আসে, সতর্কবার্তাসহ', $res->status === 303 && str_contains((string) $wo['warning'], 'ফোন/ব্রাউজার') && str_contains(http('GET', '/orders/' . $wo['id'])->body, 'আরেকটা অর্ডার আছে') && str_contains(http('GET', '/orders')->body, '⚠ আবার অর্ডার'));
Settings::set($A['bid'], 'store_dup_block', '1');
Settings::set($A['bid'], 'store_min_fill', '5');
$res = $co2(['district' => 'ঢাকা', 'thana' => 'মিরপুর', 'phone' => '01811110020']);
check('খুব দ্রুত ফর্ম জমা আটকায়', $res->status === 429 && str_contains($res->body, 'দ্রুত'));
Settings::set($A['bid'], 'store_min_fill', '0'); Settings::set($A['bid'], 'store_ip_hourly', '1');
App\Core\Cache::forget('store_ip_h:' . $A['bid'] . ':203.0.113.77');
$p1 = $co2(['district' => 'ঢাকা', 'thana' => 'মিরপুর', 'phone' => '01811110021'] + []);
$f = $coForm();
$r1 = http('POST', '/alif-shop/checkout', ['t' => $f['t'], 'sig' => $f['sig'], 'name' => 'X Y', 'phone' => '01811110022', 'address' => 'House 1, Road 1', 'district' => 'ঢাকা', 'thana' => 'মিরপুর', 'items' => [$sp['id'] => '1']], $shop + ['X-Forwarded-For' => '203.0.113.77']);
$r2 = http('POST', '/alif-shop/checkout', ['t' => $f['t'], 'sig' => $f['sig'], 'name' => 'X Z', 'phone' => '01811110023', 'address' => 'House 1, Road 1', 'district' => 'ঢাকা', 'thana' => 'মিরপুর', 'items' => [$sp['id'] => '1']], $shop + ['X-Forwarded-For' => '203.0.113.77']);
check('এক IP থেকে ঘণ্টায় সীমা', $r1->status === 303 && $r2->status === 429);
Settings::set($A['bid'], 'store_ip_hourly', '0');
// চেকআউটের ঘর
Settings::set($A['bid'], 'store_note_mode', 'required'); Settings::set($A['bid'], 'store_note_label', 'ডেলিভারির সময়');
Settings::set($A['bid'], 'store_custom_fields', json_encode([['label' => 'পায়ের মাপ', 'type' => 'select', 'options' => '40, 41, 42', 'required' => true], ['label' => 'বিকল্প নম্বর', 'type' => 'text']]));
$f = $coForm();
check('বাড়তি ঘর চেকআউটে', str_contains($f['body'], 'পায়ের মাপ') && str_contains($f['body'], 'ডেলিভারির সময় *'));
$res = $co2(['district' => 'ঢাকা', 'thana' => 'মিরপুর', 'phone' => '01811110030', 'f1' => '45']);
check('বাধ্যতামূলক ঘর/তালিকার বাইরের মান নেয় না', $res->status === 422 && str_contains($res->body, 'পায়ের মাপ') && str_contains($res->body, 'ডেলিভারির সময় লিখুন'));
$co2(['district' => 'ঢাকা', 'thana' => 'মিরপুর', 'phone' => '01811110030', 'f1' => '41', 'f2' => '01900000000', 'note' => 'বিকেলে']);
$no = (string) ($lastOrder('01811110030')['note'] ?? '');
check('ঘরের মান অর্ডারের নোটে', str_contains($no, 'পায়ের মাপ: 41') && str_contains($no, 'বিকল্প নম্বর: 01900000000') && str_contains($no, 'ডেলিভারির সময়: বিকেলে'));
Settings::set($A['bid'], 'store_note_mode', 'optional'); Settings::set($A['bid'], 'store_custom_fields', '[]');
// অগ্রিম
actAs($A['uid'], $A['bid']);
$res = http('POST', '/store/settings/advance', ['store_adv_mode' => 'delivery', 'store_adv_scope' => 'outside', 'store_bkash' => '', 'store_nagad' => '']);
check('নম্বর ছাড়া অগ্রিম চালু হয় না', Settings::get($A['bid'], 'store_adv_mode', 'off') === 'off');
http('POST', '/store/settings/advance', ['store_adv_mode' => 'delivery', 'store_adv_scope' => 'outside', 'store_bkash' => '০১৭১১২২২৩৩৩', 'store_nagad' => '']);
check('অগ্রিম সেটিংস (নম্বর ঠিক করে সেভ)', Settings::get($A['bid'], 'store_bkash') === '01711222333' && Settings::get($A['bid'], 'store_adv_mode') === 'delivery');
$co2(['district' => 'ঢাকা', 'thana' => 'গুলশান', 'phone' => '01811110040']);
$io = $lastOrder('01811110040');
check('শুধু বাইরে অগ্রিম — ঢাকার ভেতরে লাগে না', $io && $io['adv_status'] === null);
$res = $co2(['district' => 'রাজশাহী', 'thana' => 'বাঘা', 'phone' => '01811110041']);
check('বাইরে অগ্রিম ছাড়া অর্ডার নেয় না', $res->status === 422 && str_contains($res->body, 'bKash'));
$res = $co2(['district' => 'রাজশাহী', 'thana' => 'বাঘা', 'phone' => '01811110041', 'adv_method' => 'bkash', 'adv_trx' => 'ab']);
check('ভুল TrxID নেয় না', $res->status === 422 && str_contains($res->body, 'TrxID'));
$res = $co2(['district' => 'রাজশাহী', 'thana' => 'বাঘা', 'phone' => '01811110041', 'adv_method' => 'bkash', 'adv_trx' => '9bg7h2k4lm', 'adv_sender' => '01755500000']);
$ao = $lastOrder('01811110041');
check('অগ্রিমসহ অর্ডার: যাচাই বাকি, COD এখনো পুরো', $res->status === 303 && $ao['adv_status'] === 'pending' && $ao['adv_trx'] === '9BG7H2K4LM' && (float) $ao['adv_amount'] === 130.0 && (float) $ao['cod_amount'] === (float) $ao['total'] && str_contains(http('GET', '/orders')->body, 'অগ্রিম যাচাই বাকি'));
$res = $co2(['district' => 'রাজশাহী', 'thana' => 'বাঘা', 'phone' => '01811110042', 'adv_method' => 'bkash', 'adv_trx' => '9BG7H2K4LM']);
check('একই TrxID দুবার নেয় না', $res->status === 422 && !$lastOrder('01811110042'));
http('POST', '/orders/' . $ao['id'] . '/advance', ['verified' => '1']);
$ao2 = DB::one('SELECT * FROM orders WHERE id = ?', [$ao['id']]);
check('প্যানেলে যাচাই → অগ্রিম কাটে COD থেকে', $ao2['adv_status'] === 'verified' && (float) $ao2['advance_paid'] === 130.0 && abs((float) $ao2['cod_amount'] - ((float) $ao2['total'] - 130)) < 0.01);
http('POST', '/orders/' . $ao['id'] . '/advance', ['verified' => '0']);
check('"পাওয়া যায়নি" → পুরো টাকা আবার COD', (float) DB::value('SELECT cod_amount FROM orders WHERE id = ?', [$ao['id']]) === (float) $ao2['total']);
Settings::set($A['bid'], 'store_adv_mode', 'off');
// থ্যাংক ইউ ও চ্যাটবট
Settings::set($A['bid'], 'store_thanks_title', 'শুকরিয়া {name}, অর্ডার {order_no}');
Settings::set($A['bid'], 'store_again_on', '1');
$tp = http('GET', '/alif-shop/order/' . $ao['public_token'], [], $shop)->body;
check('থ্যাংক ইউ পেজের লেখা আর "আরেকটি অর্ডার" বাটন', str_contains($tp, 'শুকরিয়া Nadia, অর্ডার ' . $ao['invoice']) && str_contains($tp, 'again=' . $ao['public_token']));
$j = json_decode(http('GET', '/alif-shop/api/again?token=' . $ao['public_token'], [], $shop)->body, true);
check('আগের নাম/নম্বর আনা যায় (ঠিকানা নয়)', ($j['ok'] ?? false) && $j['phone'] === '01811110041' && !isset($j['address']));
http('POST', '/store/settings/chat', ['store_chat_on' => '1', 'store_chat_messenger' => 'https://www.facebook.com/alif.shop?ref=x', 'store_chat_call' => '1', 'faq_q' => ['ডেলিভারি কবে?', ''], 'faq_a' => ['১-৩ দিনে', '']]);
$hp = http('GET', '/alif-shop', [], $shop)->body;
check('চ্যাটবট: Messenger, প্রশ্ন-উত্তর', Settings::get($A['bid'], 'store_chat_messenger') === 'alif.shop' && str_contains($hp, 'data-chat') && str_contains($hp, 'm.me/alif.shop') && str_contains($hp, 'ডেলিভারি কবে?'));
$bad = [];
foreach (['delivery', 'protect', 'fields', 'thanks', 'advance', 'chat'] as $tb) { if (http('GET', '/store?tab=' . $tb)->status !== 200) { $bad[] = $tb; } }
check('স্টোর সেটিংসের নতুন ট্যাব', !$bad, implode(',', $bad));
foreach (['store_ask_district' => '0', 'store_thanks_title' => '', 'store_again_on' => '0', 'store_chat_on' => '0'] as $k => $v) { Settings::set($A['bid'], $k, $v); }


section('প্রোফাইল: ইমেইল যোগ করে লগইন');
actAs($A['uid'], $A['bid']);
$uPhone = DB::value('SELECT phone FROM users WHERE id = ?', [$A['uid']]);
http('POST', '/profile', ['name' => 'Owner A', 'phone' => $uPhone, 'email' => 'OwnerA@Example.com']);
check('ইমেইল সেভ', DB::value('SELECT email FROM users WHERE id = ?', [$A['uid']]) === 'ownera@example.com');
$_SESSION = [];
check('নতুন ইমেইলে লগইন', App\Core\Auth::attempt('ownera@example.com', 'secret123'));
actAs($B['uid'], $B['bid']);
http('POST', '/profile', ['name' => 'Owner B', 'phone' => DB::value('SELECT phone FROM users WHERE id = ?', [$B['uid']]), 'email' => 'ownera@example.com']);
check('অন্যের ইমেইল নেওয়া যায় না', DB::value('SELECT email FROM users WHERE id = ?', [$B['uid']]) !== 'ownera@example.com');
actAs($A['uid'], $A['bid']);


section('মেসেঞ্জার → খসড়া অর্ডার');
actAs($A['uid'], $A['bid']);
$bizA = DB::one('SELECT * FROM businesses WHERE id = ?', [$A['bid']]);
$hook = '/webhook/messenger/' . $bizA['webhook_token'];
$vtok = App\Services\Messenger::verifyToken($A['bid']);
$r = http('GET', $hook . '?hub_mode=subscribe&hub_verify_token=' . $vtok . '&hub_challenge=CH123');
check('Meta webhook যাচাই', $r->status === 200 && $r->body === 'CH123' && http('GET', $hook . '?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=x')->status === 403);
$appSecret = str_repeat('ab12', 8);
http('POST', '/settings/messenger', ['messenger_page_id' => '1122334455', 'messenger_page_token' => 'EAAB' . str_repeat('x', 60), 'messenger_app_secret' => $appSecret, 'messenger_on' => '1']);
check('সেটিংস সেভ (টোকেন/সিক্রেট এনক্রিপ্ট)', App\Services\Messenger::enabled($A['bid']) && Settings::get($A['bid'], 'messenger_app_secret') === $appSecret && DB::value("SELECT encrypted FROM settings WHERE business_id = ? AND " . DB::ident('key') . " = 'messenger_page_token'", [$A['bid']]) == 1);
http('POST', '/settings/messenger', ['messenger_page_id' => 'abc', 'messenger_on' => '1']);
check('ভুল Page ID নেয় না', Settings::get($A['bid'], 'messenger_page_id') === '1122334455');
$mkEvent = fn(string $mid, string $text, string $psid = 'PSID777', bool $echo = false, string $page = '1122334455') => json_encode(['object' => 'page', 'entry' => [['id' => $page, 'time' => time() * 1000, 'messaging' => [
    $echo ? ['sender' => ['id' => $page], 'recipient' => ['id' => $psid], 'timestamp' => time() * 1000, 'message' => ['mid' => $mid, 'text' => $text, 'is_echo' => true]]
          : ['sender' => ['id' => $psid], 'recipient' => ['id' => $page], 'timestamp' => time() * 1000, 'message' => ['mid' => $mid, 'text' => $text]],
]]]], JSON_UNESCAPED_UNICODE);
$send = function (string $body) use ($hook, $appSecret) {
    return http('POST', $hook, [], ['Content-Type' => 'application/json', 'X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', $body, $appSecret)], $body);
};
$b1 = $mkEvent('m.1', 'ভাই এটার দাম কত?');
check('সই ছাড়া/ভুল সই নেয় না', http('POST', $hook, [], ['Content-Type' => 'application/json'], $b1)->status === 403 && http('POST', $hook, [], ['X-Hub-Signature-256' => 'sha256=00'], $b1)->status === 403);
HttpClient::fake(fn($m, $url) => str_contains($url, '/PSID777') ? ['status' => 200, 'body' => '{"name":"Karim Uddin FB"}'] : ['status' => 404, 'body' => '{}']);
$r = $send($b1);
check('নম্বর ছাড়া মেসেজে খসড়া হয় না, মেসেজ জমা থাকে', $r->status === 200 && $r->body === 'EVENT_RECEIVED' && (int) DB::value('SELECT COUNT(*) FROM messenger_messages WHERE business_id = ?', [$A['bid']]) === 1 && !DB::value('SELECT id FROM messenger_drafts WHERE business_id = ?', [$A['bid']]));
$send($mkEvent('m.2', "নাম: করিম উদ্দিন\n01755544433\nঠিকানা: বাসা ১২, রোড ৫, মিরপুর ১০, ঢাকা"));
$d = DB::one('SELECT * FROM messenger_drafts WHERE business_id = ? AND psid = ?', [$A['bid'], 'PSID777']);
check('নম্বর পেলে খসড়া: নাম, ফোন, ঠিকানা, ফেসবুক নাম', $d && $d['phone'] === '01755544433' && str_contains((string) $d['name'], 'করিম') && str_contains((string) $d['address'], 'মিরপুর') && $d['profile_name'] === 'Karim Uddin FB' && (int) $d['messages'] === 2);
$send($mkEvent('m.2', "নাম: করিম উদ্দিন\n01755544433"));
check('একই মেসেজ আবার এলে দুবার নয়', (int) DB::value('SELECT COUNT(*) FROM messenger_messages WHERE business_id = ?', [$A['bid']]) === 2);
$send($mkEvent('m.3', 'জি ভাইয়া, ধন্যবাদ', 'PSID777', true));
$send($mkEvent('m.4', '01811122233 ঢাকা', 'PSID999', false, '999999'));
check('পেজের নিজের উত্তর জমা হয়, অন্য পেজের ইভেন্ট বাদ', (int) DB::value('SELECT COUNT(*) FROM messenger_messages WHERE business_id = ? AND from_page = 1', [$A['bid']]) === 1 && !DB::value('SELECT id FROM messenger_messages WHERE mid = ?', ['m.4']) && (int) DB::value('SELECT COUNT(*) FROM messenger_drafts WHERE business_id = ?', [$A['bid']]) === 1);
$page = http('GET', '/messenger')->body;
check('প্যানেলে খসড়া তালিকা ও কথোপকথন', str_contains($page, '01755544433') && str_contains($page, 'অর্ডার বানান') && str_contains(http('GET', '/messenger/' . $d['id'])->body, 'দাম কত') && str_contains(http('GET', '/')->body, 'মেসেঞ্জার অর্ডার'));
$r = http('POST', '/messenger/' . $d['id'] . '/convert');
check('অর্ডার বানান → ফর্মে সব বসানো', $r->status === 302 && str_contains($r->headers['Location'] ?? '', '/orders/create') && ($_SESSION['_prefill_order']['recipient_phone'] ?? '') === '01755544433' && ($_SESSION['_prefill_order']['source'] ?? '') === 'facebook');
$f = http('GET', '/orders/create')->body;
check('অর্ডারের ফর্মে নাম-ঠিকানা', str_contains($f, '01755544433') && str_contains($f, 'মিরপুর'));
$mo = sampleOrder($A['bid'], '01755544433');
check('একই নম্বরে অর্ডার হলে খসড়া শেষ', DB::value('SELECT status FROM messenger_drafts WHERE id = ?', [$d['id']]) === 'converted' && (int) DB::value('SELECT order_id FROM messenger_drafts WHERE id = ?', [$d['id']]) === $mo);
$send($mkEvent('m.5', "আরেকটা লাগবে 01755544433"));
check('৭ দিনের মধ্যে অর্ডার থাকলে নতুন খসড়া নয়', (int) DB::value("SELECT COUNT(*) FROM messenger_drafts WHERE business_id = ? AND status = 'pending'", [$A['bid']]) === 0);
$send($mkEvent('m.6', "01922233344 রাজশাহী সদর, বাসা ৪", 'PSID555'));
$d2 = DB::one("SELECT * FROM messenger_drafts WHERE business_id = ? AND psid = 'PSID555'", [$A['bid']]);
actAs($B['uid'], $B['bid']);
check('অন্য দোকান খসড়া ধরতে পারে না', http('POST', '/messenger/' . $d2['id'] . '/convert')->status === 404);
actAs($A['uid'], $A['bid']);
http('POST', '/messenger/' . $d2['id'] . '/dismiss');
check('খসড়া বাদ দেওয়া', DB::value('SELECT status FROM messenger_drafts WHERE id = ?', [$d2['id']]) === 'dismissed');
HttpClient::fake(function ($m, $url) {
    if (str_contains($url, '/me?')) { return ['status' => 200, 'body' => '{"id":"1122334455","name":"DNJ-SHOP"}']; }
    if (str_contains($url, '/subscribed_apps')) { return ['status' => 200, 'body' => '{"success":true}']; }
    return ['status' => 404, 'body' => '{}'];
});
http('POST', '/settings/test-messenger');
check('সংযোগ পরীক্ষা: পেজ যুক্ত (subscribed_apps)', str_contains(json_encode($_SESSION['_flash'] ?? $_SESSION, JSON_UNESCAPED_UNICODE), 'DNJ-SHOP') && str_contains(end(HttpClient::$sent)['url'], '/1122334455/subscribed_apps'));
HttpClient::fake(function ($m, $url) {
    if (str_contains($url, '/me?')) { return ['status' => 400, 'body' => '{"error":{"code":100,"message":"requires pages_read_engagement"}}']; }
    if (str_contains($url, '/subscribed_apps')) { return ['status' => 200, 'body' => '{"success":true}']; }
    return ['status' => 404, 'body' => '{}'];
});
$t = App\Services\Messenger::test($A['bid']);
check('পেজের নাম পড়ার অনুমতি না থাকলেও Page ID দিয়ে যুক্ত হয়', $t['ok'] && str_contains($t['message'], '1122334455'));
foreach (['privacy' => 'Privacy Policy', 'terms' => 'Terms of Service', 'data-deletion' => 'Data Deletion'] as $pth => $needle) {
    $lr = http('GET', '/' . $pth);
    check("প্রকাশ্য পাতা /$pth লগইন ছাড়া খোলে", $lr->status === 200 && str_contains($lr->body, $needle));
}
check('Messenger সেটিংস পেজ', str_contains(http('GET', '/settings?tab=messenger')->body, $vtok));
HttpClient::fake(null);
Settings::set($A['bid'], 'messenger_on', '0');

section('রিভিউয়ার রোল (Meta অ্যাপ রিভিউ)');
$rv = DB::insert('users', ['name' => 'Meta Reviewer', 'phone' => '01700000088', 'password' => password_hash('x', PASSWORD_DEFAULT), 'created_at' => now(), 'updated_at' => now()]);
DB::insert('business_user', ['business_id' => $A['bid'], 'user_id' => $rv, 'role' => 'reviewer', 'created_at' => now()]);
$mkDraft = fn(string $n, string $ph, string $ps) => DB::insert('messenger_drafts', ['business_id' => $A['bid'], 'psid' => $ps, 'name' => $n, 'phone' => $ph, 'address' => 'ঠিকানা ' . $n, 'last_text' => 'x', 'messages' => 1, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
$dReal = $mkDraft('আসল কাস্টমার', '01799988877', 'psid-real');
$dTest = $mkDraft('Test User', '01712345678', 'psid-test');
$dRealDone = $mkDraft('পুরোনো কাস্টমার', '01799988866', 'psid-real2');
DB::update('messenger_drafts', ['status' => 'dismissed'], ['id' => $dRealDone]);
actAs($rv, $A['bid']);
$pg = http('GET', '/messenger');
check('রিভিউয়ার শুধু টেস্ট খসড়া দেখে', $pg->status === 200 && str_contains($pg->body, 'Test User') && !str_contains($pg->body, '01799988877') && !str_contains($pg->body, '01755544433'));
check('রিভিউয়ারের মেনুতে আর কিছু নেই', !str_contains($pg->body, 'ড্যাশবোর্ড') && !str_contains($pg->body, 'অসম্পূর্ণ অর্ডার') && !str_contains($pg->body, '/profile'));
check('শেষ হওয়া তালিকাতেও আসল কাস্টমার নেই', !str_contains(http('GET', '/messenger?tab=done')->body, '01799988866'));
check('আসল কাস্টমারের কথোপকথন ৪০৪', http('GET', '/messenger/' . $dReal)->status === 404 && http('GET', '/messenger/' . $dTest)->status === 200);
check('আসল খসড়া অর্ডারে নিতে পারে না', http('POST', '/messenger/' . $dReal . '/convert')->status === 404);
$cv = http('POST', '/messenger/' . $dTest . '/convert');
$fm = http('GET', '/orders/create');
check('টেস্ট খসড়া থেকে ভরা ফর্ম দেখে, সেভ বোতাম নেই', $cv->status === 302 && $fm->status === 200 && str_contains($fm->body, '01712345678') && !str_contains($fm->body, 'সেভ করুন</button>'));
$before = (int) DB::value('SELECT COUNT(*) FROM orders');
$sv = http('POST', '/orders', ['recipient_name' => 'x', 'recipient_phone' => '01712345678', 'recipient_address' => 'বাসা ১২, মিরপুর ১০, ঢাকা', 'items' => [['name' => 'a', 'qty' => 1, 'price' => 1]]]);
check('সরাসরি POST করেও অর্ডার সেভ হয় না', $sv->status === 403 && (int) DB::value('SELECT COUNT(*) FROM orders') === $before);
check('/ খুললে মেসেঞ্জারে যায়', http('GET', '/')->status === 302);
// auth গ্রুপের প্রতিটা রুট ধরে: অনুমোদিত তালিকা ছাড়া সব ৪০৩
preg_match_all('/\$r->(get|post)\(\'([^\']+)\'/', substr($rt = file_get_contents(__DIR__ . '/../app/routes.php'), strpos($rt, "group(['auth', 'csrf']")), $mm, PREG_SET_ORDER);
$open = [];
foreach ($mm as $m) {
    $path = preg_replace('/\{[a-z_]+\}/', '1', $m[2]);
    if (Permissions::reviewerMay(strtoupper($m[1]), $path) || $path === '/') { continue; }
    actAs($rv, $A['bid']);
    if (http(strtoupper($m[1]), $path)->status !== 403) { $open[] = $m[1] . ' ' . $path; }
}
check('বাকি সব রুট রিভিউয়ারের জন্য বন্ধ (' . count($mm) . 'টা দেখা হয়েছে)', count($mm) > 80 && $open === [], implode(', ', $open));
actAs($A['uid'], $A['bid']);
Permissions::save($A['bid'], ['reviewer' => array_keys(Permissions::PERMISSIONS)]);
check('অনুমতির ছক দিয়ে রিভিউয়ারের ক্ষমতা বাড়ে না', Permissions::forRole('reviewer', $A['bid']) === ['orders.edit']);
check('মালিক আগের মতো সব খসড়া দেখে', str_contains(http('GET', '/messenger')->body, '01799988877'));
check('টিম পাতায় রিভিউয়ার রোল আছে', str_contains(http('GET', '/users')->body, 'value="reviewer"'));


section('হোমপেজ');
Auth::logout();
$hp = http('GET', '/');
check('লগইন ছাড়া / খুললে হোমপেজ', $hp->status === 200 && str_contains($hp->body, 'ইনবক্সের মেসেজ থেকে') && str_contains($hp->body, '<link rel="canonical"') && !str_contains($hp->body, 'noindex'));
check('নমুনা মেসেজগুলো আসল পার্সার ঠিক পড়ে', array_map(fn($m) => [($p = OrderParser::parse($m))['name'], $p['product'], $p['qty'], (int) $p['amount']], App\Controllers\HomeController::SAMPLES) === [['সুমাইয়া আক্তার', 'লাল থ্রি-পিস', 1, 1250], ['Rakib Hasan', 'Panjabi', 2, 2100], ['নুসরাত জাহান', 'জামদানি শাড়ি', 1, 3450]]);
$_COOKIE['lang'] = 'en';
check('ইংরেজি হোমপেজ', str_contains(http('GET', '/')->body, 'From an inbox message to a courier parcel'));
unset($_COOKIE['lang']);
check('প্যানেলের পাতা লগইন ছাড়া খোলে না', http('GET', '/orders')->status === 302);
actAs($A['uid'], $A['bid']);
check('লগইন থাকলে / তে ড্যাশবোর্ড', str_contains(http('GET', '/')->body, 'ড্যাশবোর্ড') && !str_contains(http('GET', '/')->body, 'ইনবক্সের মেসেজ থেকে'));

section('নতুন অ্যাকাউন্ট ও অনুমোদন');
DB::update('users', ['is_super_admin' => 1], ['id' => $A['uid']]);
Auth::logout();
$_SESSION['_csrf'] = 'tok';
check('লগইন আর হোমপেজে অ্যাকাউন্ট খোলার বোতাম', str_contains(http('GET', '/login')->body, 'নতুন অ্যাকাউন্ট খুলুন') && str_contains(http('GET', '/')->body, '/register') && str_contains(http('GET', '/register')->body, 'শর্তাবলি'));
$su = ['name' => 'নতুন সেলার', 'shop' => 'নতুন সেলার শপ', 'phone' => '01755500011', 'password' => 'secret123'];
http('POST', '/register', ['website' => 'spam'] + $su);
check('লুকানো ঘর পূরণ করলে (বট) অ্যাকাউন্ট হয় না', !DB::value('SELECT id FROM users WHERE phone = ?', ['01755500011']));
$sr = http('POST', '/register', $su);
$ns = DB::one('SELECT b.* FROM businesses b JOIN business_user bu ON bu.business_id = b.id JOIN users u ON u.id = bu.user_id WHERE u.phone = ?', ['01755500011']);
$nu = (int) DB::value('SELECT id FROM users WHERE phone = ?', ['01755500011']);
check('আবেদন জমা, দোকান অপেক্ষায়', $sr->status === 302 && $ns['status'] === 'pending' && str_contains(http('GET', '/business/select')->body, 'আপনার আবেদন জমা হয়েছে'));
$blocked = array_filter(['/orders', '/settings', '/fraud', '/admin/shops', '/profile'], fn($p) => http('GET', $p)->status !== 302);
check('অনুমোদনের আগে প্যানেল বন্ধ', $blocked === [] && http('GET', '/')->status === 302, implode(',', $blocked));
http('POST', '/business/create', ['name' => 'ফাঁকি শপ']);
check('আরেকটা দোকান খুলে অনুমোদন এড়ানো যায় না', !DB::value('SELECT id FROM businesses WHERE name = ?', ['ফাঁকি শপ']));
http('POST', '/business/select', ['business_id' => $ns['id']]);
check('অপেক্ষায় থাকা দোকান বেছেও ঢোকা যায় না', http('GET', '/orders')->status === 302);
actAs($B['uid'], $B['bid']);
check('অন্য দোকানের মালিক আবেদন দেখতে বা অনুমোদন দিতে পারে না', http('GET', '/admin/shops')->status === 403 && http('POST', '/admin/shops/' . $ns['id'] . '/approve')->status === 403 && DB::value('SELECT status FROM businesses WHERE id = ?', [$ns['id']]) === 'pending');
check('তার মেনুতেও নেই', !str_contains(http('GET', '/')->body, '/admin/shops'));
actAs($A['uid'], $A['bid']);
$al = http('GET', '/admin/shops')->body;
check('প্ল্যাটফর্ম মালিক আবেদন দেখে', str_contains($al, 'নতুন সেলার শপ') && str_contains(http('GET', '/')->body, '/admin/shops'));
check('চালু দোকান ভুলে বাতিল হয় না', http('POST', '/admin/shops/' . $B['bid'] . '/reject')->status === 404);
http('POST', '/admin/shops/' . $ns['id'] . '/approve');
$_SESSION = ['user_id' => $nu, 'business_id' => null, '_csrf' => 'tok'];
check('অনুমোদনের পর রিফ্রেশ করলেই প্যানেল খোলে', http('GET', '/business/select')->status === 302 && str_contains(http('GET', '/')->body, 'ড্যাশবোর্ড'));
check('নতুন দোকান অন্যের অর্ডার দেখে না', !str_contains(http('GET', '/orders')->body, 'DNJ10') && http('GET', '/orders/' . $oid)->status === 404);
Auth::logout();
$_SESSION['_csrf'] = 'tok';
for ($i = 0; $i < 9; $i++) { http('POST', '/register', ['phone' => '0175550002' . $i] + $su); }
check('এক IP থেকে বারবার অ্যাকাউন্ট খোলা আটকায়', !DB::value('SELECT id FROM users WHERE phone = ?', ['01755500028']) && (int) DB::value("SELECT COUNT(*) FROM users WHERE phone LIKE '0175550002%'") < 9);
actAs($A['uid'], $A['bid']);

section('প্ল্যান, মেয়াদ ও বিল');
use App\Services\Plans;
$pf = fn(string $k, string $v) => Settings::set(Plans::PLATFORM, 'platform_' . $k, $v);
$sid = $ns['id'];
$seller = fn() => actAs((int) $nu, (int) $sid);
check('নতুন সেলার ট্রায়ালে, পুরোনো দোকান ফ্রি', DB::value('SELECT plan FROM businesses WHERE id = ?', [$sid]) === 'trial' && DB::value('SELECT plan FROM businesses WHERE id = ?', [$A['bid']]) === 'free');
$seller();
check('বিলিং বন্ধ থাকলে কোনো সীমা নেই, মেনুতেও নেই', Plans::state(Auth::business())['status'] === 'free' && !str_contains(http('GET', '/')->body, '/billing"'));
check('সাধারণ সেলার প্ল্যান বদলাতে পারে না', http('GET', '/admin/plans')->status === 403 && http('POST', '/admin/plans', ['billing_on' => '1'])->status === 403 && http('POST', "/admin/shops/$sid/plan", ['plan' => 'free'])->status === 403);
actAs($A['uid'], $A['bid']);
$form = ['trial_days' => '7', 'grace_days' => '3', 'bkash' => '01711111111', 'plan' => [
    'p1' => ['name' => 'শুরু', 'month' => '৫০০', 'year' => '5000', 'products' => '2', 'staff' => '1', 'landing' => '0', 'features' => ['coupon']],
    'p2' => ['name' => 'ব্যবসা', 'month' => '1000', 'year' => '', 'products' => '', 'staff' => '', 'landing' => '', 'features' => array_keys(Plans::FEATURES)],
    'p3' => ['name' => 'বড়', 'month' => '', 'year' => '']]];
http('POST', '/admin/plans', ['bkash' => '', 'billing_on' => '1'] + $form);
check('নম্বর ছাড়া বিলিং চালু হয় না', !Plans::billingOn());
check('বিলিং বন্ধ থাকলে হোমপেজে দাম নেই', (function () { Auth::logout(); $r = !str_contains(http('GET', '/')->body, 'id="price"'); return $r; })());
actAs($A['uid'], $A['bid']);
DB::update('businesses', ['plan_expires_at' => '2020-01-01 00:00:00'], ['id' => $sid]);
http('POST', '/admin/plans', ['billing_on' => '1'] + $form);
check('দাম সেভ (বাংলা অঙ্কও), চালু', Plans::billingOn() && Plans::all()['p1']['month'] === 500.0 || (float) Plans::all()['p1']['month'] === 500.0);
check('দাম ছাড়া প্ল্যান বিক্রি হয় না', array_keys(Plans::onSale()) === ['p1', 'p2']);
check('চালু করামাত্র পুরোনো সেলার আটকায় না: ট্রায়াল আজ থেকে', strtotime((string) DB::value('SELECT plan_expires_at FROM businesses WHERE id = ?', [$sid])) > time() + 6 * 86400);
check('মালিকের নিজের দোকানে সীমা নেই', Plans::state(DB::one('SELECT * FROM businesses WHERE id = ?', [$A['bid']]))['status'] === 'free');
Auth::logout();
$home = http('GET', '/')->body;
check('হোমপেজে দাম', str_contains($home, 'id="price"') && str_contains($home, '৳৫০০') && str_contains($home, 'প্রথম ৭ দিন ফ্রি'));
$seller();
check('ট্রায়ালে সব খোলা', http('GET', '/accounting')->status === 200 && http('GET', '/billing')->status === 200);
DB::update('businesses', ['plan_expires_at' => date('Y-m-d H:i:s', time() - 60), 'store_slug' => 'seller-x', 'store_enabled' => 1], ['id' => $sid]);
$r = http('POST', '/products', ['name' => 'X', 'sale_price' => '10']);
check('মেয়াদ শেষে নতুন কাজ আটকায়, বিলে পাঠায়', $r->status === 302 && str_ends_with($r->headers['Location'], '/billing') && !DB::value("SELECT id FROM products WHERE business_id = ? AND name = 'X'", [$sid]));
check('মেয়াদ শেষে তথ্য দেখা যায়', http('GET', '/orders')->status === 200);
$sh = ['Host' => 'shop.dnjit.com', 'X-Forwarded-Proto' => 'https'];
check('মেয়াদ শেষে স্টোর বন্ধ', http('GET', '/seller-x', [], $sh)->status === 503);
$pay = ['choice' => 'p1:1', 'method' => 'bkash', 'sender' => '01755500001', 'trx' => 'abc12345xy'];
http('POST', '/billing/pay', ['choice' => 'p3:1'] + $pay);
http('POST', '/billing/pay', ['choice' => 'p2:12'] + $pay);
http('POST', '/billing/pay', ['trx' => '12'] + $pay);
check('বিক্রি নেই এমন প্ল্যান/ভুল TrxID নেয় না', (int) DB::value('SELECT COUNT(*) FROM plan_payments') === 0);
http('POST', '/billing/pay', $pay);
http('POST', '/billing/pay', $pay);
$pp = DB::one('SELECT * FROM plan_payments');
check('পেমেন্ট জমা, দাম সার্ভারের, একই TrxID একবার', (int) DB::value('SELECT COUNT(*) FROM plan_payments') === 1 && (float) $pp['amount'] === 500.0 && $pp['trx'] === 'ABC12345XY' && $pp['status'] === 'pending');
check('সেলার নিজে অনুমোদন দিতে পারে না', http('POST', '/admin/payments/' . $pp['id'], ['decision' => 'approve'])->status === 403 && DB::value('SELECT status FROM plan_payments') === 'pending');
actAs($A['uid'], $A['bid']);
check('মালিক পেমেন্ট দেখে', str_contains(http('GET', '/admin/shops')->body, 'ABC12345XY'));
http('POST', '/admin/payments/' . $pp['id'], ['decision' => 'approve']);
$until = (string) DB::value('SELECT plan_expires_at FROM businesses WHERE id = ?', [$sid]);
http('POST', '/admin/payments/' . $pp['id'], ['decision' => 'approve']);
check('অনুমোদনে ১ মাস, দুবার চাপলেও একবার', abs(strtotime($until) - strtotime('+1 month')) < 5 && DB::value('SELECT plan_expires_at FROM businesses WHERE id = ?', [$sid]) === $until && DB::value('SELECT plan FROM businesses WHERE id = ?', [$sid]) === 'p1');
check('আগে নবায়ন করলে বাকি দিন যোগ হয়', abs(strtotime(Plans::extend(['plan' => 'p1', 'plan_expires_at' => date('Y-m-d H:i:s', time() + 10 * 86400)], 'p1', 1)) - strtotime('+1 month', time() + 10 * 86400)) < 5);
check('বড় প্ল্যানে গেলে বাকি টাকা দিনে বদলায়', abs(strtotime(Plans::extend(['plan' => 'p1', 'plan_expires_at' => date('Y-m-d H:i:s', time() + 10 * 86400)], 'p2', 1)) - strtotime('+1 month', time() + 5 * 86400)) < 5);
$seller();
check('স্টোর আবার চালু', http('GET', '/seller-x', [], $sh)->status === 200);
$r = http('GET', '/fraud');
check('প্ল্যানে নেই এমন ফিচার বিলে পাঠায়', $r->status === 302 && str_ends_with($r->headers['Location'], '/billing') && http('GET', '/store/coupons')->status === 200);
foreach (['P1', 'P2', 'P3'] as $n) { http('POST', '/products', ['name' => $n, 'sale_price' => '10', 'is_active' => '1']); }
check('পণ্যের সীমা', (int) DB::value('SELECT COUNT(*) FROM products WHERE business_id = ?', [$sid]) === 2);
http('POST', '/users', ['name' => 'স্টাফ', 'phone' => '01755599999', 'role' => 'manager', 'password' => 'secret123']);
check('টিমের সীমা', !DB::value("SELECT id FROM users WHERE phone = '01755599999'"));
check('ল্যান্ডিং পেজের সীমা ০', http('POST', '/store/landing', ['product_id' => DB::value('SELECT id FROM products WHERE business_id = ?', [$sid])])->status === 302 && !DB::value('SELECT id FROM landing_pages WHERE business_id = ?', [$sid]));
$over = OrderService::create($sid, ['recipient_name' => 'ক', 'recipient_phone' => '01712340000', 'recipient_address' => 'ঢাকা'], [['name' => 'x', 'qty' => 1, 'price' => 5]], 'website');
check('সীমায় অর্ডার আসা আটকায় না', $over > 0);
http('POST', '/business/create', ['name' => 'দ্বিতীয় দোকান']);
$b2 = DB::one("SELECT * FROM businesses WHERE name = 'দ্বিতীয় দোকান'");
check('দ্বিতীয় দোকানে আবার ফ্রি ট্রায়াল নেই', $b2 && Plans::state($b2)['status'] === 'expired');
actAs($A['uid'], $A['bid']);
check('মালিক নিজের দোকান ভুলে বন্ধ করতে পারে না', http('POST', '/admin/shops/' . $A['bid'] . '/suspend')->status === 302 && DB::value('SELECT status FROM businesses WHERE id = ?', [$A['bid']]) === 'active');
http('POST', "/admin/shops/$sid/suspend");
check('সেলারের দোকান বন্ধ → স্টোর বন্ধ', DB::value('SELECT status FROM businesses WHERE id = ?', [$sid]) === 'suspended' && http('GET', '/seller-x', [], $sh)->status === 503);
http('POST', "/admin/shops/$sid/resume");
$pf('billing_on', '0');

section('ল্যান্ডিং পেজ');
foreach (['store_enabled' => 1] as $k => $v) { DB::update('businesses', [$k => $v], ['id' => $A['bid']]); }
foreach (['store_ask_district' => '0', 'store_min_fill' => '0', 'store_ip_hourly' => '0', 'store_dup_hours' => '0', 'store_adv_mode' => 'off', 'store_delivery_mode' => 'zones', 'store_delivery_inside' => '70', 'store_free_delivery_over' => '0', 'store_block_out_of_stock' => '0', 'store_note_mode' => 'optional', 'store_custom_fields' => '[]'] as $k => $v) { Settings::set($A['bid'], $k, $v); }
$aslug = DB::value('SELECT store_slug FROM businesses WHERE id = ?', [$A['bid']]);
$lpIn = ['product_id' => $hidden, 'headline' => 'গরমে আরাম <b>', 'slug' => 'summer', 'points' => "নরম\nহালকা", 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'pack_label' => ['', '৩টার প্যাক'], 'pack_qty' => ['1', '3'], 'pack_price' => ['৯৯', '1000'], 'pack_was' => ['', '1200'], 'rv_name' => ['রিনা'], 'rv_text' => ['ভালো'], 'rv_image' => ['javascript:alert(1)'], 'faq_q' => ['কবে?'], 'faq_a' => ['২ দিন']];
http('POST', '/store/landing', ['product_id' => $bProd] + $lpIn);
check('অন্য দোকানের পণ্য দিয়ে বানানো যায় না', !DB::value('SELECT id FROM landing_pages WHERE business_id = ?', [$A['bid']]));
http('POST', '/store/landing', $lpIn);
$lp = DB::one('SELECT * FROM landing_pages WHERE business_id = ?', [$A['bid']]);
$base = "/$aslug/l/summer";
check('খসড়া গ্রাহক দেখে না, সই থাকলে দেখা যায়', $lp && http('GET', $base, [], $sh)->status === 404 && http('GET', $base . '?draft=x', [], $sh)->status === 404 && http('GET', $base . '?draft=' . App\Services\Landing::draftKey((int) $lp['id']), [], $sh)->status === 200);
check('এডিট পাতা খোলে', http('GET', '/store/landing/' . $lp['id'])->status === 200 && http('GET', '/store/landing')->status === 200 && http('GET', '/store/landing/new')->status === 200);
http('POST', '/store/landing/' . $lp['id'], ['is_published' => '1'] + $lpIn);
$ua = $sh + ['User-Agent' => 'Mozilla/5.0 (Linux; Android)'];
$res = http('GET', $base, [], $ua);
check('প্রকাশিত পাতা, লেখা নিরাপদ, ভিডিও', $res->status === 200 && str_contains($res->body, 'গরমে আরাম &lt;b&gt;') && str_contains($res->body, 'embed/dQw4w9WgXcQ') && !str_contains($res->body, 'javascript:alert') && str_contains($res->body, '৳১,২০০'));
http('GET', $base, [], $sh + ['User-Agent' => 'facebookexternalhit/1.1']);
check('দেখার সংখ্যা, বট বাদ', (int) DB::value('SELECT views FROM landing_pages WHERE id = ?', [$lp['id']]) === 1);
preg_match('/name="t" value="(\d+)"/', $res->body, $mt); preg_match('/name="sig" value="([a-f0-9]+)"/', $res->body, $ms);
$lo = ['t' => $mt[1], 'sig' => $ms[1], 'lp' => (string) $lp['id'], 'pack' => '1', 'name' => 'মিতা', 'phone' => '01712349911', 'address' => 'বাসা ৫, রোড ২, ধানমন্ডি, ঢাকা', 'area' => 'inside', 'items' => [$sp['id'] => '5'], '_token' => ''];
$bad = http('POST', "/$aslug/checkout", ['phone' => '1'] + $lo, $sh);
check('ভুল হলে ল্যান্ডিং পেজেই ফেরে, প্যাক মনে থাকে', $bad->status === 422 && str_contains($bad->body, 'class="lp ') && str_contains($bad->body, 'value="1" checked'));
check('নেই এমন প্যাক নেয় না', http('POST', "/$aslug/checkout", ['pack' => '9'] + $lo, $sh)->status === 422);
$res = http('POST', "/$aslug/checkout", $lo, $sh);
$o = DB::one("SELECT * FROM orders WHERE recipient_phone = '01712349911'");
check('প্যাকের দাম হুবহু (৩টা ১০০০ + ডেলিভারি ৭০)', $res->status === 303 && $o && (float) $o['total'] === 1070.0 && (float) $o['cod_amount'] === 1070.0 && (int) DB::value('SELECT qty FROM order_items WHERE order_id = ?', [$o['id']]) === 3, json_encode($o));
check('কোন পাতা থেকে এসেছে জানা যায়', $o && (int) $o['landing_id'] === (int) $lp['id'] && str_contains((string) $o['note'], '৩টার প্যাক') && str_contains(http('GET', '/store/landing')->body, '৳১,০৭০'));
check('অন্য দোকানের লিংকে এই পাতা খোলে না', http('POST', '/seller-x/checkout', $lo, $sh)->status === 404);
http('POST', '/store/landing/' . $lp['id'] . '/copy');
check('কপি আলাদা লিংকে, খসড়া', (int) DB::value('SELECT COUNT(*) FROM landing_pages WHERE business_id = ? AND is_published = 0 AND views = 0', [$A['bid']]) === 1);
check('YouTube/Facebook ছাড়া ভিডিও নয়', App\Services\Landing::embed('https://evil.test/youtu.be') === null && str_contains((string) App\Services\Landing::embed('https://www.youtube.com/shorts/dQw4w9WgXcQ'), 'dQw4w9WgXcQ'));

section('কুপন, GTM, ডিজাইন');
http('POST', '/store/coupons', ['code' => 'eid 10', 'type' => 'percent', 'value' => '10', 'max_discount' => '200', 'min_order' => '1000', 'once_per_phone' => '1', 'is_active' => '1']);
http('POST', '/store/coupons', ['code' => 'FREEDEL', 'type' => 'delivery', 'is_active' => '1', 'usage_limit' => '1']);
http('POST', '/store/coupons', ['code' => 'OLD50', 'type' => 'fixed', 'value' => '50', 'is_active' => '1', 'ends_on' => '2020-01-01']);
http('POST', '/store/coupons', ['code' => 'BIG', 'type' => 'percent', 'value' => '150', 'is_active' => '1']);
check('কুপন সেভ, ভুল শতাংশ নয়', (int) DB::value('SELECT COUNT(*) FROM coupons WHERE business_id = ?', [$A['bid']]) === 3 && http('GET', '/store/coupons')->status === 200);
$cj = fn(string $q) => json_decode(http('GET', "/$aslug/api/coupon?$q", [], $sh)->body, true);
check('হিসাব: ১০%, সর্বোচ্চ ২০০', $cj('code=eid10&subtotal=1500')['discount'] == 150 && $cj('code=EID10&subtotal=5000')['discount'] == 200);
check('কম কেনাকাটা, মেয়াদ শেষ, ভুল কোড', !$cj('code=EID10&subtotal=500')['ok'] && !$cj('code=OLD50&subtotal=500')['ok'] && !$cj('code=NOPE&subtotal=500')['ok']);
$cf = http('GET', "/$aslug/checkout", [], $sh)->body;
check('চেকআউটে কুপনের ঘর', str_contains($cf, 'data-coupon-apply'));
$cc = ['lp' => '', 'pack' => '', 'items' => [$sp['id'] => '1'], 'coupon' => 'eid10', 'phone' => '01712349922'] + $lo;
$res = http('POST', "/$aslug/checkout", $cc, $sh);
$o = DB::one("SELECT * FROM orders WHERE recipient_phone = '01712349922'");
check('অর্ডারে ছাড় বসে (২৫০০ − ২০০ + ৭০)', $o && (float) $o['total'] === 2370.0 && (float) $o['discount'] === 200.0 && $o['coupon_code'] === 'EID10');
check('এক নম্বরে দ্বিতীয়বার চলে না', http('POST', "/$aslug/checkout", $cc, $sh)->status === 422 && (int) DB::value("SELECT COUNT(*) FROM orders WHERE recipient_phone = '01712349922'") === 1);
http('POST', "/$aslug/checkout", ['coupon' => 'FREEDEL', 'phone' => '01712349933'] + $cc, $sh);
check('ডেলিভারি ফ্রি, তারপর সীমা শেষ', (float) DB::value("SELECT delivery_charge FROM orders WHERE recipient_phone = '01712349933'") === 0.0 && http('POST', "/$aslug/checkout", ['coupon' => 'FREEDEL', 'phone' => '01712349944'] + $cc, $sh)->status === 422);
http('POST', '/settings/tracking', ['gtm_container_id' => "GTM-X');alert(1)//"]);
check('ভুল GTM আইডি নেয় না', Settings::get($A['bid'], 'gtm_container_id', '') === '');
http('POST', '/settings/tracking', ['gtm_container_id' => 'gtm-abc123']);
check('GTM স্টোর ও ল্যান্ডিং পেজে', str_contains(http('GET', "/$aslug", [], $sh)->body, "'GTM-ABC123'") && str_contains(http('GET', $base, [], $sh)->body, "'GTM-ABC123'"));
$home = fn() => http('GET', "/$aslug", [], $sh)->body;
http('POST', '/settings/clarity', ['clarity_project_id' => "abc');alert(1)//", 'clarity_on' => '1']);
check('ভুল Clarity ID নেয় না', Settings::get($A['bid'], 'clarity_project_id', '') === '' && !str_contains($home(), 'clarity.ms'));
http('POST', '/settings/clarity', ['clarity_project_id' => '(window, document, "clarity", "script", "Qx7ab12cd9");', 'clarity_on' => '1']);
check('Clarity: পুরো কোড পেস্ট করলেও ID বের হয়, স্টোর ও ল্যান্ডিং পেজে বসে', Settings::get($A['bid'], 'clarity_project_id') === 'qx7ab12cd9' && str_contains($home(), '"qx7ab12cd9"') && str_contains(http('GET', $base, [], $sh)->body, '"qx7ab12cd9"'));
check('প্রিভিউ রেকর্ড হয় না, অর্ডারের পাতা ঢাকা', !str_contains(http('GET', "/s/$aslug")->body, 'clarity.ms') && str_contains(http('GET', "/$aslug/order/" . DB::value("SELECT public_token FROM orders WHERE recipient_phone = '01712349922'"), [], $sh)->body, 'data-clarity-mask="true"'));
http('POST', '/settings/clarity', ['clarity_project_id' => 'qx7ab12cd9']);
check('Clarity সুইচ বন্ধ', !str_contains($home(), 'clarity.ms') && Settings::get($A['bid'], 'clarity_project_id') === 'qx7ab12cd9');
http('POST', '/settings/ga4-web', ['ga4_measurement_id' => 'G-WEB12345', 'ga4_on' => '1']);
$gaOn = str_contains($home(), 'gtag/js?id=G-WEB12345') && Tracking::configured($A['bid'], 'ga4');
http('POST', '/settings/ga4-web', ['ga4_measurement_id' => 'G-WEB12345']);
check('Google Analytics সুইচে চালু আর বন্ধ', $gaOn && !str_contains($home(), 'G-WEB12345') && !Tracking::configured($A['bid'], 'ga4') && Settings::get($A['bid'], 'clarity_on') === '0');
http('POST', '/settings/ga4-web', ['ga4_measurement_id' => 'G-ABC123', 'ga4_on' => '1']);
check('সেটিংসে কার্ড দুটো', str_contains($sp2 = http('GET', '/settings', ['tab' => 'tracking'])->body . http('GET', '/settings?tab=tracking')->body, 'settings/clarity') && str_contains($sp2, 'settings/ga4-web'));
foreach (array_keys(App\Services\StoreService::THEMES) as $t) { Settings::set($A['bid'], 'store_theme', $t); $okT = ($okT ?? true) && str_contains(http('GET', "/$aslug", [], $sh)->body, 'data-theme="' . $t . '"'); }
Settings::set($A['bid'], 'store_theme', 'x" onload="');
check('সব ডিজাইন খোলে, অচেনা হলে সাধারণটা', $okT && str_contains(http('GET', "/$aslug", [], $sh)->body, 'data-theme="classic"'));
check('প্রিভিউতে সেভ না করেই ডিজাইন দেখা', str_contains(http('GET', "/s/$aslug?theme=night")->body, 'data-theme="night"') && str_contains(http('GET', "/$aslug?theme=night", [], $sh)->body, 'data-theme="classic"'));

section('ওয়েবসাইটে অবস্থা ফেরত পাঠানো');
$siteReq = function (string $topic, array $body, ?string $sec = null) use ($intToken, $secret): App\Core\Response {
    $raw = json_encode($body, JSON_UNESCAPED_UNICODE);
    return http('POST', '/webhook/woocommerce/' . $intToken, [], ['Content-Type' => 'application/json', 'X-WC-Webhook-Signature' => base64_encode(hash_hmac('sha256', $raw, $sec ?? $secret, true)), 'X-WC-Webhook-Topic' => $topic], $raw);
};
$siteSent = function (): array { return array_values(array_filter(HttpClient::$sent, fn($x) => $x['url'] === 'https://shop.example.com/api/panel')); };
$siteUrl = fn() => DB::value('SELECT status_url FROM integrations WHERE token = ?', [$intToken]);
$siteOrder = fn(string $no) => ['id' => $no, 'number' => $no, 'status' => 'processing', 'payment_method' => 'cod', 'total' => '1060', 'shipping_total' => '60', 'billing' => ['first_name' => 'Rahim', 'phone' => '01799988877', 'address_1' => 'House 1, Dhaka'], 'line_items' => [['name' => 'Vase', 'quantity' => 1, 'total' => '1000']]];
HttpClient::fake(fn($m, $u) => str_contains($u, 'create_order') ? ['status' => 200, 'json' => ['status' => 200, 'data' => []]] : ['status' => 200, 'json' => ['ok' => true]]);
$siteReq('order.created', $siteOrder('JD-0'));
$so0 = DB::one("SELECT * FROM orders WHERE external_id = 'JD-0'");
OrderService::changeStatus($so0, 'confirmed');
Outbox::drain();
check('সাইট না চাইলে কিছু যায় না', $siteSent() === [] && $siteUrl() === null);
check('ভুল সইয়ে ঠিকানা বসে না', $siteReq('shop.connect', ['status_url' => 'https://shop.example.com/api/panel'], 'nope')->status === 401 && $siteUrl() === null);
$badUrls = ['http://shop.example.com/x', 'https://127.0.0.1/x', 'https://localhost/x', 'https://169.254.169.254/latest', 'https://db.internal/x', 'https://shop.example.com:8443/x', 'https://u:p@shop.example.com/x', 'https://[::1]/x'];
check('ভেতরের বা অদ্ভুত ঠিকানা নেয় না', !array_filter($badUrls, function ($u) use ($siteReq, $siteUrl) { $siteReq('shop.connect', ['status_url' => $u]); return $siteUrl() !== null; }));
$r = $siteReq('shop.connect', ['status_url' => 'https://shop.example.com/api/panel']);
check('সই মিললে চালু', $r->status === 200 && (json_decode($r->body, true)['status_sync'] ?? false) === true && $siteUrl() === 'https://shop.example.com/api/panel');
check('সেটিংসে দেখা যায়', str_contains(http('GET', '/settings', ['tab' => 'integrations'])->body, 'shop.example.com') || str_contains(http('GET', '/settings?tab=integrations')->body, 'shop.example.com'));
$siteReq('order.created', $siteOrder('JD-1'));
$so = DB::one("SELECT * FROM orders WHERE external_id = 'JD-1'");
OrderService::changeStatus($so, 'confirmed');
Outbox::drain(4.0, 100);
$sent = $siteSent();
$d = json_decode((string) ($sent[0]['body'] ?? ''), true);
check('কনফার্ম হলে যায়, সইসহ', count($sent) === 1 && $d['order'] === 'JD-1' && $d['status'] === 'confirmed' && $d['shipment'] === null && $sent[0]['headers']['X-DNJIT-Signature'] === base64_encode(hash_hmac('sha256', $sent[0]['body'], $secret, true)));
$sid1 = DB::insert('shipments', ['business_id' => $A['bid'], 'order_id' => $so['id'], 'courier' => 'steadfast', 'consignment_id' => '9911', 'tracking_code' => 'TCX1', 'status' => 'pending', 'cod_expected' => 1060, 'created_at' => now()]);
DB::update('orders', ['status' => 'booked'], ['id' => $so['id']]);
Events::orderBooked((int) $so['id']);
Outbox::drain(4.0, 100);
$sent = $siteSent();
$d = json_decode((string) end($sent)['body'], true);
check('বুকিংয়ে ট্র্যাকিং কোড যায়', $d['status'] === 'booked' && $d['shipment']['tracking_code'] === 'TCX1' && $d['shipment']['tracking_url'] === 'https://steadfast.com.bd/t/TCX1' && (float) $d['shipment']['cod'] === 1060.0);
// ওয়েবসাইট বন্ধ থাকলে পরে আবার, তখনকার অবস্থা নিয়ে
HttpClient::fake(fn() => ['status' => 503, 'body' => '']);
ShipmentService::applyStatus(DB::one('SELECT * FROM shipments WHERE id = ?', [$sid1]), 'in_transit', 'pending', 'test');
Outbox::drain(4.0, 100);
check('সাইট বন্ধ থাকলে সারিতে থাকে', (int) DB::value("SELECT COUNT(*) FROM outbox WHERE kind = 'site' AND status = 'pending'") === 1);
HttpClient::fake(fn() => ['status' => 200, 'json' => ['ok' => true]]);
ShipmentService::applyStatus(DB::one('SELECT * FROM shipments WHERE id = ?', [$sid1]), 'delivered', 'delivered', 'test');
DB::run("UPDATE outbox SET next_at = ? WHERE kind = 'site'", [now()]);
Outbox::drain(4.0, 100);
$st = array_map(fn($x) => json_decode($x['body'], true)['status'], $siteSent());
check('পরে গেলেও এখনকার অবস্থাই যায়', $st === ['delivered', 'delivered']);
$n = count($siteSent());
OrderService::changeStatus(DB::one('SELECT * FROM orders WHERE id = ?', [sampleOrder($A['bid'], '01733322211')]), 'confirmed');
Outbox::drain(4.0, 100);
check('ফোনের অর্ডার ওয়েবসাইটে যায় না', count($siteSent()) === $n);
$siteReq('shop.connect', ['status_url' => '']);
check('সাইট বন্ধ করতে বললে বন্ধ', $siteUrl() === null);
HttpClient::fake(null);
actAs($A['uid'], $A['bid']);

section('অটো কল');
actAs($A['uid'], $A['bid']);
$ab = $A['bid'];
$awaj = ['balance' => 120.5, 'voices' => [['id' => 1, 'name' => 'ask', 'status' => 'approved'], ['id' => 2, 'name' => 'thanks', 'status' => 'pending']], 'result' => null, 'order' => 200, 'n' => 500];
$awajFake = function ($m, $u, $h = [], $b = null) use (&$awaj) {
    if (!str_contains($u, 'awajdigital')) { return ['status' => 200, 'json' => ['ok' => true]]; }
    if (($h['Authorization'] ?? '') !== 'Bearer awaj-token-123456') { return ['status' => 401, 'json' => ['success' => false, 'message' => 'Unauthorized']]; }
    return match (true) {
        str_ends_with($u, '/balance') => ['json' => ['success' => true, 'balance' => $awaj['balance']]],
        str_ends_with($u, '/senders') => ['json' => ['success' => true, 'senders' => [['callingNumber' => '8809600000001', 'status' => 'inactive'], ['callingNumber' => '8809600000002', 'status' => 'active']]]],
        str_ends_with($u, '/voices') => ['json' => ['success' => true, 'voices' => $awaj['voices']]],
        str_ends_with($u, '/direct-order') => $awaj['order'] === 200 ? ['json' => ['success' => true, 'survey' => ['id' => ++$awaj['n']]]] : ['status' => $awaj['order'], 'json' => ['success' => false, 'message' => 'x']],
        default => ['json' => ['success' => true, 'isComplete' => $awaj['result'] !== null, 'numbers' => [$awaj['result'] ?? []]]],
    };
};
HttpClient::fake($awajFake);
$placed = fn() => array_values(array_filter(HttpClient::$sent, fn($x) => str_ends_with($x['url'], '/direct-order')));
$lastCall = fn() => DB::one('SELECT * FROM auto_calls ORDER BY id DESC LIMIT 1');
$web = function (string $phone, array $x = []) use ($ab) { $o = sampleOrder($ab, $phone); DB::update('orders', ['source' => 'website'] + $x, ['id' => $o]); AutoCall::onOrderCreated(DB::one('SELECT * FROM orders WHERE id = ?', [$o])); return $o; };
$st = fn(int $o) => DB::value('SELECT status FROM orders WHERE id = ?', [$o]);
$ping = function () use ($ab, &$awaj) { return http('POST', '/webhook/autocall/' . DB::value('SELECT webhook_token FROM businesses WHERE id = ?', [$ab]), [], ['Content-Type' => 'application/json'], json_encode(['survey_id' => $awaj['n'], 'results' => [['phone_number' => '01700000000', 'status' => 'answered', 'response' => '1']]])); };
$rules = ['autocall_scope' => 'web', 'autocall_delay' => '0', 'autocall_from' => '00:00', 'autocall_to' => '23:59', 'autocall_retry' => '1', 'autocall_gap' => '30', 'autocall_apply' => '1', 'autocall_on' => '1'];

$web('01711100001');
check('সেটআপ না থাকলে কল নেই', DB::value('SELECT COUNT(*) FROM auto_calls') == 0 && str_contains(http('GET', '/auto-call')->body, 'awajdigital.com'));
http('POST', '/auto-call/connect', ['awaj_api_token' => 'wrong-token-000']);
check('ভুল টোকেন নেয় না', Settings::get($ab, 'awaj_api_token', '') === '');
http('POST', '/auto-call/connect', ['awaj_api_token' => 'awaj-token-123456']);
$pg = http('GET', '/auto-call')->body;
check('যুক্ত হয়, চালু নম্বর বসে, টোকেন ঢাকা', Settings::get($ab, 'autocall_sender') === '8809600000002' && str_contains($pg, '১২০') && !str_contains($pg, 'awaj-token-123456') && DB::value("SELECT encrypted FROM settings WHERE business_id = ? AND " . DB::ident('key') . " = 'awaj_api_token'", [$ab]) == 1);
http('POST', '/auto-call/voice/question', ['name' => 'thanks']);
http('POST', '/auto-call', $rules);
check('অনুমোদন ছাড়া কণ্ঠে চালু হয় না', !AutoCall::enabled($ab));
http('POST', '/auto-call/voice/question', ['name' => 'ask']);
http('POST', '/auto-call', $rules);
check('সব ঠিক থাকলে চালু', AutoCall::enabled($ab));

HttpClient::fake($awajFake);
sampleOrder($ab, '01711100002');
AutoCall::run();
check('ফোনে নেওয়া অর্ডারে কল যায় না', $placed() === []);
$o1 = $web('01711100003');
AutoCall::run();
$body = $placed()[0]['body'] ?? [];
check('ওয়েবসাইটের অর্ডারে কল যায়', count($placed()) === 1 && $body['phone_numbers'] === ['01711100003'] && $body['sender'] === '8809600000002' && $body['question_voices'][0]['name'] === 'ask' && array_column($body['dtmf_options'], 'key') === ['1', '2'] && strlen($body['request_id']) >= 16 && strlen($body['request_id']) <= 64);
AutoCall::run();
check('একই কল দুবার যায় না', count($placed()) === 1);
$ping();
check('webhook-এর কথায় কনফার্ম হয় না, আসল ফল দেখা হয়', $st($o1) === 'new' && $lastCall()['status'] === 'calling');
$awaj['result'] = ['number' => '01711100003', 'status' => 'answered', 'duration' => 14, 'pressedKeys' => ['5', '1']];
$ping();
check('১ চাপলে কনফার্ম', $st($o1) === 'confirmed' && $lastCall()['pressed'] === '1');
$ping();
check('ভুল লিংকে webhook নেয় না', http('POST', '/webhook/autocall/' . str_repeat('x', 30), [], [], '{}')->status === 404);
$o2 = $web('01711100004');
AutoCall::run();
$awaj['result'] = ['number' => '01711100004', 'status' => 'answered', 'duration' => 9, 'pressedKeys' => ['2']];
$ping();
check('২ চাপলে বাতিল', $st($o2) === 'cancelled');
$o3 = $web('01711100005');
AutoCall::run();
$awaj['result'] = ['number' => '01711100005', 'status' => 'not_answered', 'duration' => null, 'pressedKeys' => []];
$ping();
$c = $lastCall();
check('না ধরলে ৩০ মিনিট পরে আবার', $c['status'] === 'queued' && (int) $c['attempt'] === 2 && abs(strtotime($c['due_at']) - time() - 1800) < 100 && $st($o3) === 'new');
DB::update('auto_calls', ['due_at' => now()], ['id' => $c['id']]);
AutoCall::run();
$ping();
check('ঠিক করা সংখ্যার বেশি নয়', (int) DB::value('SELECT COUNT(*) FROM auto_calls WHERE order_id = ?', [$o3]) === 2 && $lastCall()['status'] === 'no_answer');
check('তালিকায় আর অর্ডারে ফল দেখা যায়', str_contains(http('GET', '/orders')->body, 'ধরেননি') && str_contains(http('GET', "/orders/$o3")->body, "orders/$o3/call"));
$o4 = $web('01711100006');
OrderService::changeStatus(DB::one('SELECT * FROM orders WHERE id = ?', [$o4]), 'confirmed');
$n = count($placed());
AutoCall::run();
check('হাতে কনফার্ম হয়ে গেলে কল যায় না', count($placed()) === $n && $lastCall()['status'] === 'skipped');
$o5 = $web('01711100007', ['adv_status' => 'pending', 'adv_amount' => 100]);
AutoCall::run();
$awaj['result'] = ['number' => '01711100007', 'status' => 'answered', 'duration' => 9, 'pressedKeys' => ['1']];
$ping();
check('অগ্রিম যাচাই বাকি থাকলে নিজে কনফার্ম নয়', $st($o5) === 'new' && $lastCall()['pressed'] === '1');
$awaj['order'] = 503;
$web('01711100008');
AutoCall::run();
$c = $lastCall();
check('সাময়িক সমস্যায় একই আইডিতে আবার', $c['status'] === 'queued' && strtotime($c['due_at']) > time() + 200);
$awaj['order'] = 402;
DB::update('auto_calls', ['due_at' => now()], ['id' => $c['id']]);
AutoCall::run();
check('ব্যালেন্স না থাকলে জানায়', $lastCall()['status'] === 'failed' && str_contains($lastCall()['error'], 'ব্যালেন্স') && $lastCall()['request_id'] === $c['request_id']);
$awaj['order'] = 200;
Settings::set($ab, 'autocall_from', '10:00');
Settings::set($ab, 'autocall_to', '20:00');
check('রাতের অর্ডারে পরদিন সকালে', AutoCall::slot($ab, strtotime('2026-12-28 22:15')) === strtotime('2026-12-29 10:00') && AutoCall::slot($ab, strtotime('2026-12-28 03:00')) === strtotime('2026-12-28 10:00') && AutoCall::slot($ab, strtotime('2026-12-28 15:00')) === strtotime('2026-12-28 15:00'));
$awaj['result'] = null;
http('POST', '/auto-call/test', ['phone' => '01711100009']);
check('টেস্ট কল যেকোনো সময় যায়', $lastCall()['kind'] === 'test' && $lastCall()['status'] === 'calling');
http('POST', "/orders/$o3/call");
check('অর্ডার থেকে হাতে কল', $lastCall()['kind'] === 'manual' && (int) $lastCall()['order_id'] === $o3);
actAs($B['uid'] ?? $A['uid'], $B['bid'] ?? $A['bid']);
if (isset($B['bid'])) { $n = count($placed()); http('POST', "/orders/$o3/call"); check('অন্য দোকানের অর্ডারে কল দেওয়া যায় না', count($placed()) === $n); }
actAs($A['uid'], $A['bid']);
Settings::set($ab, 'autocall_on', '0');
HttpClient::fake(null);

section('এক ক্লিকে WhatsApp ও SMS');
actAs($A['uid'], $A['bid']);
$mo = sampleOrder($A['bid'], '01711200001');
DB::update('orders', ['recipient_name' => 'করিম www.spam.com'], ['id' => $mo]);
$mm = fn() => OrderMessage::forOrders($A['bid'], 'টেস্ট শপ', [DB::one('SELECT * FROM orders WHERE id = ?', [$mo])])[$mo];
$wa = rawurldecode($mm()['wa']);
check('নতুন অর্ডারে যাচাইয়ের লেখা, পণ্য আর টাকাসহ', str_starts_with($wa, 'https://wa.me/8801711200001?text=') && str_contains($wa, 'থ্রি-পিস × ২') && str_contains($wa, '২,১০০ টাকা') && str_contains($wa, 'মিরপুর') && !str_contains($wa, '{'));
check('গ্রাহকের নামে লিংক থাকলে অকেজো', !str_contains($wa, 'spam.com'));
check('অবস্থা অনুযায়ী লেখা বাছাই', array_map(fn($x) => OrderMessage::pick(...$x), [['new', 'no_answer'], ['confirmed'], ['in_transit'], ['delivered'], ['cancelled']]) === ['nocall', 'confirmed', 'booked', 'delivered', 'blank']);
$bk = OrderMessage::fill(OrderMessage::TEMPLATES['booked'][1], ['{tracking}' => ''] + $mm()['vars']);
check('ট্র্যাকিং না থাকলে লাইনটা বাদ, পণ্যের তালিকা থাকে', !str_contains($bk, 'ট্র্যাকিং') && str_contains($bk, 'টাকা') && str_contains($wa, 'অর্ডার পেয়েছি:'));
$lp = http('GET', '/orders')->body;
check('তালিকায় আর অর্ডারে বোতাম', str_contains($lp, 'data-msg-direct') && str_contains($lp, 'id="msgBox"') && str_contains(http('GET', "/orders/$mo")->body, 'data-msg-open'));
$mj = fn(array $p, ?int $id = null) => http('POST', '/orders/' . ($id ?? $mo) . '/message', $p, ['Accept' => 'application/json']);
check('WhatsApp করলে মনে রাখে', $mj(['how' => 'whatsapp', 'text' => 'হ্যালো'])->status === 200 && $mm()['last']['status'] === 'whatsapp' && str_contains(http('GET', "/orders/$mo")->body, 'হ্যালো'));
check('কল বোতাম আছে, চাপলে মনে রাখে', str_contains($lp, 'tel:01711200001') && $mj(['how' => 'call'])->status === 200 && $mm()['last']['status'] === 'call' && str_contains(http('GET', "/orders/$mo")->body, 'ফোন কল'));
Settings::set($A['bid'], 'sms_enabled', '0');
check('SMS বন্ধ থাকলে জানায়', $mj(['how' => 'sms', 'text' => 'x'])->status === 422);
Settings::set($A['bid'], 'sms_enabled', '1');
Settings::set($A['bid'], 'sms_url', 'https://sms.example.com/?to={to}&m={message}');
HttpClient::fake(fn() => ['status' => 200, 'body' => 'ok']);
check('গেটওয়ে দিয়ে SMS যায়', $mj(['how' => 'sms', 'text' => 'পার্সেল আসছে'])->status === 200 && str_contains(HttpClient::$sent[0]['url'], 'to=8801711200001') && $mm()['last']['status'] === 'sent');
HttpClient::fake(null);
Settings::set($A['bid'], 'sms_enabled', '0');
$theirs = sampleOrder($B['bid'], '01711200002');
check('অন্য দোকানের অর্ডারে নয়', $mj(['how' => 'whatsapp', 'text' => 'x'], $theirs)->status === 404);
http('POST', '/settings/messages', ['msg_tpl_confirm' => 'সালাম {name}', 'msg_tpl_blank' => OrderMessage::TEMPLATES['blank'][1]]);
check('লেখা বদলানো যায়', str_contains(rawurldecode($mm()['wa']), 'সালাম করিম') && Settings::get($A['bid'], 'msg_tpl_blank', '') === '');
http('POST', '/settings/messages', ['msg_tpl_confirm' => '']);
check('খালি করলে আগেরটা ফেরে', str_contains(rawurldecode($mm()['wa']), 'অর্ডার পেয়েছি'));

section('WhatsApp ইনবক্স');
actAs($A['uid'], $A['bid']);
$wb = $A['bid'];
foreach (['wa_token', 'wa_app_secret', 'messenger_app_secret'] as $k) { Settings::set($wb, $k, null); }
$wtok = 'EAAW' . str_repeat('k', 60); $wsec = str_repeat('cd34', 8);
$wg = ['live' => false, 'send' => 200, 'n' => 0, 'mime' => 'image/jpeg', 'url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1'];
HttpClient::fake(function ($m, $u, $h = [], $b = null) use (&$wg, $wtok) {
    if (($h['Authorization'] ?? '') !== "Bearer $wtok") { return ['status' => 401, 'json' => ['error' => ['code' => 190, 'message' => 'bad token']]]; }
    return match (true) {
        str_contains($u, '/phone_numbers') => ['json' => ['data' => [['id' => '5550001', 'display_phone_number' => '+880 1750-000001', 'verified_name' => 'DNJ', 'platform_type' => $wg['live'] ? 'CLOUD_API' : 'NOT_APPLICABLE']]]],
        str_ends_with($u, '/register') => ($b['pin'] ?? '') === '123456' ? ['json' => ['success' => true]] : ['status' => 400, 'json' => ['error' => ['code' => 133005]]],
        str_contains($u, '/subscribed_apps') => ['json' => ['success' => true]],
        str_ends_with($u, '/5550001/media') => ['json' => ['id' => 'MEDIAUP']],
        str_ends_with($u, '/5550001/messages') => ($b['status'] ?? '') === 'read' ? ['json' => ['success' => true]] : ($wg['send'] === 200 ? ['json' => ['messages' => [['id' => 'wamid.OUT' . ++$wg['n']]]]] : ['status' => 400, 'json' => ['error' => ['code' => $wg['send'], 'message' => 'x']]]),
        str_starts_with($u, 'https://lookaside') => ['body' => 'BINARY'],
        default => ['json' => ['url' => $wg['url'], 'mime_type' => $wg['mime'], 'file_size' => 6]],
    };
});
check('যুক্ত না থাকলে পথ দেখায়', str_contains(http('GET', '/inbox')->body, 'inbox/setup') && http('GET', '/inbox/setup')->status === 200);
$cin = ['wa_waba_id' => '9990001112', 'wa_token' => $wtok, 'wa_app_secret' => $wsec];
http('POST', '/inbox/setup', $cin);
check('নতুন নম্বরে PIN ছাড়া চালু হয় না', !App\Services\WhatsApp::connected($wb));
http('POST', '/inbox/setup', $cin + ['pin' => '000000']);
check('ভুল PIN-এ চালু হয় না', !App\Services\WhatsApp::connected($wb));
HttpClient::$sent = [];
http('POST', '/inbox/setup', ['pin' => '123456'] + $cin);
$ov = array_values(array_filter(HttpClient::$sent, fn($x) => is_array($x['body']) && isset($x['body']['override_callback_uri'])));
check('PIN দিলে যুক্ত, মেসেজ এই দোকানের ঠিকানায়', App\Services\WhatsApp::connected($wb) && str_contains($ov[0]['body']['override_callback_uri'] ?? '', '/webhook/whatsapp/') && Settings::get($wb, 'wa_phone_id') === '5550001');
check('টোকেন আর সিক্রেট এনক্রিপ্ট, পাতায় ঢাকা, PIN জমা হয় না', (int) DB::value("SELECT COUNT(*) FROM settings WHERE business_id = ? AND " . DB::ident('key') . " IN ('wa_token','wa_app_secret') AND encrypted = 1", [$wb]) === 2 && !str_contains(http('GET', '/inbox/setup')->body, $wtok) && !DB::value("SELECT id FROM settings WHERE value = '123456'"));
$whook = '/webhook/whatsapp/' . DB::value('SELECT webhook_token FROM businesses WHERE id = ?', [$wb]);
check('Meta-র যাচাই', http('GET', $whook . '?hub_mode=subscribe&hub_verify_token=' . App\Services\Messenger::verifyToken($wb) . '&hub_challenge=W9')->body === 'W9' && http('GET', $whook . '?hub_mode=subscribe&hub_verify_token=no&hub_challenge=W9')->status === 403);
$wev = function (array $value, ?string $sec = null, string $pid = '5550001') use ($whook, $wsec) {
    $raw = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '9990001112', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $pid]] + $value]]]]], JSON_UNESCAPED_UNICODE);
    return http('POST', $whook, [], ['Content-Type' => 'application/json', 'X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', $raw, $sec ?? $wsec)], $raw);
};
$wmsg = fn(string $id, array $m, string $from = '8801711300001') => ['contacts' => [['profile' => ['name' => 'রিনা'], 'wa_id' => $from]], 'messages' => [['id' => $id, 'from' => $from, 'timestamp' => (string) time()] + $m]];
$txt = fn(string $t) => ['type' => 'text', 'text' => ['body' => $t]];
check('ভুল সইয়ে নেয় না', $wev($wmsg('w0', $txt('x')), 'wrong')->status === 403 && (int) DB::value('SELECT COUNT(*) FROM wa_messages') === 0);
$wev($wmsg('w1', $txt("নাম: রিনা বেগম\n01711300001\nঠিকানা: বাসা ৫, রোড ২, ধানমন্ডি, ঢাকা")));
$wev($wmsg('w1', $txt('আবার')));
$wev($wmsg('w9', $txt('অন্য নম্বর')), null, '777');
$wc = DB::one('SELECT * FROM wa_chats WHERE business_id = ?', [$wb]);
check('মেসেজ একবারই ঢোকে, নাম আর নম্বরসহ', (int) DB::value('SELECT COUNT(*) FROM wa_messages') === 1 && $wc['name'] === 'রিনা' && $wc['phone'] === '01711300001' && (int) $wc['unread'] === 1);
$wev($wmsg('w2', $txt('<script>alert(1)</script> https://a.com/x"onclick="y')));
check('মেনুতে না পড়া সংখ্যা', App\Services\WhatsApp::unread($wb) === 1 && str_contains(http('GET', '/')->body, 'WhatsApp ইনবক্স'));
HttpClient::$sent = [];
$tp = http('GET', '/inbox/' . $wc['id'])->body;
check('চ্যাট খোলে, গ্রাহকের লেখা নিরাপদ, পড়া হয়েছে যায়', str_contains($tp, 'রিনা বেগম') && !str_contains($tp, '<script>alert(1)') && !str_contains($tp, 'x"onclick') && App\Services\WhatsApp::unread($wb) === 0 && (HttpClient::$sent[0]['body']['message_id'] ?? '') === 'w2');
$wj = fn(string $p, array $d = [], ?int $id = null) => http('POST', '/inbox/' . ($id ?? $wc['id']) . $p, $d, ['Accept' => 'application/json']);
$r = $wj('/send', ['text' => 'জি, আছে', 'after' => '0']);
$wb1 = end(HttpClient::$sent)['body'];
check('উত্তর যায়', $r->status === 200 && $wb1['to'] === '8801711300001' && $wb1['text']['body'] === 'জি, আছে' && str_contains((string) json_decode($r->body, true)['html'], 'জি, আছে'));
$wev(['statuses' => [['id' => 'wamid.OUT1', 'status' => 'read']]]);
$wev(['statuses' => [['id' => 'wamid.OUT1', 'status' => 'delivered']]]);
check('পড়েছেন দেখায়, উল্টো খবরে বদলায় না', DB::value("SELECT status FROM wa_messages WHERE mid = 'wamid.OUT1'") === 'read');
$wg['send'] = 190;
check('Meta না নিলে কারণ জানায়', $wj('/send', ['text' => 'x'])->status === 422 && !DB::value("SELECT id FROM wa_messages WHERE text = 'x'"));
$wg['send'] = 200;
$jpg = tempnam(sys_get_temp_dir(), 'wa'); file_put_contents($jpg, base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAAA//EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AN//Z'));
App\Services\WhatsApp::sendImage($wb, DB::one('SELECT * FROM wa_chats WHERE id = ?', [$wc['id']]), ['tmp_name' => $jpg, 'name' => 'a.jpg', 'size' => filesize($jpg), 'error' => 0], 'লাল রং', null);
check('ছবি পাঠানো যায়', (end(HttpClient::$sent)['body']['image'] ?? []) === ['id' => 'MEDIAUP', 'caption' => 'লাল রং']);
$wev($wmsg('w3', ['type' => 'image', 'image' => ['id' => 'IMG1', 'mime_type' => 'image/jpeg']]));
$im = (int) DB::value("SELECT id FROM wa_messages WHERE mid = 'w3'");
$mr = http('GET', "/inbox/media/$im");
check('গ্রাহকের ছবি দেখা যায়', $mr->body === 'BINARY' && $mr->headers['Content-Type'] === 'image/jpeg');
$wg['mime'] = 'text/html';
$mr = http('GET', "/inbox/media/$im");
check('অচেনা ফাইল শুধু ডাউনলোড হয়', $mr->headers['Content-Type'] === 'application/octet-stream' && str_starts_with($mr->headers['Content-Disposition'], 'attachment'));
$wg['url'] = 'https://evil.example.com/x';
check('Meta-র বাইরে টোকেন যায় না', http('GET', "/inbox/media/$im")->status === 404 && !array_filter(HttpClient::$sent, fn($x) => str_contains($x['url'], 'evil')));
$pj = json_decode(http('GET', '/inbox/poll?chat=' . $wc['id'] . '&after=' . ($im - 1))->body, true);
check('নতুন মেসেজ নিজে থেকে আসে', $pj['last'] === $im && str_contains($pj['html'], "inbox/media/$im"));
$wev(['contacts' => [['profile' => ['name' => 'গোপন'], 'user_id' => 'BD.1234567890']], 'messages' => [['id' => 'w5', 'from_user_id' => 'BD.1234567890', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'হাই']]]]);
$hc = DB::one("SELECT * FROM wa_chats WHERE contact = 'BD.1234567890'");
$wj('/send', ['text' => 'হ্যালো'], (int) $hc['id']);
check('নম্বর লুকানো গ্রাহককেও উত্তর', $hc['phone'] === null && (end(HttpClient::$sent)['body']['recipient'] ?? '') === 'BD.1234567890');
$or = $wj('/order');
check('চ্যাট থেকে অর্ডার', str_contains($or->headers['Location'] ?? '', '/orders/create') && str_contains($of = http('GET', '/orders/create')->body, '01711300001') && str_contains($of, 'ধানমন্ডি'));
check('খোঁজা', str_contains(http('GET', '/inbox?q=01711300001')->body, 'রিনা') && !str_contains(http('GET', '/inbox?q=01799999999')->body, 'রিনা'));
DB::update('wa_chats', ['last_in_at' => date('Y-m-d H:i:s', time() - 90000)], ['id' => $wc['id']]);
$n = count(HttpClient::$sent);
check('২৪ ঘণ্টার পরে পাঠায় না', $wj('/send', ['text' => 'late'])->status === 422 && count(HttpClient::$sent) === $n);
actAs($B['uid'], $B['bid']);
check('অন্য দোকানের চ্যাট দেখা যায় না', http('GET', '/inbox/' . $wc['id'])->status === 404 && http('GET', "/inbox/media/$im")->status === 404 && $wj('/send', ['text' => 'x'])->status === 404);
actAs($A['uid'], $A['bid']);
http('POST', '/inbox/setup', ['forget' => '1']);
check('নম্বর সরালে বন্ধ, পুরোনো মেসেজ থাকে', !App\Services\WhatsApp::connected($wb) && str_contains(http('GET', '/inbox')->body, 'রিনা'));
HttpClient::fake(null);

section('ফেসবুক অ্যাড খরচ');
actAs($A['uid'], $A['bid']);
$fa = $A['bid']; $ftok = 'EAAF' . str_repeat('q', 60);
$yd = date('Y-m-d', time() - 86400); $td = today();
$fbg = ['spend' => [$yd => '10.50', $td => '4.00'], 'fail' => false, 'list' => [['account_id' => '111', 'name' => 'Own', 'currency' => 'USD', 'timezone_name' => 'Asia/Dhaka'], ['account_id' => '222', 'name' => 'Other', 'currency' => 'USD', 'timezone_name' => 'America/New_York'], ['account_id' => '333', 'name' => 'Rupee', 'currency' => 'INR', 'timezone_name' => 'Asia/Kolkata']]];
HttpClient::fake(function ($m, $u, $h = [], $b = null) use (&$fbg, $ftok) {
    if (($h['Authorization'] ?? '') !== "Bearer $ftok" || $fbg['fail']) { return ['status' => 400, 'json' => ['error' => ['code' => 190, 'message' => 'expired']]]; }
    if (str_contains($u, '/me/adaccounts')) { return ['json' => ['data' => $fbg['list']]]; }
    return ['json' => ['data' => array_map(fn($d, $s) => ['date_start' => $d, 'spend' => $s], array_keys($fbg['spend']), $fbg['spend'])]];
});
$metaRows = fn() => DB::all("SELECT * FROM ad_spends WHERE business_id = ? AND source = 'meta' ORDER BY spent_on", [$fa]);
http('POST', '/accounting/facebook', ['fbads_token' => 'EAAF' . str_repeat('z', 60)]);
check('ভুল টোকেন নেয় না', Settings::get($fa, 'fbads_token', '') === '');
http('POST', '/accounting/facebook', ['fbads_token' => $ftok]);
$fp = http('GET', '/accounting?tab=facebook')->body;
check('টোকেন ঠিক হলে অ্যাকাউন্ট বাছাই আসে, টোকেন ঢাকা', str_contains($fp, 'value="222"') && !str_contains($fp, $ftok) && !FacebookAds::connected($fa) && str_contains($fp, 'America/New_York'));
http('POST', '/accounting/facebook', ['accounts' => ['333']]);
check('ডলার বা টাকা ছাড়া নেয় না', !FacebookAds::connected($fa));
$rate = AccountingService::currentRate($fa); $fee = 1 + AccountingService::feePercent($fa) / 100;
http('POST', '/accounting/facebook', ['accounts' => ['111']]);
$mr = $metaRows();
check('খরচ দিন ধরে আসে, ডলার রেটে টাকা হয়', count($mr) === 2 && $mr[0]['spent_on'] === $yd && (float) $mr[0]['amount'] === 10.5 && abs((float) $mr[0]['amount_bdt'] - round(10.5 * $rate * $fee, 2)) < 0.01);
$fbg['spend'] = [$yd => '11.25', $td => '6.00'];
FacebookAds::sync($fa);
check('আবার আনলে বদলায়, দুবার হয় না', count($metaRows()) === 2 && (float) $metaRows()[0]['amount'] === 11.25);
$fo = sampleOrder($fa, '01711400001', 1500);
$ad = App\Services\ProfitService::adsDaily($fa, $yd, $td);
$t0 = $ad['rows'][0];
check('প্রতিদিনের টেবিল: ডলার, অর্ডার, বিক্রি', $t0['date'] === $td && $t0['usd'] === 6.0 && $t0['orders'] >= 1 && $t0['value'] >= 3100 && abs($t0['roas'] - round($t0['value'] / $t0['ads'], 2)) < 0.01 && abs($ad['total']['usd'] - 17.25) < 0.001 && abs($t0['left'] - ($t0['goods'] - $t0['cost'] - $t0['ads'])) < 0.01);
check('লাভ-ক্ষতির পাতায় দেখা যায়', str_contains($rp = http('GET', '/reports/profit')->body, '$৬.০০') && str_contains($rp, 'প্রতিদিনের অ্যাড খরচ আর বিক্রি'));
AccountingService::addSpend($fa, $td, 'facebook', 3, 'USD');
check('হাতে লেখা খরচের সাথে মিললে জানায়', FacebookAds::overlapDays($fa) === 1 && !str_contains(http('GET', '/accounting?tab=ads')->body, 'ad-spends/' . $mr[1]['id'] . '/delete'));
unset($fbg['spend'][$yd]);
FacebookAds::sync($fa);
check('Meta শূন্য করলে সারি সরে', count($metaRows()) === 1);
HttpClient::$sent = [];
$r1 = FacebookAds::runDue();
Settings::set($fa, 'fbads_synced_at', date('Y-m-d H:i:s', time() - 7200));
check('ঘণ্টায় একবার নিজে আনে', $r1 === 0 && FacebookAds::runDue() === 1);
$fbg['fail'] = true;
FacebookAds::sync($fa);
check('টোকেন নষ্ট হলে জানায়, আগের খরচ থাকে', str_contains((string) Settings::get($fa, 'fbads_error'), 'টোকেনের মেয়াদ') && count($metaRows()) === 1 && str_contains(http('GET', '/reports/profit')->body, 'টোকেনের মেয়াদ'));
$fbg['fail'] = false;
http('POST', '/accounting/facebook', ['accounts' => ['222']]);
check('অ্যাকাউন্ট বদলালে আগেরটার খরচ সরে', $metaRows() !== [] && !array_filter($metaRows(), fn($r) => str_starts_with($r['ref'], '111:')));
// একই মালিকের অন্য দোকান
$fd = DB::insert('businesses', ['name' => 'Second Shop', 'status' => 'active', 'webhook_token' => bin2hex(random_bytes(16)), 'created_at' => now()]);
DB::insert('business_user', ['business_id' => $fd, 'user_id' => $A['uid'], 'role' => 'manager']);
actAs($A['uid'], $fd);
http('POST', '/accounting/facebook', ['from_shop' => (string) $fa]);
DB::run("UPDATE business_user SET role = 'owner' WHERE business_id = ?", [$fd]);
App\Core\Auth::refresh();
$dp = http('GET', '/accounting?tab=facebook')->body;
http('POST', '/accounting/facebook', ['from_shop' => (string) $fa]);
$dp2 = http('GET', '/accounting?tab=facebook')->body;
check('নিজের অন্য দোকানের টোকেন নেওয়া যায়, অ্যাকাউন্ট নিজে বাছাই হয় না', str_contains($dp, 'name="from_shop" value="' . $fa . '"') && !str_contains($dp, $ftok) && Settings::get($fd, 'fbads_token') === $ftok && FacebookAds::accounts($fd) === [] && str_contains($dp2, 'দোকানে যুক্ত আছে'));
actAs($B['uid'], $B['bid']);
http('POST', '/accounting/facebook', ['from_shop' => (string) $fa]);
check('অন্যের দোকানের টোকেন নেওয়া যায় না', Settings::get($B['bid'], 'fbads_token', '') === '' && !str_contains(http('GET', '/accounting?tab=facebook')->body, 'from_shop'));
DB::run('DELETE FROM business_user WHERE business_id = ?', [$fd]);
Settings::set($fd, 'fbads_token', null);
actAs($A['uid'], $A['bid']);
http('POST', '/accounting/facebook', ['forget' => '1']);
check('সরালে বন্ধ', !FacebookAds::connected($fa));
DB::run('DELETE FROM ad_spends WHERE business_id = ? AND spent_on >= ?', [$fa, $yd]);
HttpClient::fake(null);

section('এখন যা করবেন');
$D = makeBusiness('Todo', '01811222333'); $db = $D['bid'];
actAs($D['uid'], $db);
$todoOf = fn() => Todo::forShop($db, 'Todo Shop', fn($p) => Auth::can($p));
$home = http('GET', '/')->body;
check('কাজ না থাকলে "কিছু করার নেই"', $todoOf()['tasks'] === [] && str_contains($home, 'এখন আপনার কিছু করার নেই') && !str_contains($home, 'এখন যা করবেন'));
$tp = DB::insert('products', ['business_id' => $db, 'name' => 'শাড়ি', 'sale_price' => 1000, 'stock' => 0, 'low_stock_alert' => 1, 'is_active' => 1, 'created_at' => now()]);
$o1 = sampleOrder($db, '01711500001', 1000, $tp); $o2 = sampleOrder($db, '01711500002', 500, $tp);
check('স্টক কখনো বসানো না হলে তাড়া দেয় না', !isset($todoOf()['tasks']['stock']));
StockService::move($db, $tp, 3, 'opening');
$tt = $todoOf();
check('নতুন অর্ডার, টাকা, স্টকে ঘাটতি', $tt['tasks']['confirm']['count'] === 2 && $tt['tasks']['confirm']['money'] === 3200.0 && $tt['stuck'] === 3200.0 && $tt['tasks']['stock']['rows'][0]['short'] === 1 && $tt['tasks']['stock']['money'] === 3000.0 && (int) $tt['tasks']['confirm']['rows'][0]['id'] === $o1);
$home = http('GET', '/')->body;
check('ড্যাশবোর্ডে সরাসরি বোতাম', str_contains($home, 'এখন যা করবেন') && str_contains($home, 'tel:01711500001') && str_contains($home, "/orders/$o1/status") && str_contains($home, "/products/$tp/stock") && str_contains($home, 'id="msgBox"'));
http('POST', "/orders/$o1/message", ['how' => 'call']);
check('কল করা অর্ডার নিচে নামে', (int) $todoOf()['tasks']['confirm']['rows'][0]['id'] === $o2);
$r = http('POST', "/products/$tp/stock", ['qty' => '10', 'reason' => 'purchase', 'from' => 'todo']);
check('স্টক যোগ করলে কাজ সরে, ড্যাশবোর্ডেই থাকে', !isset($todoOf()['tasks']['stock']) && preg_match('#test\.local/?$#', (string) ($r->headers['Location'] ?? '')) === 1);
http('POST', "/orders/$o1/status", ['status' => 'confirmed', 'from' => 'todo']);
$tt = $todoOf();
check('কনফার্ম করলে কুরিয়ারের কাজ হয়', $tt['tasks']['ship']['count'] === 1 && $tt['tasks']['confirm']['count'] === 1 && $tt['done']['confirmed'] === 1 && array_keys($tt['tasks']) === ['confirm', 'ship']);
http('POST', "/orders/$o2/status", ['status' => 'hold', 'from' => 'todo']);
check('"ধরেনি" চাপলে আজ আর মনে করায় না', !isset($todoOf()['tasks']['hold']) && !isset($todoOf()['tasks']['confirm']));
DB::update('orders', ['updated_at' => date('Y-m-d H:i:s', time() - 90000)], ['id' => $o2]);
check('পরদিন আবার কল করতে বলে', $todoOf()['tasks']['hold']['count'] === 1);
http('POST', "/orders/$o2/message", ['how' => 'call']);
check('কল হলে আবার সরে', !isset($todoOf()['tasks']['hold']));
DB::update('orders', ['status' => 'new', 'created_at' => date('Y-m-d H:i:s', time() - 5 * 86400)], ['id' => $o2]);
$tt = $todoOf();
check('পুরোনো "নতুন" অর্ডার আলাদা, আটকে থাকা টাকায় নয়', $tt['tasks']['old']['count'] === 1 && !isset($tt['tasks']['confirm']) && $tt['stuck'] === 2100.0);
DB::update('orders', ['status' => 'booked'], ['id' => $o1]);
$sh1 = DB::insert('shipments', ['business_id' => $db, 'order_id' => $o1, 'courier' => 'steadfast', 'consignment_id' => '9', 'status' => 'in_transit', 'cod_expected' => 2100, 'charge' => 100, 'booked_at' => date('Y-m-d H:i:s', time() - 6 * 86400), 'created_at' => now()]);
check('৫ দিনেও না পৌঁছালে খোঁজ নিতে বলে', !isset($todoOf()['tasks']['parcel']) && DB::run('DELETE FROM sms_logs WHERE order_id = ?', [$o1]) && $todoOf()['tasks']['parcel']['money'] === 2100.0);
DB::update('orders', ['status' => 'delivered'], ['id' => $o1]);
DB::update('shipments', ['status' => 'delivered', 'delivered_at' => date('Y-m-d H:i:s', time() - 9 * 86400)], ['id' => $sh1]);
check('বকেয়া COD', $todoOf()['tasks']['cod']['money'] === 2000.0);
DB::run("UPDATE business_user SET role = 'packer' WHERE business_id = ?", [$db]); Auth::refresh();
$home = http('GET', '/')->body;
check('অনুমতি না থাকলে সেই কাজ দেখায় না', $todoOf()['tasks'] === [] && !str_contains($home, 'id="msgBox"'));
DB::run("UPDATE business_user SET role = 'owner' WHERE business_id = ?", [$db]);
actAs($B['uid'], $B['bid']);
http('POST', "/orders/$o2/status", ['status' => 'confirmed', 'from' => 'todo']);
check('অন্য দোকান এই বোতাম চাপতে পারে না', DB::value('SELECT status FROM orders WHERE id = ?', [$o2]) === 'new');
actAs($A['uid'], $A['bid']);

section('অর্ডারের পাতা থেকে বুকিং');
actAs($A['uid'], $A['bid']);
$bk = 7000;
HttpClient::fake(function ($m, $u, $h = [], $b = null) use (&$bk) {
    if (str_ends_with($u, '/create_order')) { return ['json' => ['status' => 200, 'consignment' => ['consignment_id' => ++$bk, 'tracking_code' => "T$bk", 'status' => 'in_review']]]; }
    if (str_ends_with($u, '/bulk-order/extended')) { return ['json' => ['data' => array_map(function ($o) use (&$bk) { return ['invoice' => $o['invoice'], 'status' => 'success', 'consignment_id' => ++$bk, 'tracking_code' => "T$bk"]; }, $b)]]; }
    return ['json' => ['ok' => true]];
});
$q1 = sampleOrder($A['bid'], '01711600001', 650);
$pg = http('GET', "/orders/$q1")->body;
check('নতুন অর্ডারের পাতাতেই বুকিংয়ের বোতাম', str_contains($pg, '/courier/book') && str_contains($pg, 'কনফার্ম করে কুরিয়ারে বুক করুন') && str_contains($pg, 'name="confirm" value="1"'));
$r = http('POST', '/courier/book', ['ids' => [$q1], 'courier' => 'steadfast', 'confirm' => '1', 'from' => 'order']);
$qo = DB::one('SELECT * FROM orders WHERE id = ?', [$q1]);
check('এক ধাপে কনফার্ম ও বুক, একই পাতায় ফেরে', $qo['status'] === 'booked' && $qo['confirmed_at'] && (int) DB::value('SELECT COUNT(*) FROM shipments WHERE order_id = ?', [$q1]) === 1 && str_ends_with((string) $r->headers['Location'], "/orders/$q1"));
check('দুটো SMS যায় না', !DB::value("SELECT id FROM sms_logs WHERE order_id = ? AND message LIKE '%কনফার্ম হয়েছে%'", [$q1]));
http('POST', '/courier/book', ['ids' => [$q1], 'courier' => 'steadfast', 'confirm' => '1', 'from' => 'order']);
check('আবার চাপলে দ্বিতীয় পার্সেল হয় না', (int) DB::value('SELECT COUNT(*) FROM shipments WHERE order_id = ?', [$q1]) === 1);
$q2 = sampleOrder($A['bid'], '01711600002'); $q3 = sampleOrder($A['bid'], '01711600003'); $q4 = sampleOrder($A['bid'], '01711600004');
DB::run('UPDATE customers SET is_blocked = 1 WHERE id = (SELECT customer_id FROM orders WHERE id = ?)', [$q4]);
check('তালিকাতেও বোতাম', str_contains(http('GET', '/orders')->body, 'formaction="http://test.local/courier/book"'));
http('POST', '/courier/book', ['ids' => [$q2, $q3, $q4], 'courier' => 'steadfast', 'confirm' => '1', 'from' => 'orders']);
$qs = fn($i) => DB::value('SELECT status FROM orders WHERE id = ?', [$i]);
check('একসাথে কয়েকটা, ব্লক করা গ্রাহক বাদ', $qs($q2) === 'booked' && $qs($q3) === 'booked' && $qs($q4) === 'new');
check('ব্লক করা গ্রাহকের পাতায় বোতাম নেই', !str_contains(http('GET', "/orders/$q4")->body, 'কনফার্ম করে কুরিয়ারে'));
$q5 = sampleOrder($A['bid'], '01711600005');
http('POST', '/courier/book', ['ids' => [$q5], 'courier' => 'steadfast']);
check('confirm না দিলে আগের মতোই নতুন অর্ডার বুক হয় না', $qs($q5) === 'new');
HttpClient::fake(fn() => ['status' => 400, 'json' => ['message' => 'Invalid']]);
http('POST', '/courier/book', ['ids' => [$q5], 'courier' => 'steadfast', 'confirm' => '1', 'from' => 'order']);
check('কুরিয়ার না নিলে কনফার্ম থাকে, হারায় না', $qs($q5) === 'confirmed');
actAs($B['uid'], $B['bid']);
$q6 = sampleOrder($A['bid'], '01711600006');
http('POST', '/courier/book', ['ids' => [$q6], 'courier' => 'steadfast', 'confirm' => '1']);
check('অন্য দোকান বুক করতে পারে না', $qs($q6) === 'new');
actAs($A['uid'], $A['bid']);
HttpClient::fake(null);

section('ফোনের নোটিফিকেশন');
// নকল ফোন: নিজের চাবি দিয়ে বার্তা খোলে
$mkPhone = function (string $n) {
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'private_key_bits' => 2048, 'config' => BASE_PATH . '/app/Data/openssl.cnf']); $ec = openssl_pkey_get_details($k)['ec'];
    $pub = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT); $auth = random_bytes(16);
    return ['k' => $k, 'pub' => $pub, 'auth' => $auth, 'form' => ['endpoint' => "https://fcm.googleapis.com/fcm/send/$n", 'p256dh' => WebPush::b64($pub), 'auth' => WebPush::b64($auth)]];
};
$openMsg = function (array $ph, string $body): ?array {
    $as = substr($body, 21, 65);
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $as), 64, "\n") . "-----END PUBLIC KEY-----\n";
    $ikm = hash_hkdf('sha256', openssl_pkey_derive(openssl_pkey_get_public($pem), $ph['k']), 32, "WebPush: info\0" . $ph['pub'] . $as, $ph['auth']);
    $salt = substr($body, 0, 16);
    $p = openssl_decrypt(substr($body, 86, -16), 'aes-128-gcm', hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt), OPENSSL_RAW_DATA, hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt), substr($body, -16));
    return $p === false ? null : json_decode(rtrim($p, "\x02"), true);
};
$pushes = fn() => array_values(array_filter(HttpClient::$sent, fn($x) => str_contains($x['url'], 'fcm.googleapis.com')));
$gone = false;
HttpClient::fake(function ($m, $u) use (&$gone) { return ['status' => str_contains($u, 'fcm') ? ($gone ? 410 : 201) : 200, 'json' => ['ok' => true]]; });
$nA = makeBusiness('Notice', '01811333444'); $nb = $nA['bid'];
actAs($nA['uid'], $nb);
$ph = $mkPhone('owner');
check('চাবি একটাই থাকে, গোপনটা এনক্রিপ্ট করা', ($k1 = http('GET', '/notice/key')->body) === http('GET', '/notice/key')->body && strlen(WebPush::unb64(json_decode($k1, true)['key'])) === 65 && !str_contains((string) DB::value('SELECT value FROM settings WHERE ' . DB::ident('key') . " = 'push_vapid_key'"), 'PRIVATE'));
$r = http('POST', '/notice/subscribe', ['endpoint' => 'https://evil.example/x'] + $ph['form']);
check('ব্রাউজারের সার্ভার ছাড়া অন্য ঠিকানা নেয় না', !DB::value('SELECT COUNT(*) FROM push_devices') && !WebPush::validEndpoint('https://fcm.googleapis.com.evil.io/x') && !WebPush::validEndpoint('http://fcm.googleapis.com/x') && WebPush::validEndpoint('https://web.push.apple.com/Qx'));
http('POST', '/notice/subscribe', $ph['form'] + ['hello' => '1']);
check('চালু করলে সাথে সাথে পরীক্ষার বার্তা যায়', ($openMsg($ph, $pushes()[0]['body'])['title'] ?? '') === 'নোটিফিকেশন চালু হয়েছে');
http('POST', '/notice/subscribe', $ph['form']);
check('একই ফোন একবারই থাকে', (int) DB::value('SELECT COUNT(*) FROM push_devices') === 1);
HttpClient::$sent = [];
sampleOrder($nb, '01711700001', 300);
Outbox::drain(5, 50);
check('নিজে তোলা অর্ডারের খবর নিজের ফোনে আসে না', $pushes() === []);
Auth::logout();
$no = sampleOrder($nb, '01711700002', 300);
Outbox::drain(5, 50);
$m1 = $openMsg($ph, $pushes()[0]['body']);
check('ওয়েবসাইটের অর্ডারে খবর যায়: টাকা, দোকান, পণ্য', count($pushes()) === 1 && $m1['title'] === 'নতুন অর্ডার ৳৭০০ · Notice Shop' && str_contains($m1['body'], 'থ্রি-পিস × ২') && $m1['url'] === "/notice/order/$no");
check('বার্তায় ফোন নম্বর যায় না', !str_contains(json_encode($m1), '01711700002'));
App\Services\Events::orderCreated($no); Outbox::drain(5, 50);
check('একই অর্ডারের খবর দুবার নয়', count($pushes()) === 1);
// কর্মী, রিভিউয়ার, অন্য দোকান
$ph2 = $mkPhone('staff'); $ph3 = $mkPhone('other');
PhoneNotice::subscribe($A['uid'], ...array_values($ph2['form']) + [3 => '', 4 => '']); PhoneNotice::subscribe($B['uid'], ...array_values($ph3['form']) + [3 => '', 4 => 'en']);
$su = DB::insert('business_user', ['business_id' => $nb, 'user_id' => $A['uid'], 'role' => 'packer']);
HttpClient::$sent = []; sampleOrder($nb, '01711700003'); Outbox::drain(5, 50);
check('দোকানের কর্মী পায়, অন্য দোকান পায় না', array_map(fn($x) => basename($x['url']), $pushes()) === ['owner', 'staff']);
DB::update('business_user', ['role' => 'reviewer'], ['id' => $su]);
HttpClient::$sent = []; $no = sampleOrder($nb, '01711700004'); Outbox::drain(5, 50);
check('রিভিউয়ার পায় না', count($pushes()) === 1);
DB::update('business_user', ['role' => 'packer'], ['id' => $su]);
// নোটিফিকেশনে চাপ
actAs($A['uid'], $A['bid']);
$r = http('GET', "/notice/order/$no");
check('চাপলে ঠিক দোকানের অর্ডার খোলে', str_ends_with((string) $r->headers['Location'], "/orders/$no") && (int) $_SESSION['business_id'] === $nb);
actAs($B['uid'], $B['bid']);
check('অন্য দোকানের অর্ডার খোলে না', http('GET', "/notice/order/$no")->status === 404 && (int) $_SESSION['business_id'] === $B['bid']);
// লগআউট আর মুছে ফেলা
actAs($nA['uid'], $nb);
http('POST', '/notice/subscribe', $ph['form']);
http('POST', '/logout');
check('লগআউট করলে ওই ফোনে আর যায় না', !DB::value('SELECT id FROM push_devices WHERE user_id = ?', [$nA['uid']]));
$gone = true; HttpClient::$sent = [];
sampleOrder($nb, '01711700005'); Outbox::drain(5, 50);
check('অ্যাপ মুছে ফেলা ফোন নিজে বাদ যায়', count($pushes()) === 1 && !DB::value('SELECT id FROM push_devices WHERE user_id = ?', [$A['uid']]));
App\Services\Events::$muted = true; $gone = false; PhoneNotice::subscribe($nA['uid'], ...array_values($ph['form']) + [3 => '', 4 => '']); HttpClient::$sent = []; $_SESSION = []; Auth::refresh();
sampleOrder($nb, '01711700006'); Outbox::drain(5, 50); App\Services\Events::$muted = false;
check('পুরোনো অর্ডার আনার সময় খবর যায় না', $pushes() === []);
DB::run('DELETE FROM push_devices'); DB::delete('business_user', ['id' => $su]);
actAs($A['uid'], $A['bid']);
$pg = http('GET', '/')->body;
check('ড্যাশবোর্ড ও মেনুতে চালু করার বোতাম', str_contains($pg, 'data-push-card') && str_contains($pg, 'data-push-row') && str_contains($pg, 'app/push.js') && is_file(BASE_PATH . '/public/assets/app/badge-96.png'));
HttpClient::fake(null);

section('ফোনে অ্যাপের মতো');
actAs($A['uid'], $A['bid']);
$pg = http('GET', '/orders')->body;
$mf = json_decode((string) file_get_contents(BASE_PATH . '/public/assets/app/app.webmanifest'), true);
check('হোম স্ক্রিনে যোগ করা যায়, আইকনগুলো আছে', str_contains($pg, 'rel="manifest"') && $mf['display'] === 'standalone' && !array_filter($mf['icons'], fn($i) => !is_file(BASE_PATH . '/public' . $i['src'])));
check('ইনস্টলের বার্তা আছে, স্টোরের পাতায় নেই', str_contains($pg, 'id="instBar"') && str_contains($pg, 'data-install') && str_contains($pg, 'app/install.js') && !str_contains(http('GET', "/$aslug", [], $sh)->body, 'instBar'));
check('ইনস্টলের ফাইলগুলো আছে', is_file(BASE_PATH . '/public/sw.js') && is_file(BASE_PATH . '/public/assets/app/offline.html') && !array_filter($mf['screenshots'], fn($i) => !is_file(BASE_PATH . '/public' . $i['src'])));
check('নিচের মেনু আছে, স্টোরের পাতায় নেই', str_contains($pg, 'data-menu') && !str_contains(http('GET', "/$aslug", [], $sh)->body, 'app.webmanifest'));
check('প্যানেলে নতুন লোগো', str_contains($pg, 'app/logo.svg') && str_contains($pg, 'app/favicon.svg'));
Auth::logout();
check('লগইন আর হোমপেজেও ইনস্টলের বার্তা', str_contains(http('GET', '/login')->body, 'instBar') && str_contains(http('GET', '/')->body, 'instBar'));
check('লগইন পাতা থেকেও যোগ করা যায়', str_contains(http('GET', '/login')->body, 'rel="manifest"') && str_contains(http('GET', '/')->body, 'rel="manifest"'));

section('ভাষা: বাংলা | English');
$lb = new App\Services\LangBuilder();
$stale = $lb->sync(false);
check('সব লেখার ইংরেজি আছে', $lb->missing === [], implode(' | ', array_slice(array_keys($lb->missing), 0, 5)));
check('views/_en আর app.en.js হালনাগাদ (নইলে: php bin/console lang:build)', $stale === [], implode(', ', array_slice($stale, 0, 5)));
actAs($A['uid'], $A['bid']);
unset($_COOKIE['lang']);
check('ডিফল্ট বাংলা', str_contains(http('GET', '/')->body, 'ড্যাশবোর্ড') && str_contains(http('GET', '/')->body, '<html lang="bn">'));
http('POST', '/lang', ['lang' => 'xx']);
check('অজানা ভাষা নেয় না', !isset($_COOKIE['lang']));
$lr = http('POST', '/lang', ['lang' => 'en']);
$en = http('GET', '/');
check('সুইচ চাপলে ইংরেজি', $lr->status === 302 && ($_COOKIE['lang'] ?? '') === 'en' && str_contains($en->body, 'Dashboard') && str_contains($en->body, '<html lang="en">') && !str_contains($en->body, 'ড্যাশবোর্ড') && str_contains($en->body, 'app.en.js'));
$leo = OrderService::create($A['bid'], ['recipient_name' => 'নতুন', 'recipient_phone' => '01766655544', 'recipient_address' => 'বাসা ১২, রোড ৫, মিরপুর ১০, ঢাকা', 'delivery_charge' => 60, 'note' => 'বাতিল'], [['name' => 'কুরিয়ার ব্যাগ', 'qty' => 2, 'price' => 500]]);
$ls = http('GET', '/orders/' . $leo)->body;
$ls = preg_replace('#<script type="application/json" id="msgTpls">.*?</script>#s', '', $ls); // গ্রাহকের মেসেজ সবসময় বাংলায়
check('গ্রাহকের ঠিকানা আর পণ্যের নাম অনুবাদ হয় না', str_contains($ls, 'বাসা ১২, রোড ৫, মিরপুর ১০, ঢাকা') && str_contains($ls, 'কুরিয়ার ব্যাগ'));
$le = http('GET', '/orders/' . $leo . '/edit')->body;
check('ফর্মের ঘরের মান অনুবাদ হয় না (সেভ হলেও ঠিক থাকে)', str_contains($le, 'value="নতুন"') && str_contains($le, 'value="বাতিল"') && str_contains($le, 'Mobile number'));
check('স্ট্যাটাস, টাকা ও তারিখ ইংরেজিতে', str_contains($ls, '৳1,060') && preg_match('/>\s*New\s*</', $ls) === 1 && str_contains($ls, 'Confirm') && !str_contains($ls, 'কনফার্ম'));
http('POST', '/orders/' . $leo . '/status', ['status' => 'hold']);
check('সেভের বার্তা ইংরেজিতে (ভেতরের অংশসহ)', str_contains(http('GET', '/orders/' . $leo)->body, 'Status: On hold'));
check('JSON বার্তা ইংরেজিতে', str_contains(http('GET', '/api/fraud?phone=12', [], ['accept' => 'application/json'])->body, 'Enter a valid mobile number'));
check('Telegram বার্তা বাংলাতেই থাকে', str_contains(App\Services\Telegram::message(OrderService::find($A['bid'], $leo), 'new'), 'গ্রাহক:'));
check('tr(): অচেনা লেখা হুবহু ফেরে', App\Services\Lang::tr('রহিম উদ্দিন') === 'রহিম উদ্দিন' && App\Services\Lang::tr('"নতুন" থেকে "কনফার্ম" করা যাবে না') === 'Can\'t change from "New" to "Confirmed"');
unset($_COOKIE['lang']);
actAs($rv, $A['bid']);
check('রিভিউয়ার নিজে থেকেই ইংরেজি দেখে', str_contains(http('GET', '/messenger')->body, 'Messenger orders'));
actAs($A['uid'], $A['bid']);
check('আবার বাংলায় ফেরে', str_contains(http('GET', '/')->body, 'ড্যাশবোর্ড'));


section('সব পেজ চলে (HTTP ২০০)');
actAs($A['uid'], $A['bid']);
$pages = ['/', '/orders', '/orders/create', "/orders/$oid", '/fraud?phone=01755555555', '/customers', '/products', '/products/create', "/products/$pid/edit", '/courier', '/shipments', "/labels?orders=$oid", '/cod', '/cod/import', '/cod/1', '/expenses', '/reports/profit', '/accounting', '/accounting?tab=ads', '/activity', '/settings', '/settings?tab=couriers', '/settings?tab=sms', '/settings?tab=integrations', '/settings?tab=tracking', '/settings?tab=telegram', '/settings?tab=gsheet', '/incomplete-orders', '/returns', '/users', '/profile'];
$bad = [];
foreach ($pages as $pg) {
    $r = http('GET', $pg);
    if ($r->status !== 200) {
        $bad[] = "$pg ({$r->status})";
    }
}
check(count($pages) . 'টা পেজ', !$bad, implode(', ', $bad));

echo "\nফলাফল: $pass পাস, $fail ফেল\n";
exit($fail > 0 ? 1 : 0);
