<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * অনলাইন স্টোরের সেটিংস ও ঠিকানা।
 * ডিফল্ট ঠিকানা: https://shop.dnjit.com/<slug>; নিজের ডোমেইন যুক্ত থাকলে সেটা।
 */
final class StoreService
{
    /** সেটিংসের কী => ডিফল্ট মান */
    public const DEFAULTS = [
        'store_tagline' => '',
        'store_logo' => '',
        'store_favicon' => '',
        'store_color' => '#047857',
        'store_announcement' => '',
        'store_banners' => '[]',
        'store_home_title' => 'সব পণ্য',
        'store_phone' => '',
        'store_whatsapp' => '',
        'store_email' => '',
        'store_address' => '',
        'store_facebook' => '',
        'store_instagram' => '',
        'store_youtube' => '',
        'store_tiktok' => '',
        'store_delivery_inside' => '70',
        'store_delivery_outside' => '130',
        'store_delivery_inside_label' => 'ঢাকা সিটির ভেতরে',
        'store_delivery_outside_label' => 'ঢাকা সিটির বাইরে',
        'store_free_delivery_over' => '0',
        'store_block_out_of_stock' => '0',
        'store_checkout_note' => 'ক্যাশ অন ডেলিভারি — পণ্য হাতে পেয়ে টাকা দিন।',
        'store_footer_text' => '',
        'store_seo_title' => '',
        'store_seo_description' => '',
    ];

    public static function host(): string
    {
        return strtolower((string) env('STORE_HOST', 'shop.dnjit.com'));
    }

    /** @return array<string,string> */
    public static function settings(int $bid): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $d) {
            $out[$k] = (string) Settings::get($bid, $k, $d);
        }
        return $out;
    }

    /** @return array<int,array{image:string,link:string,title:string}> */
    public static function banners(int $bid): array
    {
        $b = json_decode((string) Settings::get($bid, 'store_banners', '[]'), true);
        return is_array($b) ? array_values(array_filter($b, fn($x) => is_array($x) && !empty($x['image']))) : [];
    }

    public static function slugify(string $text, string $fallback = 'item'): string
    {
        $t = mb_strtolower(trim($text));
        // বাংলা অক্ষর রাখি (ব্রাউজার ঠিকই দেখায়), শুধু ফাঁকা/চিহ্ন বদলাই
        $t = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $t) ?? '';
        $t = trim($t, '-');
        return $t !== '' ? mb_substr($t, 0, 120) : $fallback;
    }

    /** একই দোকানে অনন্য স্লাগ */
    public static function uniqueSlug(string $table, int $bid, string $base, ?int $exceptId = null): string
    {
        $slug = $base;
        for ($i = 2; $i < 500; $i++) {
            $exists = DB::value("SELECT id FROM $table WHERE business_id = ? AND slug = ?" . ($exceptId ? ' AND id <> ?' : ''), $exceptId ? [$bid, $slug, $exceptId] : [$bid, $slug]);
            if (!$exists) {
                return $slug;
            }
            $slug = $base . '-' . $i;
        }
        return $base . '-' . bin2hex(random_bytes(3));
    }

    /** দোকানের স্টোরের মূল ঠিকানা (শেষে / ছাড়া) */
    public static function baseUrl(array $business): string
    {
        $domain = DB::value("SELECT host FROM domains WHERE business_id = ? AND status = 'active' ORDER BY id LIMIT 1", [$business['id']]);
        if ($domain) {
            return 'https://' . $domain;
        }
        return 'https://' . self::host() . '/' . $business['store_slug'];
    }

    /** দোকানের নাম থেকে স্টোরের লিংকের প্রস্তাব (ইংরেজি; বাংলা নাম হলে shop-<id>) */
    public static function uniqueSlugForBusiness(string $name, int $bid): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        $base = substr($base, 0, 30);
        if (!self::validSlug($base)) {
            $base = 'shop-' . $bid;
        }
        $slug = $base;
        for ($i = 2; DB::value('SELECT id FROM businesses WHERE store_slug = ? AND id <> ?', [$slug, $bid]); $i++) {
            $slug = $base . '-' . $i;
        }
        return $slug;
    }

    public static function validSlug(string $slug): bool
    {
        // ইংরেজি ছোট হাতের অক্ষর, সংখ্যা, হাইফেন; সিস্টেমের নাম নয়
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]{2,40}$/', $slug)
            && !in_array($slug, ['admin', 'api', 'app', 'www', 'shop', 'store', 'assets', 'login', 'register', 'checkout', 'cart', 'webhook', 'collect', 'cron', 'health', 's'], true);
    }

    /** স্টোর চালু হলে অসম্পূর্ণ চেকআউট ধরার প্রকাশ্য কী (integrations-এ 'store' ধরনের সারি) */
    public static function publicKey(int $bid): string
    {
        $key = DB::value("SELECT public_key FROM integrations WHERE business_id = ? AND type = 'store'", [$bid]);
        if ($key) {
            return (string) $key;
        }
        $key = random_token(15);
        DB::insert('integrations', [
            'business_id' => $bid, 'type' => 'store', 'name' => 'অনলাইন স্টোর', 'token' => random_token(18),
            'public_key' => $key, 'is_active' => 1, 'created_at' => now(),
        ]);
        return $key;
    }
}
