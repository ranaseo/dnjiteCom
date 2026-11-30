<?php
declare(strict_types=1);

namespace App\Services;

final class Phone
{
    /**
     * বাংলাদেশি মোবাইল নম্বরকে 01XXXXXXXXX ফরম্যাটে আনে।
     * +8801..., 8801..., 01..., বাংলা অঙ্ক, ফাঁকা/ড্যাশ সব সামলায়। সঠিক না হলে null।
     */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $d = preg_replace('/\D+/', '', en_digits($input)) ?? '';
        if (str_starts_with($d, '880')) {
            $d = substr($d, 2);
        } elseif (str_starts_with($d, '88') && strlen($d) === 13) {
            $d = substr($d, 2);
        } elseif (strlen($d) === 10 && $d[0] === '1') {
            $d = '0' . $d;
        }
        return preg_match('/^01[3-9]\d{8}$/', $d) ? $d : null;
    }

    /** টেক্সটের ভেতর থেকে সব মোবাইল নম্বর খুঁজে বের করে */
    public static function extractAll(string $text): array
    {
        $text = en_digits($text);
        preg_match_all('/(?:\+?88)?[\s\-]*0?1[3-9](?:[\s\-]?\d){8}/u', $text, $m);
        $out = [];
        foreach ($m[0] as $raw) {
            if ($n = self::normalize($raw)) {
                $out[$n] = $raw;
            }
        }
        return $out;
    }
}
