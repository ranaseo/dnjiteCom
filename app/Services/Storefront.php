<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\StorefrontController;
use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;

/**
 * কোন রিকোয়েস্ট স্টোরের: host আর path দেখে।
 *  - shop.dnjit.com/<slug>/...      (ডিফল্ট ঠিকানা)
 *  - <যেকোনো host>/s/<slug>/...      (প্রিভিউ — DNS ছাড়াই, যেমন app.dnjit.com/s/<slug>)
 *  - নিজের ডোমেইন (domains টেবিলে চালু)
 * স্টোরে সেশন বা লগইন লাগে না — প্যানেলের থেকে পুরো আলাদা।
 */
final class Storefront
{
    /** @return array{business:array,base:string,path:string,preview:bool}|null */
    public static function detect(Request $req): ?array
    {
        $hostPort = strtolower(trim((string) ($req->header('host') ?? '')));
        $host = explode(':', $hostPort)[0];
        $path = $req->path === '' ? '/' : $req->path;
        $scheme = ($req->header('x-forwarded-proto') === 'https' || ($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : 'http';
        $appHost = strtolower((string) (parse_url((string) env('APP_URL', ''), PHP_URL_HOST) ?? ''));

        if ($host === StoreService::host() || preg_match('#^/s/([a-z0-9-]+)(/.*)?$#', $path)) {
            if (!preg_match('#^/(?:s/)?([a-z0-9-]+)(/.*)?$#', $path, $m)) {
                return ['business' => [], 'base' => '', 'path' => '/', 'preview' => false]; // shop.dnjit.com/ নিজে
            }
            $prefix = str_starts_with($path, '/s/') ? '/s/' . $m[1] : '/' . $m[1];
            $b = DB::one('SELECT * FROM businesses WHERE store_slug = ?', [$m[1]]);
            return ['business' => $b ?? [], 'base' => $scheme . '://' . $hostPort . $prefix, 'path' => $m[2] ?? '/', 'preview' => str_starts_with($path, '/s/')];
        }
        // প্যানেলের host বা লোকাল — স্টোর নয়
        if ($host === '' || $host === $appHost || in_array($host, ['localhost', '127.0.0.1', 'test.local'], true) || str_ends_with($host, '.vercel.app')) {
            return null;
        }
        $d = DB::one("SELECT * FROM domains WHERE host = ? AND status = 'active'", [$host]);
        if (!$d && str_starts_with($host, 'www.')) {
            $d = DB::one("SELECT * FROM domains WHERE host = ? AND status = 'active'", [substr($host, 4)]);
        }
        if (!$d && !str_starts_with($host, 'www.')) {
            $d = DB::one("SELECT * FROM domains WHERE host = ? AND status = 'active'", ['www.' . $host]);
        }
        if (!$d) {
            return null;
        }
        $b = DB::one('SELECT * FROM businesses WHERE id = ?', [$d['business_id']]);
        return ['business' => $b ?? [], 'base' => $scheme . '://' . $hostPort, 'path' => $path, 'preview' => false];
    }

    public static function handle(Request $req, array $ctx): Response
    {
        $c = new StorefrontController($req, $ctx);
        try {
            if (!$ctx['business']) {
                return $c->notFoundStore();
            }
            if (!(int) $ctx['business']['store_enabled'] || !Plans::storeOpen($ctx['business'])) {
                return $c->closed();
            }
            $p = rtrim($ctx['path'], '/') ?: '/';
            $get = $req->method === 'GET' || $req->method === 'HEAD';
            return match (true) {
                $get && $p === '/' => $c->home(),
                $get && $p === '/search' => $c->search(),
                $get && $p === '/cart' => $c->cart(),
                $get && $p === '/checkout' => $c->checkoutForm(),
                $req->method === 'POST' && $p === '/checkout' => $c->checkout(),
                $get && $p === '/track' => $c->track(),
                $get && $p === '/sitemap.xml' => $c->sitemap(),
                $get && $p === '/robots.txt' => $c->robots(),
                $get && $p === '/api/products' => $c->productsJson(),
                $get && $p === '/api/coupon' => $c->couponJson(),
                $get && (bool) preg_match('#^/l/([^/]+)$#', $p, $m) => $c->landing(rawurldecode($m[1])),
                $get && $p === '/api/again' => $c->againJson(),
                $get && (bool) preg_match('#^/p/([^/]+)$#', $p, $m) => $c->product(rawurldecode($m[1])),
                $get && (bool) preg_match('#^/c/([^/]+)$#', $p, $m) => $c->category(rawurldecode($m[1])),
                $get && (bool) preg_match('#^/page/([^/]+)$#', $p, $m) => $c->page(rawurldecode($m[1])),
                $get && (bool) preg_match('#^/order/([A-Za-z0-9_-]{16,40})$#', $p, $m) => $c->orderPlaced($m[1]),
                default => $c->notFound(),
            };
        } catch (HttpError $e) {
            return $e->status === 404 ? $c->notFound() : new Response('Error', $e->status);
        } catch (\Throwable $e) {
            error_log(sprintf('[store] %s: %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));
            return new Response('দুঃখিত, একটা সমস্যা হয়েছে। একটু পরে আবার চেষ্টা করুন।', 500, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }
}
