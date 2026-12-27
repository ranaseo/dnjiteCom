<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\DB;
use App\Core\HttpClient;

/**
 * WooCommerce REST API (v3) থেকে আগের পণ্য আর অর্ডার এক ক্লিকে আনা।
 * পেজে পেজে আনে (প্রতি রিকোয়েস্টে অল্প কয়টা), যাতে Vercel-এর সময়সীমা পার না হয় —
 * ব্রাউজার পরের পেজ চাইতে থাকে যতক্ষণ না শেষ হয়। আবার চালালে ডুপ্লিকেট হয় না।
 * পুরোনো অর্ডার আনার সময় Telegram/পিক্সেল/SMS/শিট যায় না (Events::$muted)।
 */
final class WooSync
{
    public const PRODUCTS_PER_PAGE = 20;
    public const ORDERS_PER_PAGE = 25;

    /** Woo অবস্থা → আমাদের অবস্থা (null = আনব না) */
    public const STATUS_MAP = [
        'pending' => 'new', 'processing' => 'new', 'on-hold' => 'hold',
        'completed' => 'delivered', 'cancelled' => 'cancelled', 'failed' => 'cancelled', 'refunded' => 'returned',
    ];

    public static function hasKeys(array $integration): bool
    {
        return !empty($integration['api_key']) && !empty($integration['api_secret']) && !empty($integration['url']);
    }

    public static function saveKeys(array $integration, string $url, string $key, string $secret): void
    {
        $url = rtrim(trim($url), '/');
        if (!preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(/[^\s]*)?$#i', $url)) {
            throw new \InvalidArgumentException('ওয়েবসাইটের ঠিকানা https:// দিয়ে দিন, যেমন https://dnj-shop.com');
        }
        $upd = ['url' => $url];
        if ($key !== '') {
            if (!preg_match('/^ck_[a-f0-9]{30,64}$/', $key)) {
                throw new \InvalidArgumentException('Consumer key ck_ দিয়ে শুরু হয় — WooCommerce থেকে আবার কপি করুন');
            }
            $upd['api_key'] = Crypto::encrypt($key);
        }
        if ($secret !== '') {
            if (!preg_match('/^cs_[a-f0-9]{30,64}$/', $secret)) {
                throw new \InvalidArgumentException('Consumer secret cs_ দিয়ে শুরু হয় — WooCommerce থেকে আবার কপি করুন');
            }
            $upd['api_secret'] = Crypto::encrypt($secret);
        }
        DB::update('integrations', $upd, ['id' => $integration['id']]);
    }

    /** @return array{status:int,json:?array,error:?string,body:string} */
    private static function get(array $integration, string $path, array $query = []): array
    {
        $key = Crypto::decrypt((string) $integration['api_key']);
        $secret = Crypto::decrypt((string) $integration['api_secret']);
        $url = rtrim((string) $integration['url'], '/') . '/wp-json/wc/v3/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
        $r = HttpClient::request('GET', $url, ['Authorization' => 'Basic ' . base64_encode("$key:$secret"), 'User-Agent' => 'DNJ-IT-eCom/1.0'], null, 25);
        // কিছু হোস্টিং Authorization হেডার ফেলে দেয় — তখন কী কোয়েরিতে (শুধু HTTPS-এ)
        if ($r['status'] === 401 && str_starts_with($url, 'https://')) {
            $r = HttpClient::request('GET', $url . ($query ? '&' : '?') . http_build_query(['consumer_key' => $key, 'consumer_secret' => $secret]), ['User-Agent' => 'DNJ-IT-eCom/1.0'], null, 25);
        }
        return $r;
    }

    private static function error(array $r): string
    {
        if ($r['error']) {
            return 'ওয়েবসাইটে পৌঁছানো যায়নি: ' . $r['error'];
        }
        $msg = (string) ($r['json']['message'] ?? '');
        return match (true) {
            $r['status'] === 401 => 'কী ভুল বা Read অনুমতি নেই (WooCommerce → Settings → Advanced → REST API)',
            $r['status'] === 404 => 'WooCommerce REST API পাওয়া যায়নি — ঠিকানা আর Permalinks (Post name) দেখুন',
            default => 'WooCommerce থেকে উত্তর এলো HTTP ' . $r['status'] . ($msg !== '' ? ': ' . strip_tags($msg) : ''),
        };
    }

    /** @return array{ok:bool,message:string} */
    public static function test(array $integration): array
    {
        if (!self::hasKeys($integration)) {
            return ['ok' => false, 'message' => 'আগে ঠিকানা, Consumer key আর secret দিন'];
        }
        $r = self::get($integration, 'products', ['per_page' => 1]);
        if ($r['status'] === 200 && is_array($r['json'])) {
            $o = self::get($integration, 'orders', ['per_page' => 1]);
            if ($o['status'] !== 200) {
                return ['ok' => false, 'message' => 'পণ্য পড়া যাচ্ছে, কিন্তু অর্ডার নয় — ' . self::error($o)];
            }
            return ['ok' => true, 'message' => 'সংযোগ ঠিক আছে ✓'];
        }
        return ['ok' => false, 'message' => self::error($r)];
    }

    /**
     * এক পেজ পণ্য আনে।
     * @return array{ok:bool,created:int,updated:int,skipped:int,next:?int,message?:string}
     */
    public static function importProducts(array $integration, int $page): array
    {
        $bid = (int) $integration['business_id'];
        $r = self::get($integration, 'products', ['per_page' => self::PRODUCTS_PER_PAGE, 'page' => $page, 'orderby' => 'id', 'order' => 'asc', 'status' => 'any']);
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            return ['ok' => false, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'next' => null, 'message' => self::error($r)];
        }
        $c = $u = $sk = 0;
        foreach ($r['json'] as $p) {
            if (!is_array($p) || in_array($p['status'] ?? '', ['trash', 'auto-draft'], true)) {
                $sk++;
                continue;
            }
            $catId = self::category($bid, $p['categories'][0]['name'] ?? null);
            $images = array_values(array_filter(array_map(fn($im) => (string) ($im['src'] ?? ''), $p['images'] ?? []), fn($x) => str_starts_with($x, 'http')));
            if (($p['type'] ?? '') === 'variable') {
                // প্রতিটা ভ্যারিয়েশন আলাদা পণ্য (SKU আর স্টক আলাদা থাকে)
                $v = self::get($integration, 'products/' . (int) $p['id'] . '/variations', ['per_page' => 100]);
                if ($v['status'] === 200 && is_array($v['json']) && $v['json']) {
                    foreach ($v['json'] as $var) {
                        $attrs = implode(' / ', array_filter(array_map(fn($a) => (string) ($a['option'] ?? ''), $var['attributes'] ?? [])));
                        $img = (string) ($var['image']['src'] ?? '');
                        $res = self::upsertProduct($bid, 'v' . (int) $var['id'], [
                            'name' => trim(html_entity_decode((string) $p['name']) . ($attrs !== '' ? ' — ' . $attrs : '')),
                            'sku' => trim((string) ($var['sku'] ?? '')) ?: null,
                            'price' => $var['price'] ?? '', 'regular' => $var['regular_price'] ?? '',
                            'stock' => ($var['manage_stock'] ?? false) ? (int) ($var['stock_quantity'] ?? 0) : null,
                            'weight' => $var['weight'] ?? ($p['weight'] ?? ''),
                            'images' => $img !== '' ? array_values(array_unique(array_merge([$img], $images))) : $images,
                            'description' => $p['short_description'] ?: ($p['description'] ?? ''),
                            'published' => ($p['status'] ?? '') === 'publish' && ($var['status'] ?? 'publish') === 'publish',
                            'category_id' => $catId, 'slug_base' => (string) ($p['slug'] ?? '') . ($attrs !== '' ? '-' . $attrs : ''),
                        ]);
                        $res === 'created' ? $c++ : $u++;
                    }
                    continue;
                }
            }
            $res = self::upsertProduct($bid, (string) (int) $p['id'], [
                'name' => html_entity_decode((string) ($p['name'] ?? 'পণ্য')),
                'sku' => trim((string) ($p['sku'] ?? '')) ?: null,
                'price' => $p['price'] ?? '', 'regular' => $p['regular_price'] ?? '',
                'stock' => ($p['manage_stock'] ?? false) ? (int) ($p['stock_quantity'] ?? 0) : null,
                'weight' => $p['weight'] ?? '',
                'images' => $images,
                'description' => $p['short_description'] ?: ($p['description'] ?? ''),
                'published' => ($p['status'] ?? '') === 'publish',
                'category_id' => $catId, 'slug_base' => (string) ($p['slug'] ?? ''),
            ]);
            $res === 'created' ? $c++ : $u++;
        }
        return ['ok' => true, 'created' => $c, 'updated' => $u, 'skipped' => $sk, 'next' => count($r['json']) >= self::PRODUCTS_PER_PAGE ? $page + 1 : null];
    }

    private static function category(int $bid, ?string $name): ?int
    {
        $name = trim(html_entity_decode((string) $name));
        if ($name === '' || in_array(strtolower($name), ['uncategorized', 'uncategorised'], true)) {
            return null;
        }
        $id = DB::value('SELECT id FROM categories WHERE business_id = ? AND name = ?', [$bid, mb_substr($name, 0, 120)]);
        if ($id) {
            return (int) $id;
        }
        return DB::insert('categories', ['business_id' => $bid, 'name' => mb_substr($name, 0, 120), 'slug' => StoreService::uniqueSlug('categories', $bid, StoreService::slugify($name, 'category')), 'sort' => 0, 'created_at' => now()]);
    }

    /** @return 'created'|'updated' */
    private static function upsertProduct(int $bid, string $wooId, array $d): string
    {
        $price = (float) ($d['price'] !== '' ? $d['price'] : $d['regular']);
        $regular = (float) $d['regular'];
        $desc = trim(html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/li|/h\d)\s*/?>#i', "\n", (string) $d['description']))));
        $desc = (string) preg_replace("/\n{3,}/", "\n\n", $desc);
        $existing = DB::one('SELECT * FROM products WHERE business_id = ? AND woo_id = ?', [$bid, $wooId])
            ?? ($d['sku'] ? DB::one('SELECT * FROM products WHERE business_id = ? AND sku = ? AND woo_id IS NULL', [$bid, $d['sku']]) : null);
        $data = [
            'name' => mb_substr($d['name'], 0, 200),
            'sale_price' => $price,
            'compare_price' => $regular > $price ? $regular : 0,
            'images' => $d['images'] ? json_encode(array_slice($d['images'], 0, 12), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            'description' => $desc !== '' ? mb_substr($desc, 0, 20000) : null,
            'category_id' => $d['category_id'],
            'woo_id' => $wooId,
            'updated_at' => now(),
        ];
        if ((float) $d['weight'] > 0) {
            $data['weight_kg'] = max(0.1, (float) $d['weight']);
        }
        if ($existing) {
            // স্টক আর ক্রয়মূল্য এখানে যা আছে সেটাই থাকে — প্যানেলই এখন হিসাবের মূল জায়গা
            if ($d['sku'] && !$existing['sku'] && !DB::value('SELECT id FROM products WHERE business_id = ? AND sku = ? AND id <> ?', [$bid, $d['sku'], $existing['id']])) {
                $data['sku'] = $d['sku'];
            }
            DB::update('products', $data, ['id' => $existing['id']]);
            return 'updated';
        }
        $sku = $d['sku'] && !DB::value('SELECT id FROM products WHERE business_id = ? AND sku = ?', [$bid, $d['sku']]) ? $d['sku'] : null;
        Plans::ensureRoom($bid, 'products');
        $id = DB::insert('products', $data + [
            'business_id' => $bid, 'sku' => $sku, 'stock' => 0, 'cost_price' => 0, 'is_active' => 1,
            'is_published' => $d['published'] ? 1 : 0,
            'slug' => StoreService::uniqueSlug('products', $bid, StoreService::slugify(urldecode($d['slug_base']) ?: $d['name'], 'product')),
            'created_at' => now(),
        ]);
        if ($d['stock'] !== null && $d['stock'] !== 0) {
            StockService::move($bid, $id, (int) $d['stock'], 'opening', 'WooCommerce');
        }
        return 'created';
    }

    /**
     * এক পেজ অর্ডার আনে (পুরোনো থেকে নতুন)।
     * @return array{ok:bool,created:int,updated:int,skipped:int,next:?int,message?:string}
     */
    public static function importOrders(array $integration, int $page, ?string $after = null): array
    {
        $bid = (int) $integration['business_id'];
        $q = ['per_page' => self::ORDERS_PER_PAGE, 'page' => $page, 'orderby' => 'id', 'order' => 'asc'];
        if ($after) {
            $q['after'] = $after;
        }
        $r = self::get($integration, 'orders', $q);
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            return ['ok' => false, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'next' => null, 'message' => self::error($r)];
        }
        $c = $u = $sk = 0;
        Events::$muted = true;
        try {
            foreach ($r['json'] as $o) {
                $res = is_array($o) ? self::importOrder($integration, $o) : 'skipped';
                match ($res) { 'created' => $c++, 'exists' => $u++, default => $sk++ };
            }
        } finally {
            Events::$muted = false;
        }
        DB::update('integrations', ['last_import_at' => now()], ['id' => $integration['id']]);
        return ['ok' => true, 'created' => $c, 'updated' => $u, 'skipped' => $sk, 'next' => count($r['json']) >= self::ORDERS_PER_PAGE ? $page + 1 : null];
    }

    /** @return 'created'|'exists'|'skipped' */
    private static function importOrder(array $integration, array $p): string
    {
        $bid = (int) $integration['business_id'];
        $to = self::STATUS_MAP[(string) ($p['status'] ?? '')] ?? null;
        if ($to === null || !isset($p['id'])) {
            return 'skipped';
        }
        if (DB::value('SELECT id FROM orders WHERE business_id = ? AND integration_id = ? AND external_id = ?', [$bid, $integration['id'], (string) $p['id']])) {
            return 'exists'; // webhook দিয়ে আগেই এসেছে বা আগে ইমপোর্ট হয়েছে — হাত দিই না
        }
        // নতুন (pending/processing) অর্ডার webhook-এর মতোই আসে; বাকিগুলো সরাসরি শেষ অবস্থায়
        $res = WooImporter::handle($integration, ['status' => 'processing'] + $p);
        if ($res['action'] !== 'created' || !$res['order_id']) {
            return 'skipped';
        }
        $upd = [];
        if ($to !== 'new') {
            $upd['status'] = $to;
        }
        if (!empty($p['date_created'])) {
            $ts = strtotime((string) $p['date_created']);
            if ($ts) {
                $upd['created_at'] = date('Y-m-d H:i:s', $ts);
                $upd['updated_at'] = !empty($p['date_modified']) && strtotime((string) $p['date_modified']) ? date('Y-m-d H:i:s', strtotime((string) $p['date_modified'])) : date('Y-m-d H:i:s', $ts);
            }
        }
        if (in_array($to, ['delivered', 'returned'], true)) {
            // পুরোনো ডেলিভারি — স্টক আবার কমানো বা কুরিয়ারে পাঠানো হবে না
            $upd['stock_deducted'] = 1;
        }
        if ($upd) {
            DB::update('orders', $upd, ['id' => $res['order_id']]);
        }
        return 'created';
    }
}
