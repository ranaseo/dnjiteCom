<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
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
        }
    }

    // ---------------------------------------------------------------- সাহায্যকারী

    private function link(string $path = '/', array $q = []): string
    {
        return $this->base . ($path === '/' ? '/' : '/' . ltrim($path, '/')) . ($q ? '?' . http_build_query($q) : '');
    }

    private function render(string $view, array $data = [], int $status = 200): Response
    {
        $common = [
            'b' => $this->b, 's' => $this->s, 'base' => $this->base, 'link' => fn(string $p = '/', array $q = []) => $this->link($p, $q),
            'categories' => DB::all('SELECT c.* FROM categories c WHERE c.business_id = ? AND EXISTS (SELECT 1 FROM products p WHERE p.category_id = c.id AND p.is_published = 1 AND p.is_active = 1) ORDER BY c.sort, c.name', [$this->bid]),
            'footerPages' => DB::all('SELECT title, slug FROM store_pages WHERE business_id = ? AND is_published = 1 ORDER BY sort, id', [$this->bid]),
            'tracking' => [
                'meta' => (string) Settings::get($this->bid, 'meta_pixel_id', ''),
                'ga4' => (string) Settings::get($this->bid, 'ga4_measurement_id', ''),
                'tiktok' => (string) Settings::get($this->bid, 'tiktok_pixel_code', ''),
            ],
            'preview' => $this->ctx['preview'],
            'cartKey' => 'cart_' . $this->b['store_slug'],
        ];
        $body = View::render('store/' . $view, $data + $common, 'store/layout');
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

    public function checkoutForm(array $errors = [], array $old = [], int $status = 200): Response
    {
        $t = time();
        return $this->render('checkout', [
            'title' => 'অর্ডার করুন · ' . $this->b['name'],
            'errors' => $errors, 'old' => $old,
            'formT' => $t, 'formSig' => self::formSig($this->bid, $t),
            'collectUrl' => url('collect/' . StoreService::publicKey($this->bid)),
        ], $status);
    }

    private static function formSig(int $bid, int $t): string
    {
        return substr(hash_hmac('sha256', "checkout|$bid|$t", (string) env('APP_KEY', 'k')), 0, 32);
    }

    public function checkout(): Response
    {
        $r = $this->req;
        $old = ['name' => $r->str('name'), 'phone' => $r->str('phone'), 'address' => $r->str('address'), 'area' => $r->str('area'), 'note' => $r->str('note')];
        // বট আটকানো: লুকানো ঘর পূরণ, ফর্মের সই ভুল/পুরোনো, অন্য সাইট থেকে পোস্ট
        $t = $r->int('t');
        $origin = (string) ($r->header('origin') ?? $r->header('referer') ?? '');
        $sameSite = $origin === '' || (parse_url($origin, PHP_URL_HOST) === parse_url($this->base, PHP_URL_HOST) && parse_url($origin, PHP_URL_PORT) === parse_url($this->base, PHP_URL_PORT));
        if ($r->str('website') !== '' || !hash_equals(self::formSig($this->bid, $t), $r->str('sig')) || time() - $t > 86400 || !$sameSite) {
            return $this->checkoutForm(['পেজটা পুরোনো হয়ে গেছে — আবার চেষ্টা করুন।'], $old, 419);
        }
        $ip = trim(explode(',', (string) ($r->header('x-forwarded-for') ?? ($_SERVER['REMOTE_ADDR'] ?? '')))[0]);

        $errors = [];
        $phone = Phone::normalize($old['phone']);
        if (mb_strlen($old['name']) < 2) {
            $errors[] = 'আপনার নাম লিখুন';
        }
        if (!$phone) {
            $errors[] = 'সঠিক মোবাইল নম্বর দিন (০১ দিয়ে ১১ অঙ্ক)';
        }
        if (mb_strlen($old['address']) < 10) {
            $errors[] = 'পুরো ঠিকানা লিখুন (বাসা, রোড, এলাকা, থানা, জেলা)';
        }
        if (!in_array($old['area'], ['inside', 'outside'], true)) {
            $errors[] = 'ডেলিভারি এলাকা বাছাই করুন';
        }
        $qty = [];
        foreach ((array) ($r->post['items'] ?? []) as $pid => $q) {
            $q = (int) $q;
            if ((int) $pid > 0 && $q > 0) {
                $qty[(int) $pid] = min(50, $q);
            }
        }
        $qty = array_slice($qty, 0, 30, true);
        if (!$qty) {
            $errors[] = 'কার্টে কোনো পণ্য নেই';
        }
        $items = [];
        $subtotal = 0.0;
        if ($qty) {
            $rows = DB::all('SELECT ' . self::PRODUCT_COLS . ' FROM products p WHERE ' . $this->publishedWhere() . ' AND p.id IN (' . implode(',', array_fill(0, count($qty), '?')) . ')', array_merge([$this->bid], array_keys($qty)));
            foreach ($rows as $p) {
                $n = $qty[(int) $p['id']];
                if ($this->s['store_block_out_of_stock'] === '1' && (int) $p['stock'] < $n) {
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
        if ($errors) {
            return $this->checkoutForm($errors, $old, 422);
        }
        // এক আইপি থেকে ১০ মিনিটে ৫টার বেশি অর্ডার = সন্দেহজনক
        if ($ip !== '' && \App\Core\Cache::hit('store_order_ip:' . $this->bid . ':' . $ip, 600) > 5) {
            $errors[] = 'অনেকগুলো অর্ডার একসাথে হয়েছে — একটু পরে চেষ্টা করুন বা ফোন করুন';
        }
        if ($errors) {
            return $this->checkoutForm($errors, $old, 422);
        }

        $free = (float) $this->s['store_free_delivery_over'];
        $delivery = $free > 0 && $subtotal >= $free ? 0.0 : (float) ($old['area'] === 'inside' ? $this->s['store_delivery_inside'] : $this->s['store_delivery_outside']);
        $areaLabel = $old['area'] === 'inside' ? $this->s['store_delivery_inside_label'] : $this->s['store_delivery_outside_label'];
        $orderId = OrderService::create($this->bid, [
            'recipient_name' => mb_substr($old['name'], 0, 120),
            'recipient_phone' => $phone,
            'recipient_address' => mb_substr($old['address'], 0, 500),
            'delivery_charge' => $delivery,
            'note' => trim('অনলাইন স্টোর · ' . $areaLabel . ($old['note'] !== '' ? "\n" . mb_substr($old['note'], 0, 500) : '')),
        ], $items, 'website');
        $token = random_token(18);
        DB::update('orders', ['public_token' => $token], ['id' => $orderId]);
        return new Response('', 303, ['Location' => $this->link('order/' . $token)]);
    }

    public function orderPlaced(string $token): Response
    {
        $o = DB::one('SELECT * FROM orders WHERE business_id = ? AND public_token = ?', [$this->bid, $token]) ?? throw new HttpError(404);
        $items = DB::all('SELECT name, qty, price FROM order_items WHERE order_id = ?', [$o['id']]);
        $ship = DB::one("SELECT courier, tracking_code, consignment_id FROM shipments WHERE order_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$o['id']]);
        return $this->render('order', ['title' => 'অর্ডার ' . $o['invoice'], 'o' => $o, 'items' => $items, 'ship' => $ship, 'fresh' => $this->req->str('new') === '1' || (time() - strtotime((string) $o['created_at'])) < 600]);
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
