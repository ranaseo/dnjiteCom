<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** এক পণ্যের বিক্রির পাতা (বিজ্ঞাপনের জন্য): প্যাক, দাম আর লিংকের হিসাব */
final class Landing
{
    public const STYLES = ['clean' => 'পরিষ্কার সাদা', 'bold' => 'গাঢ় রঙের', 'night' => 'কালো'];

    /** @return array<int,array<string,mixed>> */
    public static function list(?string $json): array
    {
        $v = json_decode((string) $json, true);
        return is_array($v) ? array_values($v) : [];
    }

    /** কেনার অপশন। কিছু না দিলে পণ্যের নিজের দামে ১টা */
    public static function packs(array $page, array $product): array
    {
        $out = [];
        foreach (self::list($page['packs']) as $p) {
            $qty = max(1, min(50, (int) ($p['qty'] ?? 1)));
            $price = (float) ($p['price'] ?? 0);
            if ($price > 0) {
                $was = (float) ($p['was'] ?? 0);
                $out[] = ['label' => trim((string) ($p['label'] ?? '')) ?: bn($qty) . ' পিস', 'qty' => $qty, 'price' => $price, 'was' => $was > $price ? $was : 0.0];
            }
        }
        if (!$out) {
            $price = (float) $product['sale_price'];
            $was = (float) ($product['compare_price'] ?? 0);
            $out[] = ['label' => bn(1) . ' পিস', 'qty' => 1, 'price' => $price, 'was' => $was > $price ? $was : 0.0];
        }
        return $out;
    }

    /**
     * প্যাকের দামকে অর্ডারের লাইনে বদলায়: একক দাম পয়সা পর্যন্ত উপরে তুলে বাড়তিটা ছাড়ে যায়, যাতে মোট হুবহু প্যাকের দামই হয়।
     * @return array{price:float,discount:float}
     */
    public static function unit(array $pack): array
    {
        $unit = ceil(round($pack['price'] * 100 / $pack['qty'], 4)) / 100;
        return ['price' => $unit, 'discount' => round($unit * $pack['qty'] - $pack['price'], 2)];
    }

    /** সেভ না করা/অপ্রকাশিত পাতা শুধু এই সই থাকলে দেখা যায় */
    public static function draftKey(int $id): string
    {
        return substr(hash_hmac('sha256', 'landing|' . $id, (string) env('APP_KEY', 'k')), 0, 20);
    }

    /** YouTube/Facebook লিংক থেকে এমবেড ঠিকানা; অন্য কিছু হলে null */
    public static function embed(?string $url): ?string
    {
        $u = trim((string) $url);
        if (preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $u, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0';
        }
        if (preg_match('#^https://(www\.|m\.|web\.)?facebook\.com/.+#', $u) || preg_match('#^https://fb\.watch/.+#', $u)) {
            return 'https://www.facebook.com/plugins/video.php?show_text=false&href=' . rawurlencode($u);
        }
        return null;
    }

    public static function countView(int $id, string $ua): void
    {
        if ($ua !== '' && !preg_match('/bot|crawl|spider|facebookexternalhit|preview|monitor/i', $ua)) {
            DB::run('UPDATE landing_pages SET views = views + 1 WHERE id = ?', [$id]);
        }
    }
}
