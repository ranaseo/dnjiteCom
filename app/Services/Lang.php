<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;

/**
 * প্যানেলের ভাষা: বাংলা (মূল) বা ইংরেজি। পছন্দ ব্রাউজারের "lang" কুকিতে থাকে।
 * শুধু প্যানেলের পাতা বদলায় — দোকানের কাস্টমার-পাতা, SMS, Telegram আর লেবেল বাংলাতেই থাকে।
 */
final class Lang
{
    public const ALL = ['bn' => 'বাংলা', 'en' => 'English'];

    /** এখন ইংরেজি টেমপ্লেট রেন্ডার হচ্ছে কি না (bn(), money(), te() এটা দেখে) */
    private static bool $rendering = false;
    /** @var array<string,string>|null */
    private static ?array $app = null;
    /** @var array<int,array{0:string,1:string,2:string}>|null [চেনার লেখা, regex, অনুবাদ] */
    private static ?array $patterns = null;
    /** @var array<string,string> */
    private static array $memo = [];

    public static function current(): string
    {
        $c = $_COOKIE['lang'] ?? '';
        if (is_string($c) && isset(self::ALL[$c])) {
            return $c;
        }
        // Meta রিভিউয়ার বাংলা পড়তে পারে না
        return Auth::isReviewer() ? 'en' : 'bn';
    }

    public static function isEnglish(): bool
    {
        return self::current() === 'en';
    }

    public static function active(): bool
    {
        return self::$rendering;
    }

    /** টেমপ্লেট শুরু/শেষে View ডাকে; আগের অবস্থা ফেরত দেয় */
    public static function setRendering(bool $on): bool
    {
        $prev = self::$rendering;
        self::$rendering = $on;
        return $prev;
    }

    public static function remember(string $lang): void
    {
        if (!isset(self::ALL[$lang])) {
            return;
        }
        $_COOKIE['lang'] = $lang;
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie('lang', $lang, [
                'expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true,
                'secure' => str_starts_with(url('/'), 'https://'),
            ]);
        }
    }

    /**
     * প্যানেলের নিজের লেবেল/বার্তার ইংরেজি। অভিধানে না থাকলে (গ্রাহকের নাম, ঠিকানা…) যেমন আছে তেমন ফেরত।
     */
    public static function tr(string $s, int $depth = 0): string
    {
        if (!preg_match('/[\x{0985}-\x{09E3}]/u', $s)) {
            return $s;
        }
        if (isset(self::$memo[$s])) {
            return self::$memo[$s];
        }
        self::$app ??= (require LangBuilder::dictFile())['app'];
        if (isset(self::$app[$s])) {
            return self::$memo[$s] = self::$app[$s];
        }
        $out = $s;
        if ($depth < 3) {
            foreach (self::patterns() as [$needle, $re, $en]) {
                if (str_contains($s, $needle) && preg_match($re, $s, $m)) {
                    $i = 0;
                    $out = (string) preg_replace_callback('/\{\}/', function () use (&$i, $m, $depth) {
                        return en_digits(self::tr($m[++$i] ?? '', $depth + 1));
                    }, $en);
                    break;
                }
            }
        }
        return self::$memo[$s] = $out;
    }

    /** @return array<int,array{0:string,1:string,2:string}> */
    private static function patterns(): array
    {
        if (self::$patterns === null) {
            self::$patterns = [];
            foreach (self::$app ?? [] as $bn => $en) {
                if (!str_contains($bn, '{}')) {
                    continue;
                }
                $parts = explode('{}', $bn);
                usort($parts, fn($a, $b) => strlen($b) <=> strlen($a));
                $re = '/^' . str_replace('\{\}', '(.*?)', preg_quote($bn, '/')) . '$/su';
                self::$patterns[] = [$parts[0], $re, $en];
            }
            usort(self::$patterns, fn($a, $b) => strlen($b[0]) <=> strlen($a[0]));
        }
        return self::$patterns;
    }

    /** ব্রাউজারে যাওয়া JSON-এর দেখানোর অংশগুলো (বার্তা, লেবেল) */
    public static function json(array $data): array
    {
        foreach (['error', 'message', 'label', 'level_label', 'advice', 'status_label'] as $k) {
            if (isset($data[$k]) && is_string($data[$k])) {
                $data[$k] = self::tr($data[$k]);
            }
        }
        return $data;
    }
}
