<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * বাইরের সার্ভিসে পাঠানোর সারি।
 * কাজ জমা হয় মূল কাজের সাথে (একই রিকোয়েস্টে), পাঠানো হয় রিকোয়েস্টের শেষে অল্প সময়ের বাজেটে,
 * আর যা বাকি/ব্যর্থ থাকে cron পরে আবার চেষ্টা করে। এতে Meta/Telegram ধীর হলেও প্যানেল আটকায় না।
 * (business_id, kind, ref) অনন্য — একই অর্ডারের একই ইভেন্ট দুবার পাঠানো হয় না।
 */
final class Outbox
{
    public const MAX_ATTEMPTS = 6;

    /** @var array<string,callable(array,int):array{ok:bool,error:?string}> */
    private static array $handlers = [];

    public static function register(string $kind, callable $handler): void
    {
        self::$handlers[$kind] = $handler;
    }

    private static function boot(): void
    {
        if (!self::$handlers) {
            Tracking::registerHandlers();
            Telegram::registerHandler();
            GoogleSheets::registerHandler();
            SiteStatus::registerHandler();
            PhoneNotice::registerHandler();
        }
    }

    public static function push(int $businessId, string $kind, array $payload, ?string $ref = null): bool
    {
        if ($ref !== null && DB::value('SELECT id FROM outbox WHERE business_id = ? AND kind = ? AND ref = ?', [$businessId, $kind, $ref])) {
            return false;
        }
        try {
            DB::insert('outbox', [
                'business_id' => $businessId, 'kind' => $kind, 'ref' => $ref,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'pending', 'attempts' => 0, 'next_at' => now(), 'created_at' => now(),
            ]);
        } catch (\PDOException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return false; // একসাথে দুবার জমা — একটাই থাকবে
            }
            throw $e;
        }
        return true;
    }

    public static function hasDue(): bool
    {
        return (bool) DB::value("SELECT id FROM outbox WHERE status = 'pending' AND next_at <= ? LIMIT 1", [now()]);
    }

    /**
     * বাকি কাজ পাঠায়, সময়ের বাজেট শেষ হলে থামে।
     * @return array{sent:int,failed:int,left:int}
     */
    public static function drain(float $budgetSeconds = 4.0, int $limit = 20): array
    {
        self::boot();
        $start = microtime(true);
        $sent = $failed = 0;
        $rows = DB::all("SELECT * FROM outbox WHERE status = 'pending' AND next_at <= ? ORDER BY id LIMIT " . (int) $limit, [now()]);
        foreach ($rows as $row) {
            if (microtime(true) - $start > $budgetSeconds) {
                break;
            }
            // একই কাজ দুটো রিকোয়েস্ট যেন একসাথে না পাঠায়: আগে "sending" দাবি করি
            $claimed = DB::run("UPDATE outbox SET status = 'sending', attempts = attempts + 1 WHERE id = ? AND status = 'pending'", [$row['id']])->rowCount();
            if ($claimed !== 1) {
                continue;
            }
            $handler = self::$handlers[$row['kind']] ?? null;
            $payload = json_decode((string) $row['payload'], true) ?: [];
            try {
                $r = $handler ? $handler($payload, (int) $row['business_id']) : ['ok' => false, 'error' => 'অজানা ধরন: ' . $row['kind']];
            } catch (\Throwable $e) {
                $r = ['ok' => false, 'error' => $e->getMessage()];
            }
            $attempts = (int) $row['attempts'] + 1;
            if ($r['ok']) {
                DB::update('outbox', ['status' => 'sent', 'sent_at' => now(), 'last_error' => null], ['id' => $row['id']]);
                $sent++;
            } else {
                $final = $attempts >= self::MAX_ATTEMPTS || !empty($r['permanent']);
                DB::update('outbox', [
                    'status' => $final ? 'failed' : 'pending',
                    'last_error' => mb_substr((string) ($r['error'] ?? 'ব্যর্থ'), 0, 250),
                    // ১, ৪, ৯, ১৬, ২৫ মিনিট পরে আবার
                    'next_at' => date('Y-m-d H:i:s', time() + 60 * $attempts * $attempts),
                ], ['id' => $row['id']]);
                $failed++;
            }
        }
        // অনেক আগে "sending"-এ আটকে থাকা (প্রসেস মাঝপথে বন্ধ) কাজ ফেরত সারিতে
        DB::run("UPDATE outbox SET status = 'pending' WHERE status = 'sending' AND next_at < ?", [date('Y-m-d H:i:s', time() - 600)]);
        $left = (int) DB::value("SELECT COUNT(*) FROM outbox WHERE status = 'pending'");
        return ['sent' => $sent, 'failed' => $failed, 'left' => $left];
    }

    /** @return array<int,array<string,mixed>> */
    public static function recent(int $businessId, int $limit = 20): array
    {
        $rows = DB::all('SELECT id, kind, ref, status, attempts, last_error, created_at, sent_at FROM outbox WHERE business_id = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$businessId]);
        // "order:12:delivered" → "DNJ1012 · ডেলিভারি"
        $ids = [];
        foreach ($rows as $r) {
            if (preg_match('/^order:(\d+):/', (string) $r['ref'], $m)) {
                $ids[(int) $m[1]] = true;
            }
        }
        $inv = [];
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            foreach (DB::all("SELECT id, invoice FROM orders WHERE business_id = ? AND id IN ($in)", array_merge([$businessId], array_keys($ids))) as $o) {
                $inv[(int) $o['id']] = $o['invoice'];
            }
        }
        $what = ['confirmed' => 'কনফার্ম', 'delivered' => 'ডেলিভারি', 'tg:new' => 'নতুন অর্ডার', 'tg:cancelled' => 'বাতিল', 'tg:delivered' => 'ডেলিভারি', 'tg:returned' => 'রিটার্ন', 'gs' => 'শিটে আপডেট', 'site' => 'ওয়েবসাইটে আপডেট', 'push' => 'নতুন অর্ডার'];
        foreach ($rows as &$r) {
            $r['label'] = (string) $r['ref'];
            if (preg_match('/^order:(\d+):(.+)$/', (string) $r['ref'], $m)) {
                $k = str_starts_with($m[2], 'gs:') ? 'gs' : (str_starts_with($m[2], 'site:') ? 'site' : $m[2]);
                $r['label'] = ($inv[(int) $m[1]] ?? '#' . $m[1]) . ' · ' . ($what[$k] ?? $m[2]);
            }
        }
        unset($r);
        return $rows;
    }

    public static function retry(int $businessId, int $id): void
    {
        DB::run("UPDATE outbox SET status = 'pending', attempts = 0, next_at = ? WHERE id = ? AND business_id = ? AND status = 'failed'", [now(), $id, $businessId]);
    }
}
