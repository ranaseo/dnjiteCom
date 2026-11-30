<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Services\Couriers\Couriers;

/**
 * ফোন নম্বর ধরে গ্রাহকের ডেলিভারি ইতিহাস ও ঝুঁকি।
 * উৎস: (১) কুরিয়ারের অফিসিয়াল API — সেলারের নিজের কী দিয়ে, ২৪ ঘণ্টা ক্যাশ
 *       (২) DNJ IT eCom-এর সব সেলারের নিজস্ব ডেটা (শুধু সংখ্যা, কারো নাম-ঠিকানা নয়)
 * কুরিয়ারের ডেটায় যে পার্সেল আছে, নিজস্ব ডেটায় সেই কুরিয়ারের পার্সেল আবার গোনা হয় না।
 */
final class FraudService
{
    public const CACHE_HOURS = 24;

    /**
     * @return array{phone:string,delivered:int,returned:int,total:int,rate:?int,level:string,blocked_by:int,sources:array<string,array>,errors:string[]}
     */
    public static function check(int $businessId, string $phone, bool $refresh = false, bool $callCouriers = true): array
    {
        $phone = Phone::normalize($phone) ?? $phone;
        $sources = [];
        $errors = [];
        $queried = [];

        if ($callCouriers) {
            $profile = DB::one('SELECT * FROM phone_profiles WHERE phone = ?', [$phone]);
            foreach (Couriers::configured($businessId) as $key => $driver) {
                $col = $key . '_json';
                $checked = $profile[$key . '_checked_at'] ?? null;
                $fresh = $checked && strtotime($checked) > time() - self::CACHE_HOURS * 3600;
                if ($fresh && !$refresh && !empty($profile[$col])) {
                    $data = json_decode($profile[$col], true);
                } else {
                    $data = $driver->customerHistory($phone);
                    if ($data['ok']) {
                        self::saveProfile($phone, $key, $data);
                    }
                }
                if (is_array($data) && ($data['ok'] ?? false)) {
                    $sources[$key] = ['label' => $driver->label(), 'delivered' => (int) $data['delivered'], 'returned' => (int) $data['cancelled'], 'total' => (int) $data['total'], 'extra' => $data['extra'] ?? []];
                    $queried[] = $key;
                } else {
                    $errors[] = (string) ($data['error'] ?? ($driver->label() . ' থেকে তথ্য আসেনি'));
                }
            }
        }

        // নিজস্ব নেটওয়ার্ক: যে কুরিয়ারের API থেকে তথ্য পেয়েছি সেটা বাদ দিয়ে
        $exclude = $queried ? ' AND s.courier NOT IN (' . implode(',', array_fill(0, count($queried), '?')) . ')' : '';
        $row = DB::one(
            "SELECT
                SUM(CASE WHEN s.status IN ('delivered','partial') THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN s.status = 'returned' THEN 1 ELSE 0 END) AS returned
             FROM shipments s JOIN orders o ON o.id = s.order_id
             WHERE o.recipient_phone = ?$exclude",
            array_merge([$phone], $queried)
        );
        $nd = (int) ($row['delivered'] ?? 0);
        $nr = (int) ($row['returned'] ?? 0);
        $sources['network'] = ['label' => 'DNJ IT eCom নেটওয়ার্ক', 'delivered' => $nd, 'returned' => $nr, 'total' => $nd + $nr, 'extra' => []];

        $blockedBy = (int) DB::value('SELECT COUNT(*) FROM customers WHERE phone = ? AND is_blocked = 1', [$phone]);
        $cancelledHere = (int) DB::value("SELECT COUNT(*) FROM orders WHERE business_id = ? AND recipient_phone = ? AND status = 'cancelled'", [$businessId, $phone]);

        $delivered = array_sum(array_column($sources, 'delivered'));
        $returned = array_sum(array_column($sources, 'returned'));
        $total = $delivered + $returned;
        $rate = $total > 0 ? (int) round($delivered * 100 / $total) : null;

        return [
            'phone' => $phone,
            'delivered' => $delivered,
            'returned' => $returned,
            'total' => $total,
            'rate' => $rate,
            'level' => self::level($businessId, $rate, $blockedBy),
            'blocked_by' => $blockedBy,
            'cancelled_here' => $cancelledHere,
            'sources' => $sources,
            'errors' => $errors,
        ];
    }

    public static function level(int $businessId, ?int $rate, int $blockedBy = 0): string
    {
        $safe = (int) Settings::get($businessId, 'fraud_safe_rate', '80');
        $risky = (int) Settings::get($businessId, 'fraud_risky_rate', '50');
        if ($blockedBy >= 2) {
            return 'risky';
        }
        if ($rate === null) {
            return 'new';
        }
        return $rate >= $safe ? 'safe' : ($rate < $risky ? 'risky' : 'caution');
    }

    public const LEVELS = [
        'safe' => ['নিরাপদ', 'bg-green-100 text-green-800 ring-green-600/20', 'সরাসরি কনফার্ম করতে পারেন'],
        'caution' => ['সাবধান', 'bg-amber-100 text-amber-800 ring-amber-600/20', 'ফোন করে কনফার্ম করুন, দরকারে ডেলিভারি চার্জ অগ্রিম নিন'],
        'risky' => ['ঝুঁকিপূর্ণ', 'bg-rose-100 text-rose-800 ring-rose-600/20', 'অগ্রিম পেমেন্ট ছাড়া পাঠাবেন না'],
        'new' => ['নতুন গ্রাহক', 'bg-sky-100 text-sky-800 ring-sky-600/20', 'কোনো ইতিহাস নেই — সাধারণ কনফার্মেশন'],
    ];

    private static function saveProfile(string $phone, string $courier, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $exists = DB::value('SELECT id FROM phone_profiles WHERE phone = ?', [$phone]);
        $cols = [$courier . '_json' => $json, $courier . '_checked_at' => now(), 'updated_at' => now()];
        if ($exists) {
            DB::update('phone_profiles', $cols, ['id' => $exists]);
        } else {
            DB::insert('phone_profiles', ['phone' => $phone] + $cols);
        }
    }
}
