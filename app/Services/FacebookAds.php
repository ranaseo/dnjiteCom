<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * ফেসবুক অ্যাড অ্যাকাউন্টের প্রতিদিনের খরচ নিজে থেকে "বিজ্ঞাপন খরচ"-এ আনা (Marketing API, শুধু ads_read)।
 * প্রতি অ্যাকাউন্টে প্রতিদিন একটা সারি (source = meta), সেদিনের ডলার রেট আর বাড়তি ফি দিয়ে টাকায়।
 * Meta আগের কয়েক দিনের খরচ একটু বদলাতে পারে, তাই প্রতিবার শেষ কয়েক দিন আবার আনা হয়।
 */
final class FacebookAds
{
    private const GRAPH = 'https://graph.facebook.com/v25.0';
    private const EVERY = 3300; // cron ৩০ মিনিট পরপর, খরচ আনি ঘণ্টায় একবার

    /** @return list<array{id:string,name:string,currency:string,tz:string}> */
    public static function accounts(int $bid): array
    {
        $a = json_decode((string) Settings::get($bid, 'fbads_accounts', '[]'), true);
        return is_array($a) ? array_values($a) : [];
    }

    public static function connected(int $bid): bool
    {
        return Settings::get($bid, 'fbads_token', '') !== '' && self::accounts($bid) !== [];
    }

    private static function api(string $token, string $path, int $timeout = 12): array
    {
        return HttpClient::request('GET', self::GRAPH . $path, ['Authorization' => 'Bearer ' . $token], null, $timeout);
    }

    /**
     * একই মালিকের অন্য যে দোকানে টোকেন আছে। এক টোকেনেই সব দোকানের অ্যাকাউন্ট দেখা যায়, তাই আবার বানাতে হয় না।
     * শুধু যে দোকানের মালিক তিনি নিজে; কর্মী হলে টোকেন ধার নেওয়া যায় না।
     * @return array<int,array{name:string,accounts:list<string>}>
     */
    public static function donors(int $bid, int $userId): array
    {
        $out = [];
        foreach (\App\Core\Auth::businesses($userId) as $s) {
            $id = (int) $s['id'];
            if ($id !== $bid && $s['role'] === 'owner' && Settings::get($id, 'fbads_token', '') !== '') {
                $out[$id] = ['name' => (string) $s['name'], 'accounts' => array_column(self::accounts($id), 'id')];
            }
        }
        return $out;
    }

    /** টোকেনে যে যে অ্যাকাউন্ট দেখা যায়। @return list<array{id:string,name:string,currency:string,tz:string}> */
    public static function available(string $token): array
    {
        $r = self::api($token, '/me/adaccounts?fields=account_id,name,currency,timezone_name&limit=200');
        if ($r['status'] !== 200) {
            throw new \RuntimeException(self::explain($r));
        }
        return array_values(array_map(fn($a) => [
            'id' => (string) $a['account_id'], 'name' => mb_substr((string) ($a['name'] ?? $a['account_id']), 0, 100),
            'currency' => (string) ($a['currency'] ?? ''), 'tz' => (string) ($a['timezone_name'] ?? ''),
        ], array_filter((array) ($r['json']['data'] ?? []), fn($a) => !empty($a['account_id']))));
    }

    /** @return array{ok:bool,error:?string,days:int} */
    public static function sync(int $bid, int $days = 4): array
    {
        $token = (string) Settings::get($bid, 'fbads_token', '');
        $from = date('Y-m-d', strtotime('-' . (max(1, min(90, $days)) - 1) . ' days'));
        $n = 0;
        $error = null;
        foreach (self::accounts($bid) as $a) {
            $r = self::api($token, '/act_' . $a['id'] . '/insights?level=account&time_increment=1&fields=spend&limit=100&time_range=' . rawurlencode((string) json_encode(['since' => $from, 'until' => today()])), 20);
            if ($r['status'] !== 200 || !is_array($r['json']['data'] ?? null)) {
                $error = $a['name'] . ': ' . self::explain($r);
                continue;
            }
            $seen = [];
            foreach ($r['json']['data'] as $d) {
                $day = (string) ($d['date_start'] ?? '');
                $spend = round((float) ($d['spend'] ?? 0), 2);
                if ($spend <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                    continue;
                }
                $rate = $a['currency'] === 'USD' ? self::rate($bid, $day) : 1.0;
                if ($rate === null) {
                    $error = 'ডলার রেট দেওয়া নেই, "হিসাব সেটিংস" থেকে রেট দিন';
                    break 2;
                }
                $fee = AccountingService::feePercent($bid);
                $row = ['spent_on' => $day, 'platform' => 'facebook', 'campaign' => $a['name'], 'amount' => $spend, 'currency' => $a['currency'], 'rate' => $rate, 'fee_percent' => $fee, 'amount_bdt' => round($spend * $rate * (1 + $fee / 100), 2)];
                $ref = $a['id'] . ':' . $day;
                $id = DB::value('SELECT id FROM ad_spends WHERE business_id = ? AND ref = ?', [$bid, $ref]);
                if ($id) {
                    DB::update('ad_spends', $row, ['id' => $id]);
                } else {
                    try {
                        DB::insert('ad_spends', $row + ['business_id' => $bid, 'source' => 'meta', 'ref' => $ref, 'created_at' => now()]);
                    } catch (\PDOException $e) {
                        if (!str_starts_with((string) $e->getCode(), '23')) {
                            throw $e; // একসাথে দুবার আনা হলে একটাই থাকে
                        }
                    }
                }
                $seen[] = $ref;
                $n++;
            }
            // Meta যে দিনের খরচ শূন্য করে দিয়েছে
            foreach (DB::all("SELECT id, ref FROM ad_spends WHERE business_id = ? AND source = 'meta' AND spent_on >= ? AND ref LIKE ?", [$bid, $from, $a['id'] . ':%']) as $old) {
                if (!in_array($old['ref'], $seen, true)) {
                    DB::delete('ad_spends', ['id' => $old['id']]);
                }
            }
        }
        Settings::set($bid, 'fbads_synced_at', now());
        Settings::set($bid, 'fbads_error', $error);
        return ['ok' => $error === null, 'error' => $error, 'days' => $n];
    }

    /** সেদিনের রেট; রেট লেখা শুরুর আগের দিন হলে প্রথম রেটটাই */
    private static function rate(int $bid, string $day): ?float
    {
        $r = AccountingService::rateOn($bid, $day) ?? DB::value('SELECT rate FROM fx_rates WHERE business_id = ? ORDER BY effective_on LIMIT 1', [$bid]);
        return $r ? (float) $r : null;
    }

    /** cron: যাদের খরচ আনার সময় হয়েছে */
    public static function runDue(float $budget = 20.0): int
    {
        $start = microtime(true);
        $n = 0;
        foreach (DB::all('SELECT business_id FROM settings WHERE ' . DB::ident('key') . " = 'fbads_accounts' AND value IS NOT NULL AND value NOT IN ('', '[]') ORDER BY business_id") as $r) {
            $bid = (int) $r['business_id'];
            if (microtime(true) - $start > $budget) {
                break;
            }
            $last = (string) Settings::get($bid, 'fbads_synced_at', '');
            if (self::connected($bid) && ($last === '' || strtotime($last) < time() - self::EVERY)) {
                try {
                    self::sync($bid);
                    $n++;
                } catch (\Throwable $e) {
                    error_log('[fbads] ' . $e->getMessage());
                }
            }
        }
        return $n;
    }

    /** যে দিনগুলোতে হাতে লেখা ফেসবুক খরচও আছে (দুবার গোনা হচ্ছে) */
    public static function overlapDays(int $bid): int
    {
        return (int) DB::value("SELECT COUNT(DISTINCT m.spent_on) FROM ad_spends m WHERE m.business_id = ? AND m.source = 'meta' AND EXISTS (SELECT 1 FROM ad_spends h WHERE h.business_id = m.business_id AND h.spent_on = m.spent_on AND h.platform = 'facebook' AND h.source IS NULL)", [$bid]);
    }

    public static function explain(array $r): string
    {
        $err = (array) ($r['json']['error'] ?? []);
        $code = (int) ($err['code'] ?? 0);
        $msg = (string) ($err['error_user_msg'] ?? $err['message'] ?? '');
        $bn = match (true) {
            $r['status'] === 0 => 'ফেসবুকের সাথে যোগাযোগ হয়নি, আবার চেষ্টা করুন',
            $code === 190 => 'টোকেনের মেয়াদ শেষ বা টোকেন ঠিক নেই',
            in_array($code, [10, 200, 273, 294], true) => 'টোকেনে এই অ্যাড অ্যাকাউন্ট দেখার অনুমতি (ads_read) নেই',
            in_array($code, [4, 17, 32, 613, 80000, 80004], true) => 'ফেসবুক একটু পরে আবার চেষ্টা করতে বলেছে',
            default => 'ফেসবুক জানিয়েছে',
        };
        return mb_substr($bn . ($msg !== '' ? ' (' . $msg . ')' : ''), 0, 250);
    }
}
