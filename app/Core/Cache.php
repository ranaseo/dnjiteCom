<?php
declare(strict_types=1);

namespace App\Core;

/** ছোট key-value ক্যাশ ডেটাবেসে (যেমন Pathao-র শহর/জোনের তালিকা) */
final class Cache
{
    public static function remember(string $key, int $seconds, callable $fn): mixed
    {
        $row = DB::one('SELECT value, expires_at FROM cache WHERE ' . DB::ident('key') . ' = ?', [$key]);
        if ($row && (int) $row['expires_at'] > time()) {
            return json_decode((string) $row['value'], true);
        }
        $value = $fn();
        if ($value !== null && $value !== [] && $value !== false) {
            self::put($key, $value, $seconds);
        }
        return $value;
    }

    public static function get(string $key): mixed
    {
        $row = DB::one('SELECT value, expires_at FROM cache WHERE ' . DB::ident('key') . ' = ?', [$key]);
        return $row && (int) $row['expires_at'] > time() ? json_decode((string) $row['value'], true) : null;
    }

    /**
     * সময়ের জানালায় কতবার হলো (রেট লিমিট)। এবারেরটা গুনে মোট সংখ্যা ফেরত দেয়।
     */
    public static function hit(string $key, int $windowSeconds): int
    {
        $now = time();
        $list = array_values(array_filter((array) (self::get($key) ?? []), fn($t) => is_int($t) && $t > $now - $windowSeconds));
        $list[] = $now;
        self::put($key, $list, $windowSeconds);
        return count($list);
    }

    public static function forget(string $key): void
    {
        DB::run('DELETE FROM cache WHERE ' . DB::ident('key') . ' = ?', [$key]);
    }

    public static function put(string $key, mixed $value, int $seconds): void
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);
        DB::run('DELETE FROM cache WHERE ' . DB::ident('key') . ' = ?', [$key]);
        DB::run('INSERT INTO cache (' . DB::ident('key') . ', value, expires_at) VALUES (?, ?, ?)', [$key, $json, time() + $seconds]);
    }
}
