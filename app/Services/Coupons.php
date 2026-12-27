<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** স্টোরের কুপন: কোড যাচাই ও ছাড়ের হিসাব (সবসময় সার্ভারে) */
final class Coupons
{
    public const TYPES = ['percent' => 'শতকরা ছাড়', 'fixed' => 'নির্দিষ্ট টাকা ছাড়', 'delivery' => 'ডেলিভারি ফ্রি'];

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', en_digits($code)) ?? '');
    }

    /** কুপন চালু আছে কি না (চেকআউটে ঘর দেখাব কি না) */
    public static function any(int $bid): bool
    {
        return (bool) DB::value('SELECT id FROM coupons WHERE business_id = ? AND is_active = 1 AND (ends_on IS NULL OR ends_on >= ?) LIMIT 1', [$bid, today()]);
    }

    public static function used(int $bid, string $code, ?string $phone = null): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM orders WHERE business_id = ? AND coupon_code = ? AND status <> 'cancelled'" . ($phone !== null ? ' AND recipient_phone = ?' : ''), $phone !== null ? [$bid, $code, $phone] : [$bid, $code]);
    }

    /** @return array{ok:bool,error?:string,code?:string,discount?:float,free_delivery?:bool} */
    public static function apply(int $bid, string $code, float $subtotal, ?string $phone = null): array
    {
        $code = self::normalize($code);
        $c = $code !== '' ? DB::one('SELECT * FROM coupons WHERE business_id = ? AND code = ? AND is_active = 1', [$bid, $code]) : null;
        $fail = fn(string $m) => ['ok' => false, 'error' => $m];
        if (!$c) {
            return $fail('এই কুপন কোডটা ঠিক নেই');
        }
        if ($c['ends_on'] && substr((string) $c['ends_on'], 0, 10) < today()) {
            return $fail('এই কুপনের মেয়াদ শেষ');
        }
        if ((float) $c['min_order'] > 0 && $subtotal < (float) $c['min_order']) {
            return $fail(sprintf('এই কুপন %s বা তার বেশি কেনাকাটায় চলে', money($c['min_order'])));
        }
        if ((int) $c['usage_limit'] > 0 && self::used($bid, $code) >= (int) $c['usage_limit']) {
            return $fail('এই কুপন আর চালু নেই, সবগুলো ব্যবহার হয়ে গেছে');
        }
        if ((int) $c['once_per_phone'] === 1 && $phone !== null && self::used($bid, $code, $phone) > 0) {
            return $fail('এই নম্বরে কুপনটা আগে ব্যবহার হয়েছে');
        }
        $d = match ($c['type']) {
            'percent' => $subtotal * (float) $c['value'] / 100,
            'fixed' => (float) $c['value'],
            default => 0.0,
        };
        if ($c['type'] === 'percent' && (float) $c['max_discount'] > 0) {
            $d = min($d, (float) $c['max_discount']);
        }
        return ['ok' => true, 'code' => $code, 'discount' => (float) floor(min($d, $subtotal)), 'free_delivery' => $c['type'] === 'delivery'];
    }
}
