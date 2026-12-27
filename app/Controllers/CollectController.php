<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Services\IncompleteService;

/**
 * ওয়েবসাইটের ব্রাউজার থেকে অসম্পূর্ণ চেকআউটের তথ্য আসে (প্রকাশ্য, লগইন ছাড়া)।
 * কী (public_key) শুধু কোন স্টোর তা চেনায়; এখান দিয়ে শুধু "অসম্পূর্ণ অর্ডার" তালিকায় লেখা যায়, আর কিছু না।
 */
final class CollectController
{
    // ব্রাউজার sendBeacon দিয়ে text/plain পাঠায় — preflight লাগে না, শুধু Origin অনুমতি
    private const CORS = ['Access-Control-Allow-Origin' => '*'];

    /** ওয়েবসাইটে বসানো স্ক্রিপ্ট ফাইল: /collect/<key>.js */
    public function script(Request $req, string $file): Response
    {
        $key = preg_match('/^([A-Za-z0-9_-]{8,80})\.js$/', $file, $m) ? $m[1] : '';
        $ok = $key !== '' && DB::value("SELECT id FROM integrations WHERE public_key = ? AND type = 'woocommerce' AND is_active = 1", [$key]);
        return new Response($ok ? IncompleteService::script($key) : '/* off */', 200, self::CORS + ['Content-Type' => 'application/javascript; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=86400']);
    }

    public function checkout(Request $req, string $key): Response
    {
        $int = DB::one("SELECT * FROM integrations WHERE public_key = ? AND type IN ('woocommerce', 'store') AND is_active = 1", [$key]);
        if (!$int || strlen($req->raw) > 20000) {
            return new Response('', 204, self::CORS);
        }
        $ip = (string) ($req->header('x-forwarded-for') ?? ($_SERVER['REMOTE_ADDR'] ?? ''));
        $ip = trim(explode(',', $ip)[0]);
        // এক আইপি থেকে মিনিটে অনেক নতুন এন্ট্রি = স্প্যাম, চুপচাপ বাদ
        if ($ip !== '' && (int) DB::value('SELECT COUNT(*) FROM incomplete_orders WHERE ip = ? AND created_at >= ?', [$ip, date('Y-m-d H:i:s', time() - 60)]) >= 20) {
            return new Response('', 204, self::CORS);
        }
        $data = json_decode($req->raw, true);
        if (is_array($data)) {
            IncompleteService::record($int, $data, $ip ?: null);
        }
        return new Response('', 204, self::CORS);
    }
}
