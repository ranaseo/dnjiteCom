<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * SaaS প্ল্যান, মেয়াদ ও সীমা। দাম আর সীমা প্ল্যাটফর্ম মালিক /admin/plans থেকে ঠিক করেন।
 *  - বিলিং চালু না করা পর্যন্ত কারও ওপর কোনো সীমা বা মেয়াদ নেই, হোমপেজে দামও দেখায় না।
 *  - plan = 'free' মানে প্ল্যাটফর্মের নিজের দোকান: কখনো সীমা নেই।
 *  - সীমা পেরোলে নতুন জিনিস যোগ আটকায়; অর্ডার আসা কখনো প্ল্যানের সীমায় আটকায় না।
 */
final class Plans
{
    /** প্ল্যাটফর্মের সেটিংস settings টেবিলে business_id = 0 হিসেবে থাকে */
    public const PLATFORM = 0;
    public const KEYS = ['p1', 'p2', 'p3'];

    public const FEATURES = [
        'domain' => 'নিজের ডোমেইন',
        'incomplete' => 'অসম্পূর্ণ অর্ডার',
        'coupon' => 'কুপন',
        'fraud' => 'ফ্রড চেক',
        'messenger' => 'মেসেঞ্জার অর্ডার (Meta অনুমোদনের পর)',
        'reports' => 'লাভ-ক্ষতি ও হিসাব',
    ];

    public const LIMITS = ['products' => 'পণ্য', 'staff' => 'টিমের সদস্য', 'landing' => 'ল্যান্ডিং পেজ'];

    /** কোন ঠিকানা কোন ফিচারের */
    private const FEATURE_PATHS = [
        '/store/domains' => 'domain', '/incomplete-orders' => 'incomplete', '/store/coupons' => 'coupon',
        '/fraud' => 'fraud', '/api/fraud' => 'fraud', '/messenger' => 'messenger', '/accounting' => 'reports', '/reports' => 'reports',
    ];

    /** মেয়াদ শেষ হলেও যেসব POST চলে */
    private const ALWAYS = ['/billing', '/logout', '/lang', '/business', '/profile', '/admin'];

    private const DEFAULTS = [
        'p1' => ['name' => 'শুরু', 'tagline' => 'নতুন পেজ আর ছোট দোকান', 'products' => 100, 'staff' => 2, 'landing' => 3, 'features' => ['domain', 'coupon', 'incomplete']],
        'p2' => ['name' => 'ব্যবসা', 'tagline' => 'রোজ অর্ডার আসে এমন দোকান', 'products' => 500, 'staff' => 5, 'landing' => 20, 'features' => ['domain', 'coupon', 'incomplete', 'fraud', 'messenger', 'reports']],
        'p3' => ['name' => 'বড় টিম', 'tagline' => 'অনেক পণ্য আর কয়েকজনের টিম', 'products' => null, 'staff' => null, 'landing' => null, 'features' => ['domain', 'coupon', 'incomplete', 'fraud', 'messenger', 'reports']],
    ];

    public static function setting(string $key, string $default = ''): string
    {
        return (string) Settings::get(self::PLATFORM, 'platform_' . $key, $default);
    }

    public static function billingOn(): bool
    {
        return self::setting('billing_on', '0') === '1';
    }

    public static function trialDays(): int
    {
        return max(0, (int) self::setting('trial_days', '7'));
    }

    public static function graceDays(): int
    {
        return max(0, (int) self::setting('grace_days', '3'));
    }

    /** @return array<string,array{name:string,tagline:string,month:float,year:float,products:?int,staff:?int,landing:?int,features:array<int,string>}> */
    public static function all(): array
    {
        $saved = json_decode(self::setting('plans', '{}'), true);
        $out = [];
        foreach (self::DEFAULTS as $k => $d) {
            $p = is_array($saved[$k] ?? null) ? $saved[$k] : [];
            $out[$k] = array_merge(['month' => 0.0, 'year' => 0.0], $d, array_intersect_key($p, $d + ['month' => 1, 'year' => 1]));
        }
        return $out;
    }

    /** যেগুলোর মাসিক দাম দেওয়া আছে শুধু সেগুলো বিক্রি হয় */
    public static function onSale(): array
    {
        return array_filter(self::all(), fn($p) => (float) $p['month'] > 0);
    }

    /** @return array<string,string> bKash/Nagad নম্বর */
    public static function payTo(): array
    {
        return array_filter(['bkash' => self::setting('bkash'), 'nagad' => self::setting('nagad')]);
    }

    public static function price(array $plan, int $months): float
    {
        return $months === 12 ? (float) $plan['year'] : (float) $plan['month'];
    }

    /**
     * @return array{status:string,plan:?array,name:string,expires:?string,days:?int,limits:array<string,?int>,features:array<int,string>}
     * status: free (সীমা নেই), trial, active, grace (মেয়াদ শেষ, কয়েক দিন ছাড়), expired
     */
    public static function state(array $b): array
    {
        $none = ['products' => null, 'staff' => null, 'landing' => null];
        $key = (string) ($b['plan'] ?? 'free');
        $all = self::all();
        $free = ['status' => 'free', 'plan' => null, 'name' => 'সীমাহীন', 'expires' => null, 'days' => null, 'limits' => $none, 'features' => array_keys(self::FEATURES)];
        if (!self::billingOn() || $key === 'free' || ($key !== 'trial' && !isset($all[$key]))) {
            return $free;
        }
        $exp = $b['plan_expires_at'] ?? null;
        $left = $exp ? strtotime((string) $exp) - time() : null;
        if ($key === 'trial') {
            $out = ['status' => $left !== null && $left <= 0 ? 'expired' : 'trial', 'name' => 'ফ্রি ট্রায়াল'] + $free;
        } else {
            $p = $all[$key];
            $status = $left === null || $left > 0 ? 'active' : (-$left <= self::graceDays() * 86400 ? 'grace' : 'expired');
            $out = ['status' => $status, 'plan' => $p, 'name' => $p['name'], 'limits' => ['products' => $p['products'], 'staff' => $p['staff'], 'landing' => $p['landing']], 'features' => $p['features']] + $free;
        }
        $out['expires'] = $exp;
        $out['days'] = $left === null ? null : (int) ceil($left / 86400);
        return $out;
    }

    private static function count(int $bid, string $what): int
    {
        return (int) match ($what) {
            'products' => DB::value('SELECT COUNT(*) FROM products WHERE business_id = ? AND is_active = 1', [$bid]),
            'staff' => DB::value('SELECT COUNT(*) FROM business_user WHERE business_id = ?', [$bid]),
            'landing' => DB::value('SELECT COUNT(*) FROM landing_pages WHERE business_id = ?', [$bid]),
        };
    }

    /** @return array<string,int> */
    public static function usage(int $bid): array
    {
        return array_map(fn($k) => self::count($bid, $k), array_combine(array_keys(self::LIMITS), array_keys(self::LIMITS)));
    }

    /** নতুন একটা যোগ করার আগে ডাকা হয়; সীমায় পৌঁছালে পরিষ্কার বার্তা */
    public static function ensureRoom(int $bid, string $what): void
    {
        if (!self::billingOn()) {
            return;
        }
        $b = DB::one('SELECT plan, plan_expires_at FROM businesses WHERE id = ?', [$bid]) ?? [];
        $max = self::state($b)['limits'][$what];
        if ($max !== null && self::count($bid, $what) >= $max) {
            throw new \InvalidArgumentException(sprintf('আপনার প্ল্যানে সর্বোচ্চ %sটা %s রাখা যায়। আরও লাগলে "প্ল্যান ও বিল" থেকে বড় প্ল্যান নিন।', bn($max), self::LIMITS[$what]));
        }
    }

    /** এই পাতা প্ল্যানে না থাকলে ফিচারের নাম, নইলে null */
    public static function missingFeature(array $state, string $path): ?string
    {
        foreach (self::FEATURE_PATHS as $prefix => $f) {
            if (($path === $prefix || str_starts_with($path, $prefix . '/')) && !in_array($f, $state['features'], true)) {
                return self::FEATURES[$f];
            }
        }
        return null;
    }

    public static function mayPostWhenExpired(string $path): bool
    {
        foreach (self::ALWAYS as $p) {
            if ($path === $p || str_starts_with($path, $p . '/')) {
                return true;
            }
        }
        return false;
    }

    /** স্টোর খোলা থাকবে? মেয়াদ শেষ হলে বন্ধ, যাতে কেউ দেখার নেই এমন অর্ডার না জমে */
    public static function storeOpen(array $b): bool
    {
        return ($b['status'] ?? '') === 'active' && self::state($b)['status'] !== 'expired';
    }

    public static function trialEnds(): string
    {
        return date('Y-m-d H:i:s', time() + self::trialDays() * 86400);
    }

    /** সেলারের পাঠানো পেমেন্ট জমা */
    public static function submit(int $bid, int $userId, string $planKey, int $months, string $method, string $sender, string $trx): int
    {
        $plan = self::onSale()[$planKey] ?? null;
        if (!self::billingOn() || !$plan) {
            throw new \InvalidArgumentException('প্ল্যান বাছাই করুন');
        }
        $months = $months === 12 ? 12 : 1;
        $amount = self::price($plan, $months);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('এই প্ল্যানে বছরের হিসাব চালু নেই, মাসিক বাছুন');
        }
        if (!isset(self::payTo()[$method])) {
            throw new \InvalidArgumentException('কোথায় টাকা পাঠিয়েছেন (bKash/Nagad) বাছাই করুন');
        }
        $trx = strtoupper(preg_replace('/\s+/', '', $trx) ?? '');
        if (!CheckoutRules::validTrx($trx)) {
            throw new \InvalidArgumentException('Transaction ID (TrxID) ঠিকমতো লিখুন, ৮–১২ অক্ষর/সংখ্যা');
        }
        if (DB::value('SELECT id FROM plan_payments WHERE trx = ?', [$trx])) {
            throw new \InvalidArgumentException('এই TrxID আগেই জমা হয়েছে');
        }
        if ((int) DB::value("SELECT COUNT(*) FROM plan_payments WHERE business_id = ? AND status = 'pending'", [$bid]) >= 3) {
            throw new \InvalidArgumentException('আগের পেমেন্টগুলো এখনো যাচাই হচ্ছে, একটু অপেক্ষা করুন');
        }
        return DB::insert('plan_payments', [
            'business_id' => $bid, 'plan' => $planKey, 'months' => $months, 'amount' => $amount, 'method' => $method,
            'sender' => Phone::normalize($sender), 'trx' => $trx, 'status' => 'pending', 'created_by' => $userId, 'created_at' => now(),
        ]);
    }

    /**
     * পেমেন্ট অনুমোদন: চলতি মেয়াদ থাকলে তার পরে যোগ হয়। প্ল্যান বদলালে বাকি দিনের টাকা নতুন প্ল্যানের দিনে বদলায়।
     * দুবার চাপলেও একবারই যোগ হয়।
     */
    public static function approve(int $paymentId): array
    {
        return DB::transaction(function () use ($paymentId) {
            $pay = DB::one('SELECT * FROM plan_payments WHERE id = ?', [$paymentId]);
            if (!$pay || DB::update('plan_payments', ['status' => 'approved', 'decided_at' => now()], ['id' => $paymentId, 'status' => 'pending']) !== 1) {
                throw new \InvalidArgumentException('এই পেমেন্টের সিদ্ধান্ত আগেই নেওয়া হয়েছে');
            }
            $b = DB::one('SELECT * FROM businesses WHERE id = ?', [$pay['business_id']]) ?? throw new \RuntimeException('দোকান পাওয়া যায়নি');
            $until = self::extend($b, (string) $pay['plan'], (int) $pay['months']);
            DB::update('businesses', ['plan' => $pay['plan'], 'plan_expires_at' => $until, 'updated_at' => now()], ['id' => $b['id']]);
            DB::update('plan_payments', ['expires_at' => $until], ['id' => $paymentId]);
            return ['business' => $b, 'until' => $until];
        });
    }

    public static function extend(array $b, string $newPlan, int $months): string
    {
        $all = self::all();
        $left = max(0, strtotime((string) ($b['plan_expires_at'] ?? '')) - time());
        $old = (string) $b['plan'];
        if ($left > 0 && $old !== $newPlan && isset($all[$old]) && (float) $all[$newPlan]['month'] > 0) {
            $left = (int) floor($left * (float) $all[$old]['month'] / (float) $all[$newPlan]['month']);
        }
        return date('Y-m-d H:i:s', (int) strtotime('+' . $months . ' months', time() + $left));
    }
}
