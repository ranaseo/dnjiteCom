<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\CheckoutRules;
use App\Services\Coupons;
use App\Services\Landing;
use App\Services\OrderService;
use App\Services\Phone;
use App\Services\Settings;
use App\Services\StoreService;

/**
 * গ্রাহকের দেখা অনলাইন স্টোর। লগইন/সেশন নেই; দাম, স্টক, ডেলিভারি চার্জ সবসময় সার্ভারে হিসাব হয়।
 */
final class StorefrontController
{
    private array $b;
    private int $bid;
    private string $base;
    private array $s = [];

    public function __construct(private Request $req, private array $ctx)
    {
        $this->b = $ctx['business'];
        $this->bid = (int) ($this->b['id'] ?? 0);
        $this->base = $ctx['base'];
        if ($this->bid) {
            $this->s = StoreService::settings($this->bid);
            // প্রিভিউ লিংকে ?theme= দিয়ে সেভ করার আগেই ডিজাইন দেখা
            $try = $ctx['preview'] ? (string) ($req->query['theme'] ?? '') : '';
            $theme = $try !== '' ? $try : $this->s['store_theme'];
            $this->s['store_theme'] = isset(StoreService::THEMES[$theme]) ? $theme : 'classic';
        }
    }

    // ---------------------------------------------------------------- সাহায্যকারী

    private function link(string $path = '/', array $q = []): string
    {
        return $this->base . ($path === '/' ? '/' : '/' . ltrim($path, '/')) . ($q ? '?' . http_build_query($q) : '');
    }

    private function render(string $view, array $data = [], int $status = 200, string $layout = 'store/layout'): Response
    {
        $common = [
            'b' => $this->b, 's' => $this->s, 'base' => $this->base, 'link' => fn(string $p = '/', array $q = []) => $this->link($p, $q),
            'categories' => DB::all('SELECT c.* FROM categories c WHERE c.business_id = ? AND EXISTS (SELECT 1 FROM products p WHERE p.category_id = c.id AND p.is_published = 1 AND p.is_active = 1) ORDER BY c.sort, c.name', [$this->bid]),
            'footerPages' => DB::all('SELECT title, slug FROM store_pages WHERE business_id = ? AND is_published = 1 ORDER BY sort, id', [$this->bid]),
            'tracking' => [
                'meta' => (string) Settings::get($this->bid, 'meta_pixel_id', ''),
                'ga4' => Settings::get($this->bid, 'ga4_on', '1') === '1' ? (string) Settings::get($this->bid, 'ga4_measurement_id', '') : '',
                // মালিকের নিজের প্রিভিউ রেকর্ড করার দরকার নেই
                'clarity' => !$this->ctx['preview'] && Settings::get($this->bid, 'clarity_on', '1') === '1' ? (string) Settings::get($this->bid, 'clarity_project_id', '') : '',
                'tiktok' => (string) Settings::get($this->bid, 'tiktok_pixel_code', ''),
                'gtm' => (string) Settings::get($this->bid, 'gtm_container_id', ''),
            ],
            'preview' => $this->ctx['preview'],
            'cartKey' => 'cart_' . $this->b['store_slug'],
        ];
        $body = View::render('store/' . $view, $data + $common, $layout);
        return new Response($body, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            // প্রিভিউ লিংক সার্চ ইঞ্জিনে যেন না যায়
            ...($this->ctx['preview'] ? ['X-Robots-Tag' => 'noindex'] : []),
        ]);
    }

    private const PRODUCT_COLS = 'p.id, p.name, p.slug, p.sale_price, p.compare_price, p.images, p.stock, p.description, p.category_id, p.is_featured';

    private function publishedWhere(): string
    {
        return 'p.business_id = ? AND p.is_active = 1 AND p.is_published = 1';
    }

    public static function firstImage(?string $images): string
    {
        $list = json_decode((string) $images, true);
        return is_array($list) && $list ? (string) $list[0] : '';
    }

    // ---------------------------------------------------------------- পেজ

    public function home(): Response
    {
        $featured = DB::all('SELECT ' . self::PRODUCT_COLS . ' FROM products p WHERE ' . $this->publishedWhere() . ' AND p.is_featured = 1 ORDER BY p.id DESC LIMIT 8', [$this->bid]);
        $page = max(1, (int) $this->req->int('page', 1));
        $per = 24;
        $total = (int) DB::value('SELECT COUNT(*) FROM products p WHERE ' . $this->publishedWhere(), [$this->bid]);
        $products = DB::all('SELECT ' . self::PRODUCT_COLS . ' FROM products p WHERE ' . $this->publishedWhere() . ' ORDER BY p.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$this->bid]);
        return $this->render('home', [
            'title' => $this->s['store_seo_title'] ?: $this->b['name'],
            'metaDescription' => $this->s['store_seo_description'] ?: $this->s['store_tagline'],
            'banners' => StoreService::banners($this->bid),
            'featured' => $featured, 'products' => $products, 'page' => $page, 'pages' => (int) ceil($total / $per),
        ]);
    }

    public function category(string $slug): Response
    {
        $cat = DB::one('SELECT * FROM categories WHERE business_id = ? AND slug = ?', [$this->bid, $slug]) ?? throw new HttpError(404);
        $products = DB::all('SELECT ' . self::PRODUCT_COLS . ' FROM products p WHERE ' . $this->publishedWhere() . ' AND p.category_id = ? ORDER BY p.id DESC LIMIT 200', [$this->bid, $cat['id']]);
        return $this->render('listing', ['title' => $cat['name'] . ' · ' . $this->b['name'], 'heading' => $cat['name'], 'products' => $products, 'activeCat' => $cat['id']]);
    }

    public function search(): Response
    {
        $q = mb_substr(trim($this->req->str('q')), 0, 80);
        $products = $q === '' ? [] : DB::all('SELECT ' . self::PRODUCT_COLS . ' FROM products p WHERE ' . $this->publishedWhere() . ' AND (p.name ' . DB::like() . ' ? OR p.sku = ?) ORDER BY p.id DESC LIMIT 60', [$this->bid, "%$q%", $q]);
        return $this->render('listing', ['title' => 'খুঁজুন: ' . $q, 'heading' => $q === '' ? 'খুঁজুন' : '"' . $q . '"-এর ফলাফল', 'products' => $products, 'q' => $q]);
    }

    public function product(string $slug): Response
    {
        $p = DB::one('SELECT ' . self::PRODUCT_COLS . ', p.sku FROM products p WHERE ' . $this->publishedWhere() . ' AND (p.slug = ? OR p.id = ?)', [$this->bid, $slug, ctype_digit($slug) ? (int) $slug : 0]) ?? throw new HttpError(404);
        $related = $p['category_id']
            ? DB::all('SELECT ' . self::PRODUCT_COLS . ' FROM products p WHERE ' . $this->publishedWhere() . ' AND p.category_id = ? AND p.id <> ? ORDER BY p.id DESC LIMIT 4', [$this->bid, $p['category_id'], $p['id']])
            : [];
        $cat = $p['category_id'] ? DB::one('SELECT name, slug FROM categories WHERE id = ?', [$p['category_id']]) : null;
        return $this->render('product', [
            'title' => $p['name'] . ' · ' . $this->b['name'],
            'metaDescription' => mb_substr(trim(strip_tags((string) $p['description'])), 0, 155),
            'ogImage' => self::firstImage($p['images']),
            'canonical' => $this->link('p/' . ($p['slug'] ?: $p['id'])),
            'p' => $p, 'images' => json_decode((string) $p['images'], true) ?: [], 'related' => $related, 'cat' => $cat,
        ]);
    }

    public function page(string $slug): Response
    {
        $pg = DB::one('SELECT * FROM store_pages WHERE business_id = ? AND slug = ? AND is_published = 1', [$this->bid, $slug]) ?? throw new HttpError(404);
        return $this->render('page', ['title' => $pg['title'] . ' · ' . $this->b['name'], 'pg' => $pg]);
    }

    public function cart(): Response
    {
        return $this->render('cart', ['title' => 'কার্ট · ' . $this->b['name']]);
    }

    /** কার্ট/চেকআউট পেজের জন্য পণ্যের তথ্য (দাম সার্ভার থেকে) */
    public function productsJson(): Response
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', $this->req->str('ids')))), 0, 50);
        $rows = $ids ? DB::all('SELECT ' . self::PRODUCT_COLS . ' FROM products p WHERE ' . $this->publishedWhere() . ' AND p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', array_merge([$this->bid], $ids)) : [];
        $block = $this->s['store_block_out_of_stock'] === '1';
        return Response::json(['ok' => true, 'products' => array_map(fn($p) => [
            'id' => (int) $p['id'], 'name' => $p['name'], 'price' => (float) $p['sale_price'],
            'image' => self::firstImage($p['images']), 'url' => $this->link('p/' . ($p['slug'] ?: $p['id'])),
            'available' => !$block || (int) $p['stock'] > 0, 'stock' => $block ? (int) $p['stock'] : null,
        ], $rows)]);
    }

    /** অর্ডার ফর্মের জন্য যা লাগে (চেকআউট আর ল্যান্ডিং পেজ দুটোতেই) */
    private function formData(array $errors, array $old): array
    {
        $t = time();
        $geo = StoreService::geo();
        return [
            'errors' => $errors, 'old' => $old,
            'formT' => $t, 'formSig' => self::formSig($this->bid, $t),
            'collectUrl' => url('collect/' . StoreService::publicKey($this->bid)),
            'fields' => StoreService::customFields($this->s),
            'districts' => array_map(fn($d) => $d['thanas'], $geo),
        ];
    }

    public function checkoutForm(array $errors = [], array $old = [], int $status = 200): Response
    {
        return $this->render('checkout', ['title' => 'অর্ডার করুন · ' . $this->b['name'], 'coupons' => Coupons::any($this->bid)] + $this->formData($errors, $old), $status);
    }

    // ---------------------------------------------------------------- ল্যান্ডিং পেজ

    /** @return array{page:array,product:array,packs:array}|null */
    private function landingData(string $col, string|int $val, bool $draft = false): ?array
    {
        $lp = DB::one("SELECT * FROM landing_pages WHERE business_id = ? AND $col = ?" . ($draft ? '' : ' AND is_published = 1'), [$this->bid, $val]);
        $p = $lp ? DB::one('SELECT ' . self::PRODUCT_COLS . ', p.sku FROM products p WHERE p.id = ? AND p.business_id = ? AND p.is_active = 1', [$lp['product_id'], $this->bid]) : null;
        return $p ? ['page' => $lp, 'product' => $p, 'packs' => Landing::packs($lp, $p)] : null;
    }

    public function landing(string $slug): Response
    {
        $d = $this->landingData('slug', $slug, true) ?? throw new HttpError(404);
        $id = (int) $d['page']['id'];
        $draft = !(int) $d['page']['is_published'];
        if ($draft && !hash_equals(Landing::draftKey($id), $this->req->str('draft'))) {
            throw new HttpError(404);
        }
        if (!$draft && !$this->ctx['preview'] && $this->req->method === 'GET') {
            Landing::countView($id, (string) $this->req->header('user-agent'));
        }
        return $this->landingPage($d, [], [], 200);
    }

    private function landingPage(array $d, array $errors, array $old, int $status): Response
    {
        $lp = $d['page'];
        $images = array_column(array_map(fn($u) => ['u' => (string) $u], Landing::list($lp['images']) ?: (json_decode((string) $d['product']['images'], true) ?: [])), 'u');
        return $this->render('landing', [
            'title' => $lp['headline'] . ' · ' . $this->b['name'], 'metaDescription' => mb_substr((string) ($lp['subhead'] ?: strip_tags((string) $d['product']['description'])), 0, 155),
            'ogImage' => $images[0] ?? '', 'canonical' => $this->link('l/' . rawurlencode((string) $lp['slug'])),
            'lp' => $lp, 'p' => $d['product'], 'packs' => $d['packs'], 'images' => $images, 'draft' => !(int) $lp['is_published'],
            'soldOut' => $this->s['store_block_out_of_stock'] === '1' && (int) $d['product']['stock'] <= 0,
        ] + $this->formData($errors, $old), $status, 'store/landing-layout');
    }

    /** চেকআউটে "প্রয়োগ" চাপলে; অর্ডার জমার সময় আবার হিসাব হয় */
    public function couponJson(): Response
    {
        $ip = trim(explode(',', (string) ($this->req->header('x-forwarded-for') ?? ($_SERVER['REMOTE_ADDR'] ?? '')))[0]);
        if (\App\Core\Cache::hit('coupon:' . $this->bid . ':' . $ip, 3600) > 40) {
            return Response::json(['ok' => false, 'error' => 'অনেকবার চেষ্টা হয়েছে, একটু পরে আবার দিন'], 429);
        }
        return Response::json(Coupons::apply($this->bid, $this->req->str('code'), max(0.0, (float) $this->req->str('subtotal'))));
    }

    private static function formSig(int $bid, int $t): string
    {
        return substr(hash_hmac('sha256', "checkout|$bid|$t", (string) env('APP_KEY', 'k')), 0, 32);
    }

    public function checkout(): Response
    {
        $r = $this->req;
        $s = $this->s;
        $fields = StoreService::customFields($s);
        $landing = $r->int('lp') ? ($this->landingData('id', $r->int('lp')) ?? throw new HttpError(404)) : null;
        $again = fn(array $errors, array $old, int $status) => $landing ? $this->landingPage($landing, $errors, $old, $status) : $this->checkoutForm($errors, $old, $status);
        $old = ['name' => $r->str('name'), 'phone' => $r->str('phone'), 'address' => $r->str('address'), 'area' => $r->str('area'), 'note' => $r->str('note'),
            'district' => $r->str('district'), 'thana' => $r->str('thana'), 'adv_method' => $r->str('adv_method'), 'adv_sender' => $r->str('adv_sender'),
            'adv_trx' => strtoupper(preg_replace('/\s+/', '', $r->str('adv_trx')) ?? ''), 'again' => $r->str('again'),
            'coupon' => $landing ? '' : Coupons::normalize($r->str('coupon')), 'pack' => $r->int('pack')];
        foreach ($fields as $f) {
            $old[$f['key']] = $r->str($f['key']);
        }
        // বট আটকানো: লুকানো ঘর পূরণ, ফর্মের সই ভুল/পুরোনো, অন্য সাইট থেকে পোস্ট
        $t = $r->int('t');
        $origin = (string) ($r->header('origin') ?? $r->header('referer') ?? '');
        $sameSite = $origin === '' || (parse_url($origin, PHP_URL_HOST) === parse_url($this->base, PHP_URL_HOST) && parse_url($origin, PHP_URL_PORT) === parse_url($this->base, PHP_URL_PORT));
        if ($r->str('website') !== '' || !hash_equals(self::formSig($this->bid, $t), $r->str('sig')) || time() - $t > 86400 || !$sameSite) {
            return $again(['পেজটা পুরোনো হয়ে গেছে — আবার চেষ্টা করুন।'], $old, 419);
        }
        $ip = trim(explode(',', (string) ($r->header('x-forwarded-for') ?? ($_SERVER['REMOTE_ADDR'] ?? '')))[0]);
        $device = preg_replace('/[^A-Za-z0-9_-]/', '', $r->str('device')) ?? '';
        $device = strlen($device) >= 8 ? substr($device, 0, 40) : '';

        $errors = [];
        $phone = Phone::normalize($old['phone']);
        if (mb_strlen($old['name']) < 2) {
            $errors[] = 'আপনার নাম লিখুন';
        }
        if (!$phone) {
            $errors[] = 'সঠিক মোবাইল নম্বর দিন (০১ দিয়ে ১১ অঙ্ক)';
        }
        if (mb_strlen($old['address']) < ($s['store_ask_district'] === '1' && $s['store_delivery_mode'] !== 'flat' ? 5 : 10)) {
            $errors[] = 'পুরো ঠিকানা লিখুন (বাসা, রোড, এলাকা)';
        }
        $geo = StoreService::geo();
        $askDistrict = $s['store_ask_district'] === '1' && $s['store_delivery_mode'] !== 'flat';
        if ($askDistrict && (!isset($geo[$old['district']]) || !in_array($old['thana'], $geo[$old['district']]['thanas'], true))) {
            $errors[] = 'জেলা আর থানা বাছাই করুন';
        }
        $area = CheckoutRules::area($s, $askDistrict ? $old['district'] : '', $old['thana'], $old['area']);
        if ($area === null && !$errors) {
            $errors[] = 'ডেলিভারি এলাকা বাছাই করুন';
        }
        if ($s['store_note_mode'] === 'required' && trim($old['note']) === '') {
            $errors[] = ($s['store_note_label'] ?: 'নোট') . ' লিখুন';
        }
        $extra = [];
        foreach ($fields as $f) {
            $v = trim($old[$f['key']]);
            if ($f['required'] && $v === '') {
                $errors[] = $f['label'] . ' লিখুন';
            } elseif ($v !== '' && $f['type'] === 'select' && !in_array($v, $f['options'], true)) {
                $errors[] = $f['label'] . ' তালিকা থেকে বাছাই করুন';
            } elseif ($v !== '') {
                $extra[] = $f['label'] . ': ' . mb_substr($v, 0, 200);
            }
        }
        $qty = [];
        foreach ((array) ($r->post['items'] ?? []) as $pid => $q) {
            $q = (int) $q;
            if ((int) $pid > 0 && $q > 0) {
                $qty[(int) $pid] = min(50, $q);
            }
        }
        $qty = array_slice($qty, 0, 30, true);
        $items = [];
        $subtotal = 0.0;
        $discount = 0.0;
        $pack = $landing ? ($landing['packs'][$old['pack']] ?? null) : null;
        if ($landing && !$pack) {
            $errors[] = 'কয়টা নেবেন বাছাই করুন';
        } elseif (!$landing && !$qty) {
            $errors[] = 'কার্টে কোনো পণ্য নেই';
        }
        if ($pack) {
            $lpProduct = $landing['product'];
            if ($s['store_block_out_of_stock'] === '1' && (int) $lpProduct['stock'] < $pack['qty']) {
                $errors[] = sprintf('"%s" স্টকে %dটা আছে', $lpProduct['name'], max(0, (int) $lpProduct['stock']));
            }
            $unit = Landing::unit($pack);
            $items[] = ['product_id' => (int) $lpProduct['id'], 'name' => $lpProduct['name'], 'qty' => $pack['qty'], 'price' => $unit['price']];
            $discount = $unit['discount'];
            $subtotal = $pack['price'];
        } elseif ($qty && !$landing) {
            $rows = DB::all('SELECT ' . self::PRODUCT_COLS . ' FROM products p WHERE ' . $this->publishedWhere() . ' AND p.id IN (' . implode(',', array_fill(0, count($qty), '?')) . ')', array_merge([$this->bid], array_keys($qty)));
            foreach ($rows as $p) {
                $n = $qty[(int) $p['id']];
                if ($s['store_block_out_of_stock'] === '1' && (int) $p['stock'] < $n) {
                    $errors[] = sprintf('"%s" স্টকে %dটা আছে', $p['name'], max(0, (int) $p['stock']));
                    continue;
                }
                $items[] = ['product_id' => (int) $p['id'], 'name' => $p['name'], 'qty' => $n, 'price' => (float) $p['sale_price']];
                $subtotal += $n * (float) $p['sale_price'];
            }
            if (!$items && !$errors) {
                $errors[] = 'কার্টের পণ্যগুলো আর পাওয়া যাচ্ছে না';
            }
        }
        $delivery = $area ? CheckoutRules::deliveryCharge($s, $area, $subtotal) : 0.0;
        $coupon = null;
        if ($old['coupon'] !== '' && $items) {
            $coupon = Coupons::apply($this->bid, $old['coupon'], $subtotal, $phone);
            if (!$coupon['ok']) {
                $errors[] = $coupon['error'];
            } else {
                $discount += $coupon['discount'];
                $delivery = $coupon['free_delivery'] ? 0.0 : $delivery;
            }
        }
        $payable = $subtotal - ($coupon['discount'] ?? 0.0);
        $advance = $area ? CheckoutRules::advanceAmount($s, $area, $payable, $delivery) : 0.0;
        if ($advance > 0 && !$errors) {
            $methods = array_filter(['bkash' => $s['store_bkash'], 'nagad' => $s['store_nagad']]);
            if (!isset($methods[$old['adv_method']])) {
                $errors[] = 'অগ্রিম কীভাবে পাঠিয়েছেন (bKash/Nagad) বাছাই করুন';
            } elseif (!CheckoutRules::validTrx($old['adv_trx'])) {
                $errors[] = 'পেমেন্টের Transaction ID (TrxID) ঠিকমতো লিখুন — ৮–১২ অক্ষর/সংখ্যা';
            } elseif (DB::value('SELECT id FROM orders WHERE business_id = ? AND adv_trx = ?', [$this->bid, $old['adv_trx']])) {
                $errors[] = 'এই TrxID দিয়ে আগেই একটা অর্ডার হয়েছে';
            }
        }
        if ($errors) {
            return $again($errors, $old, 422);
        }
        $guard = CheckoutRules::protect($this->bid, $s, $phone, $device, $ip, $t, $old['again']);
        if ($guard['block']) {
            return $again([$guard['block']], $old, 429);
        }

        $address = $old['address'];
        if ($askDistrict && $area !== null) {
            $address = trim($address, " ,") . ', ' . $old['thana'] . ', ' . $old['district'];
        }
        $noteLines = [($landing ? 'ল্যান্ডিং পেজ: ' . $landing['page']['title'] : 'অনলাইন স্টোর') . ' · ' . CheckoutRules::areaLabel($s, $area)];
        if ($pack) {
            $noteLines[] = 'প্যাক: ' . $pack['label'];
        }
        if ($coupon) {
            $noteLines[] = 'কুপন: ' . $coupon['code'];
        }
        if ($old['note'] !== '' && $s['store_note_mode'] !== 'hidden') {
            $noteLines[] = ($s['store_note_label'] ?: 'নোট') . ': ' . mb_substr($old['note'], 0, 500);
        }
        array_push($noteLines, ...$extra);
        if ($advance > 0) {
            $noteLines[] = sprintf('অগ্রিম %s: %s TrxID %s (যাচাই বাকি)', money($advance), $old['adv_method'] === 'bkash' ? 'bKash' : 'Nagad', $old['adv_trx']);
        }
        $orderId = OrderService::create($this->bid, [
            'recipient_name' => mb_substr($old['name'], 0, 120),
            'recipient_phone' => $phone,
            'recipient_address' => mb_substr($address, 0, 500),
            'delivery_charge' => $delivery,
            'discount' => $discount,
            'note' => implode("\n", $noteLines),
        ], $items, 'website');
        $token = random_token(18);
        DB::update('orders', [
            'public_token' => $token, 'device_id' => $device ?: null, 'ip' => $ip !== '' ? substr($ip, 0, 45) : null,
            'warning' => $guard['warning'] ? mb_substr($guard['warning'], 0, 255) : null,
            'adv_method' => $advance > 0 ? $old['adv_method'] : null, 'adv_trx' => $advance > 0 ? $old['adv_trx'] : null,
            'adv_sender' => $advance > 0 ? (Phone::normalize($old['adv_sender']) ?? null) : null,
            'adv_amount' => $advance, 'adv_status' => $advance > 0 ? 'pending' : null,
            'coupon_code' => $coupon['code'] ?? null, 'landing_id' => $landing['page']['id'] ?? null,
        ], ['id' => $orderId]);
        return new Response('', 303, ['Location' => $this->link('order/' . $token)]);
    }

    /** থ্যাংক ইউ পেজের "আরেকটি অর্ডার" — আগের নাম/ঠিকানা আগে থেকে বসাতে (৭ দিনের মধ্যে) */
    public function againJson(): Response
    {
        $o = DB::one('SELECT recipient_name, recipient_phone, recipient_address FROM orders WHERE business_id = ? AND public_token = ? AND created_at >= ?', [$this->bid, $this->req->str('token'), date('Y-m-d H:i:s', time() - 7 * 86400)]);
        return Response::json($o ? ['ok' => true, 'name' => $o['recipient_name'], 'phone' => $o['recipient_phone']] : ['ok' => false]);
    }

    public function orderPlaced(string $token): Response
    {
        $o = DB::one('SELECT * FROM orders WHERE business_id = ? AND public_token = ?', [$this->bid, $token]) ?? throw new HttpError(404);
        $items = DB::all('SELECT name, qty, price FROM order_items WHERE order_id = ?', [$o['id']]);
        $ship = DB::one("SELECT courier, tracking_code, consignment_id FROM shipments WHERE order_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$o['id']]);
        $first = explode(' ', trim((string) $o['recipient_name']))[0] ?? '';
        $vars = ['{name}' => $first, '{full_name}' => (string) $o['recipient_name'], '{order_no}' => (string) $o['invoice'], '{total}' => money($o['total'])];
        $fill = fn(string $t) => strtr($t, $vars);
        return $this->render('order', [
            'title' => 'অর্ডার ' . $o['invoice'], 'o' => $o, 'items' => $items, 'ship' => $ship,
            'fresh' => $this->req->str('new') === '1' || (time() - strtotime((string) $o['created_at'])) < 600,
            'thanksTitle' => $fill($this->s['store_thanks_title'] ?: 'ধন্যবাদ, {name}!'),
            'thanksText' => $fill($this->s['store_thanks_text'] ?: 'আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে।'),
            'thanksSpecial' => $fill($this->s['store_thanks_special']),
            'againUrl' => $this->s['store_again_on'] === '1' ? (preg_match('#^https?://#', $this->s['store_again_url']) ? $this->s['store_again_url'] : $this->link('/')) : null,
        ]);
    }

    /** ফোন নম্বর + ইনভয়েস দিয়ে অর্ডারের অবস্থা */
    public function track(): Response
    {
        $phone = Phone::normalize($this->req->str('phone'));
        $inv = strtoupper(trim($this->req->str('invoice')));
        $o = null;
        if ($phone && $inv !== '') {
            $o = DB::one('SELECT * FROM orders WHERE business_id = ? AND recipient_phone = ? AND invoice = ?', [$this->bid, $phone, $inv]);
            if ($o && !$o['public_token']) {
                $o['public_token'] = random_token(18);
                DB::update('orders', ['public_token' => $o['public_token']], ['id' => $o['id']]);
            }
            if ($o) {
                return new Response('', 302, ['Location' => $this->link('order/' . $o['public_token'])]);
            }
        }
        return $this->render('track', ['title' => 'অর্ডার ট্র্যাক · ' . $this->b['name'], 'searched' => $phone && $inv !== '', 'phone' => $this->req->str('phone'), 'invoice' => $inv]);
    }

    public function sitemap(): Response
    {
        $urls = [$this->link('/')];
        foreach (DB::all('SELECT slug FROM categories WHERE business_id = ?', [$this->bid]) as $c) {
            $urls[] = $this->link('c/' . rawurlencode($c['slug']));
        }
        foreach (DB::all('SELECT id, slug FROM products p WHERE ' . $this->publishedWhere() . ' LIMIT 5000', [$this->bid]) as $p) {
            $urls[] = $this->link('p/' . rawurlencode((string) ($p['slug'] ?: $p['id'])));
        }
        foreach (DB::all('SELECT slug FROM store_pages WHERE business_id = ? AND is_published = 1', [$this->bid]) as $pg) {
            $urls[] = $this->link('page/' . rawurlencode($pg['slug']));
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $u) {
            $xml .= '<url><loc>' . htmlspecialchars($u, ENT_XML1) . '</loc></url>';
        }
        return new Response($xml . '</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $body = $this->ctx['preview'] ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nDisallow: /checkout\nDisallow: /cart\nDisallow: /order/\nSitemap: " . $this->link('sitemap.xml') . "\n";
        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function notFound(): Response
    {
        return $this->render('404', ['title' => 'পাওয়া যায়নি · ' . $this->b['name']], 404);
    }

    public function notFoundStore(): Response
    {
        if (($this->ctx['path'] ?? '/') === '/' && !$this->b && $this->base === '') {
            return new Response(View::render('store/platform', [], null), 200);
        }
        return new Response(View::render('store/missing', [], null), 404);
    }

    public function closed(): Response
    {
        return new Response(View::render('store/closed', ['b' => $this->b], null), 503, ['Retry-After' => '3600']);
    }
}
