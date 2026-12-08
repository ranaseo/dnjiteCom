<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * স্টোরের নিজের ডোমেইন।
 * VERCEL_API_TOKEN + VERCEL_PROJECT_ID (+ VERCEL_TEAM_ID) থাকলে ডোমেইন নিজে থেকেই Vercel-এ যোগ ও যাচাই হয়;
 * না থাকলে "প্ল্যাটফর্ম অ্যাডমিনের অপেক্ষায়" থাকে।
 */
final class DomainService
{
    public const STATUSES = ['pending' => 'DNS-এর অপেক্ষায়', 'active' => 'চালু', 'manual' => 'অ্যাডমিনের অপেক্ষায়', 'error' => 'সমস্যা'];

    public static function normalize(string $host): ?string
    {
        $h = strtolower(trim($host));
        $h = preg_replace('#^https?://#', '', $h) ?? '';
        $h = rtrim(explode('/', $h)[0], '.');
        if (!preg_match('/^(?=.{4,190}$)([a-z0-9](-*[a-z0-9])*\.)+[a-z]{2,}$/', $h)) {
            return null;
        }
        // প্ল্যাটফর্মের নিজের ডোমেইন (dnjit.com ও তার সাবডোমেইন) কেউ নিতে পারবে না
        if ($h === 'dnjit.com' || str_ends_with($h, '.dnjit.com') || $h === StoreService::host()) {
            return null;
        }
        return $h;
    }

    private static function api(): ?array
    {
        $token = (string) env('VERCEL_API_TOKEN', '');
        $project = (string) env('VERCEL_PROJECT_ID', '');
        if ($token === '' || $project === '') {
            return null;
        }
        $team = (string) env('VERCEL_TEAM_ID', '');
        return ['token' => $token, 'project' => $project, 'q' => $team !== '' ? '?teamId=' . rawurlencode($team) : ''];
    }

    public static function add(int $businessId, string $input): array
    {
        $host = self::normalize($input) ?? throw new \InvalidArgumentException('ডোমেইন ঠিক নেই — যেমন www.myshop.com বা myshop.com');
        if (DB::value('SELECT id FROM domains WHERE host = ?', [$host])) {
            throw new \InvalidArgumentException('এই ডোমেইন আগে থেকেই একটা স্টোরে যুক্ত');
        }
        $id = DB::insert('domains', ['business_id' => $businessId, 'host' => $host, 'status' => 'pending', 'created_at' => now()]);
        $api = self::api();
        if (!$api) {
            DB::update('domains', ['status' => 'manual'], ['id' => $id]);
            return DB::one('SELECT * FROM domains WHERE id = ?', [$id]);
        }
        $r = HttpClient::request('POST', "https://api.vercel.com/v10/projects/{$api['project']}/domains{$api['q']}", ['Authorization' => 'Bearer ' . $api['token']], ['name' => $host], 20);
        if ($r['status'] >= 300 && ($r['json']['error']['code'] ?? '') !== 'domain_already_in_use_by_project') {
            DB::update('domains', ['status' => 'error', 'last_error' => mb_substr((string) ($r['json']['error']['message'] ?? 'HTTP ' . $r['status']), 0, 250)], ['id' => $id]);
        }
        return self::check($id);
    }

    /** Vercel থেকে DNS ঠিক আছে কি না দেখে অবস্থা হালনাগাদ */
    public static function check(int $id): array
    {
        $d = DB::one('SELECT * FROM domains WHERE id = ?', [$id]) ?? throw new \RuntimeException('ডোমেইন পাওয়া যায়নি');
        $api = self::api();
        if (!$api || $d['status'] === 'error') {
            return $d;
        }
        $r = HttpClient::request('GET', 'https://api.vercel.com/v6/domains/' . rawurlencode($d['host']) . '/config' . $api['q'], ['Authorization' => 'Bearer ' . $api['token']], null, 20);
        if ($r['status'] === 200 && isset($r['json']['misconfigured'])) {
            $ok = $r['json']['misconfigured'] === false;
            DB::update('domains', ['status' => $ok ? 'active' : 'pending', 'last_error' => null, 'verified_at' => $ok ? ($d['verified_at'] ?? now()) : null], ['id' => $id]);
        }
        return DB::one('SELECT * FROM domains WHERE id = ?', [$id]);
    }

    public static function remove(int $businessId, int $id): void
    {
        $d = DB::one('SELECT * FROM domains WHERE id = ? AND business_id = ?', [$id, $businessId]);
        if (!$d) {
            return;
        }
        if ($api = self::api()) {
            HttpClient::request('DELETE', "https://api.vercel.com/v9/projects/{$api['project']}/domains/" . rawurlencode($d['host']) . $api['q'], ['Authorization' => 'Bearer ' . $api['token']], null, 20);
        }
        DB::run('DELETE FROM domains WHERE id = ?', [$id]);
    }

    /** গ্রাহককে কী DNS রেকর্ড বসাতে হবে */
    public static function dnsHelp(string $host): array
    {
        $apex = substr_count($host, '.') === 1;
        return $apex
            ? ['type' => 'A', 'name' => '@', 'value' => '76.76.21.21']
            : ['type' => 'CNAME', 'name' => explode('.', $host)[0], 'value' => 'cname.vercel-dns.com'];
    }
}
