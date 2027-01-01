<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\DB;

/** প্রতিটা ব্যবসার আলাদা সেটিংস (key/value)। গোপন মান এনক্রিপ্ট করে রাখা হয়। */
final class Settings
{
    public const SECRET_KEYS = [
        'steadfast_api_key', 'steadfast_secret_key', 'steadfast_webhook_token',
        'pathao_client_id', 'pathao_client_secret', 'pathao_username', 'pathao_password',
        'pathao_access_token', 'pathao_refresh_token', 'pathao_webhook_secret',
        'sms_api_key',
        'meta_capi_token', 'tiktok_access_token', 'ga4_api_secret', 'telegram_bot_token', 'gsheet_url', 'messenger_page_token', 'messenger_app_secret',
        'awaj_api_token', 'wa_token', 'wa_app_secret', 'fbads_token', 'push_vapid_key',
    ];

    /** @var array<int,array<string,?string>> */
    private static array $cache = [];

    public static function get(int $businessId, string $key, ?string $default = null): ?string
    {
        if (!isset(self::$cache[$businessId])) {
            self::$cache[$businessId] = [];
            foreach (DB::all('SELECT ' . DB::ident('key') . ' AS k, value, encrypted FROM settings WHERE business_id = ?', [$businessId]) as $row) {
                $v = $row['value'];
                if ((int) $row['encrypted'] === 1 && $v !== null && $v !== '') {
                    $v = Crypto::decrypt($v);
                }
                self::$cache[$businessId][$row['k']] = $v;
            }
        }
        $v = self::$cache[$businessId][$key] ?? null;
        return ($v === null || $v === '') ? $default : $v;
    }

    public static function set(int $businessId, string $key, ?string $value): void
    {
        $secret = in_array($key, self::SECRET_KEYS, true);
        $stored = ($secret && $value !== null && $value !== '') ? Crypto::encrypt($value) : $value;
        $exists = DB::value('SELECT id FROM settings WHERE business_id = ? AND ' . DB::ident('key') . ' = ?', [$businessId, $key]);
        if ($exists) {
            DB::update('settings', ['value' => $stored, 'encrypted' => $secret ? 1 : 0, 'updated_at' => now()], ['id' => $exists]);
        } else {
            DB::insert('settings', ['business_id' => $businessId, 'key' => $key, 'value' => $stored, 'encrypted' => $secret ? 1 : 0, 'updated_at' => now()]);
        }
        unset(self::$cache[$businessId]);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    /** ফর্মে দেখানোর জন্য: গোপন মানের শেষ ৪ অক্ষর */
    public static function masked(int $businessId, string $key): string
    {
        $v = self::get($businessId, $key);
        if (!$v) {
            return '';
        }
        return str_repeat('•', 8) . mb_substr($v, -4);
    }
}
