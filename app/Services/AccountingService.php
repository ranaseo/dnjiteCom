<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

/**
 * মার্কেটিং ও হিসাব: ডলার রেট (তারিখভিত্তিক), বিজ্ঞাপন খরচ টাকায়, আর কখন বিক্রি গণ্য হবে।
 */
final class AccountingService
{
    public const SALE_BASIS = [
        'delivered' => 'ডেলিভারি হলে (সবচেয়ে নিশ্চিত)',
        'confirmed' => 'কনফার্ম ও তার পরের সব',
        'placed' => 'অর্ডার হলেই (বাতিল/রিটার্ন বাদে)',
    ];

    public const PLATFORMS = ['facebook' => 'Facebook/Instagram', 'tiktok' => 'TikTok', 'google' => 'Google', 'other' => 'অন্যান্য'];

    public const CURRENCIES = ['USD' => 'USD ($)', 'BDT' => 'BDT (৳)'];

    public static function saleBasis(int $bid): string
    {
        $v = (string) Settings::get($bid, 'acc_sale_basis', 'delivered');
        return isset(self::SALE_BASIS[$v]) ? $v : 'delivered';
    }

    public static function adCurrency(int $bid): string
    {
        $v = (string) Settings::get($bid, 'acc_ad_currency', 'USD');
        return isset(self::CURRENCIES[$v]) ? $v : 'USD';
    }

    public static function feePercent(int $bid): float
    {
        return max(0.0, (float) Settings::get($bid, 'acc_ad_fee_percent', '0'));
    }

    /** ওই দিনে কার্যকর ডলার রেট (তার আগের সবচেয়ে কাছের) */
    public static function rateOn(int $bid, string $date): ?float
    {
        $r = DB::value('SELECT rate FROM fx_rates WHERE business_id = ? AND effective_on <= ? ORDER BY effective_on DESC LIMIT 1', [$bid, $date]);
        return $r === null || $r === false ? null : (float) $r;
    }

    public static function currentRate(int $bid): ?float
    {
        return self::rateOn($bid, today());
    }

    public static function setRate(int $bid, float $rate, string $date): void
    {
        if ($rate < 50 || $rate > 500) {
            throw new \InvalidArgumentException('ডলার রেট ৫০ থেকে ৫০০-এর মধ্যে দিন (যেমন ১২৫)');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            throw new \InvalidArgumentException('রেট কার্যকর হওয়ার তারিখ দিন');
        }
        $id = DB::value('SELECT id FROM fx_rates WHERE business_id = ? AND effective_on = ?', [$bid, $date]);
        if ($id) {
            DB::update('fx_rates', ['rate' => round($rate, 2)], ['id' => $id]);
        } else {
            DB::insert('fx_rates', ['business_id' => $bid, 'effective_on' => $date, 'rate' => round($rate, 2), 'created_at' => now()]);
        }
    }

    /** @return int নতুন সারির id */
    public static function addSpend(int $bid, string $date, string $platform, float $amount, string $currency, ?string $campaign = null, ?string $note = null): int
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date) || $date > today()) {
            throw new \InvalidArgumentException('খরচের তারিখ দিন (ভবিষ্যতের নয়)');
        }
        if (!isset(self::PLATFORMS[$platform])) {
            throw new \InvalidArgumentException('প্ল্যাটফর্ম বাছাই করুন');
        }
        if ($amount <= 0 || $amount > 100000000) {
            throw new \InvalidArgumentException('খরচের পরিমাণ দিন');
        }
        $currency = isset(self::CURRENCIES[$currency]) ? $currency : 'BDT';
        $rate = 1.0;
        if ($currency === 'USD') {
            $rate = self::rateOn($bid, $date) ?? throw new \InvalidArgumentException('এই তারিখের ডলার রেট দেওয়া নেই — আগে "হিসাব সেটিংস" থেকে রেট দিন');
        }
        $fee = self::feePercent($bid);
        $bdt = round($amount * $rate * (1 + $fee / 100), 2);
        return DB::insert('ad_spends', [
            'business_id' => $bid, 'spent_on' => $date, 'platform' => $platform,
            'campaign' => $campaign !== null && trim($campaign) !== '' ? mb_substr(trim($campaign), 0, 150) : null,
            'amount' => round($amount, 2), 'currency' => $currency, 'rate' => $rate, 'fee_percent' => $fee, 'amount_bdt' => $bdt,
            'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null,
            'created_by' => Auth::id(), 'created_at' => now(),
        ]);
    }

    /** সময়কালে বিজ্ঞাপন খরচ টাকায় (প্ল্যাটফর্মভিত্তিক) */
    public static function adSpend(int $bid, string $from, string $to): array
    {
        $by = [];
        foreach (DB::all('SELECT platform, SUM(amount_bdt) AS t FROM ad_spends WHERE business_id = ? AND spent_on BETWEEN ? AND ? GROUP BY platform', [$bid, $from, $to]) as $r) {
            $by[$r['platform']] = round((float) $r['t'], 2);
        }
        return ['total' => round(array_sum($by), 2), 'by_platform' => $by];
    }
}
