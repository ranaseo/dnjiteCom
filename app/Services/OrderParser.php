<?php
declare(strict_types=1);

namespace App\Services;

/**
 * গ্রাহকের মেসেজ পেস্ট করলে নাম, ফোন, ঠিকানা, জেলা, পরিমাণ, টাকা আলাদা করে।
 * বাংলা, ইংরেজি আর Banglish — লেবেল থাকুক বা না থাকুক — দুই ধরনেই কাজ করে।
 */
final class OrderParser
{
    private const DISTRICTS = [
        'ঢাকা' => 'Dhaka', 'গাজীপুর' => 'Gazipur', 'নারায়ণগঞ্জ' => 'Narayanganj', 'নরসিংদী' => 'Narsingdi', 'মুন্সিগঞ্জ' => 'Munshiganj',
        'মানিকগঞ্জ' => 'Manikganj', 'টাঙ্গাইল' => 'Tangail', 'কিশোরগঞ্জ' => 'Kishoreganj', 'ফরিদপুর' => 'Faridpur', 'গোপালগঞ্জ' => 'Gopalganj',
        'মাদারীপুর' => 'Madaripur', 'শরীয়তপুর' => 'Shariatpur', 'রাজবাড়ী' => 'Rajbari', 'চট্টগ্রাম' => 'Chattogram', 'কক্সবাজার' => "Cox's Bazar",
        'কুমিল্লা' => 'Cumilla', 'ফেনী' => 'Feni', 'নোয়াখালী' => 'Noakhali', 'লক্ষ্মীপুর' => 'Lakshmipur', 'চাঁদপুর' => 'Chandpur',
        'ব্রাহ্মণবাড়িয়া' => 'Brahmanbaria', 'রাঙ্গামাটি' => 'Rangamati', 'খাগড়াছড়ি' => 'Khagrachhari', 'বান্দরবান' => 'Bandarban',
        'রাজশাহী' => 'Rajshahi', 'নাটোর' => 'Natore', 'নওগাঁ' => 'Naogaon', 'চাঁপাইনবাবগঞ্জ' => 'Chapainawabganj', 'পাবনা' => 'Pabna',
        'সিরাজগঞ্জ' => 'Sirajganj', 'বগুড়া' => 'Bogura', 'জয়পুরহাট' => 'Joypurhat', 'খুলনা' => 'Khulna', 'যশোর' => 'Jashore',
        'সাতক্ষীরা' => 'Satkhira', 'বাগেরহাট' => 'Bagerhat', 'নড়াইল' => 'Narail', 'মাগুরা' => 'Magura', 'ঝিনাইদহ' => 'Jhenaidah',
        'কুষ্টিয়া' => 'Kushtia', 'চুয়াডাঙ্গা' => 'Chuadanga', 'মেহেরপুর' => 'Meherpur', 'বরিশাল' => 'Barishal', 'পটুয়াখালী' => 'Patuakhali',
        'ভোলা' => 'Bhola', 'পিরোজপুর' => 'Pirojpur', 'বরগুনা' => 'Barguna', 'ঝালকাঠি' => 'Jhalokathi', 'সিলেট' => 'Sylhet',
        'মৌলভীবাজার' => 'Moulvibazar', 'হবিগঞ্জ' => 'Habiganj', 'সুনামগঞ্জ' => 'Sunamganj', 'রংপুর' => 'Rangpur', 'দিনাজপুর' => 'Dinajpur',
        'কুড়িগ্রাম' => 'Kurigram', 'গাইবান্ধা' => 'Gaibandha', 'নীলফামারী' => 'Nilphamari', 'লালমনিরহাট' => 'Lalmonirhat',
        'ঠাকুরগাঁও' => 'Thakurgaon', 'পঞ্চগড়' => 'Panchagarh', 'ময়মনসিংহ' => 'Mymensingh', 'জামালপুর' => 'Jamalpur',
        'নেত্রকোনা' => 'Netrokona', 'শেরপুর' => 'Sherpur',
    ];

    private const EN_ALIASES = [
        'chittagong' => 'Chattogram', 'comilla' => 'Cumilla', 'bogra' => 'Bogura', 'jessore' => 'Jashore', 'barisal' => 'Barishal',
        'coxs bazar' => "Cox's Bazar", 'cox bazar' => "Cox's Bazar", 'netrakona' => 'Netrokona', 'chapai nawabganj' => 'Chapainawabganj',
    ];

    /**
     * @return array{name:string,phone:?string,alt_phone:?string,address:string,district:?string,qty:?int,amount:?float,product:?string,note:string}
     */
    public static function parse(string $text): array
    {
        $text = en_digits(str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $text));
        $phones = array_keys(Phone::extractAll($text));
        $out = ['name' => '', 'phone' => $phones[0] ?? null, 'alt_phone' => $phones[1] ?? null, 'address' => '', 'district' => null, 'qty' => null, 'amount' => null, 'product' => null, 'note' => ''];

        $lines = array_values(array_filter(array_map(fn($l) => self::utrim($l), explode("\n", $text)), fn($l) => $l !== ''));
        // এক লাইনের মেসেজ হলে ফোনের আগে-পরে ভাগ করে দেখি
        if (count($lines) === 1 && $out['phone']) {
            $lines = self::splitSingleLine($lines[0]);
        }

        $rest = [];
        foreach ($lines as $line) {
            if (preg_match('/^(?:নাম|name|nam|customer|কাস্টমার|গ্রাহক)\s*[:：\-=]\s*(.+)$/iu', $line, $m)) {
                $out['name'] = self::cleanName($m[1]);
                continue;
            }
            if (preg_match('/^(?:ঠিকানা|address|addr|adress|thikana|এড্রেস)\s*[:：\-=]\s*(.+)$/iu', $line, $m)) {
                $out['address'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^(?:পণ্য|প্রোডাক্ট|product|item|আইটেম)\s*[:：\-=]\s*(.+)$/iu', $line, $m)) {
                $out['product'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^(?:নোট|note|comment|মন্তব্য)\s*[:：\-=]\s*(.+)$/iu', $line, $m)) {
                $out['note'] = trim($m[1]);
                continue;
            }
            // "আমার নাম X" / "my name is X"
            if ($out['name'] === '' && preg_match('/(?:আমার\s+নাম|my\s+name\s+is|amar\s+nam)\s*[:：\-]?\s*([^,।\d]+)/iu', $line, $m)) {
                $out['name'] = self::cleanName($m[1]);
                continue;
            }
            if (self::isGreeting($line)) {
                continue;
            }
            if (preg_match('/(?:পরিমাণ|qty|quantity)\s*[:：\-=]?\s*(\d{1,3})(?!\d)|(?<![\d.,])(\d{1,3})\s*(?:টা|টি|পিস|pcs|piece|ta)(?![\p{L}\p{M}])/iu', $line, $m)) {
                $out['qty'] = (int) ($m[1] !== '' ? $m[1] : $m[2]);
                if (self::isOnlyMeta($line)) {
                    continue;
                }
                // "লাল শাড়ি ২ পিস" — পরিমাণ বাদ দিলে যা থাকে সেটা ঠিকানা না হলে পণ্য
                $rest_ = self::utrim(str_replace($m[0], ' ', $line));
                if ($out['product'] === null && !Phone::extractAll($rest_) && !self::isAddressLike($rest_)) {
                    $out['product'] = preg_replace('/\s+/u', ' ', $rest_);
                    continue;
                }
            }
            if (preg_match('/(?:মোট|দাম|টাকা|total|price|amount|bill|tk|৳)\s*[:：\-=]?\s*৳?\s*(\d[\d,]*(?:\.\d+)?)|(\d[\d,]*(?:\.\d+)?)\s*(?:টাকা|tk|taka|৳|\/-)/iu', $line, $m)) {
                $num = str_replace(',', '', $m[1] !== '' ? $m[1] : $m[2]);
                if (!Phone::normalize($num)) {
                    $out['amount'] = (float) $num;
                    if (self::isOnlyMeta($line)) {
                        continue;
                    }
                }
            }
            // ফোন-লাইন: নম্বর বাদ দিয়ে বাকিটা দরকারি হলে রাখি
            $withoutPhone = trim(preg_replace('/(?:phone|mobile|mob|ফোন|মোবাইল|নম্বর|number|contact)\s*[:：\-=]?/iu', '', self::stripPhones($line)) ?? '', " ,:-");
            if ($withoutPhone === '') {
                continue;
            }
            $rest[] = $withoutPhone;
        }

        if ($out['name'] === '' && $rest) {
            foreach ($rest as $i => $line) {
                if (self::looksLikeName($line)) {
                    $out['name'] = self::cleanName($line);
                    unset($rest[$i]);
                    break;
                }
            }
        }
        if ($out['address'] === '' && $rest) {
            $out['address'] = implode(', ', $rest);
        } elseif ($rest) {
            $out['note'] = trim($out['note'] . ' ' . implode(', ', $rest));
        }
        $out['address'] = trim(preg_replace('/\s+/u', ' ', $out['address']) ?? '', ' ,');
        $out['district'] = self::detectDistrict($out['address']);
        return $out;
    }

    /** @return string[] */
    private static function splitSingleLine(string $line): array
    {
        $parts = preg_split('/(?:\+?88)?[\s\-]*0?1[3-9](?:[\s\-]?\d){8}/u', $line, 2) ?: [$line];
        $phone = (string) (array_values(Phone::extractAll($line))[0] ?? '');
        $before = trim($parts[0] ?? '', " ,-");
        $after = trim($parts[1] ?? '', " ,-");
        return array_values(array_filter([$before, $phone, $after], fn($x) => $x !== ''));
    }

    private static function isGreeting(string $line): bool
    {
        $l = preg_replace('/[\s,!।.]+/u', ' ', mb_strtolower($line)) ?? $line;
        return (bool) preg_match('/^\s*(?:আসসালামু\s*আলাইকুম|আসসালামুয়ালাইকুম|সালাম|assalamu\s*alaikum|salam|hi|hello|হ্যালো|ভাই|আপু|ভাইয়া|দাদা|sir|স্যার)(?:\s+(?:ভাই|আপু|ভাইয়া|sir|স্যার|bhai|apu))?\s*$/iu', $l);
    }

    private static function utrim(string $s): string
    {
        return preg_replace('/^[\s\-•*,।.]+|[\s\-•*,।]+$/u', '', $s) ?? $s;
    }

    private static function stripPhones(string $line): string
    {
        return trim(preg_replace('/(?:\+?88)?[\s\-]*0?1[3-9](?:[\s\-]?\d){8}/u', ' ', $line) ?? $line);
    }

    private static function isOnlyMeta(string $line): bool
    {
        $stripped = preg_replace('/[\d,.\s:：\-=৳\/]|টাকা|টা|টি|পিস|pcs|piece|qty|quantity|পরিমাণ|মোট|দাম|total|price|amount|bill|tk|taka/iu', '', $line) ?? '';
        return mb_strlen(trim($stripped)) <= 2;
    }

    private static function looksLikeName(string $line): bool
    {
        if (preg_match('/\d/', $line)) {
            return false;
        }
        $words = preg_split('/\s+/u', trim($line)) ?: [];
        if (count($words) > 5 || mb_strlen($line) > 40) {
            return false;
        }
        // ঠিকানার শব্দ থাকলে নাম নয়
        return !self::isAddressLike($line);
    }

    private static function isAddressLike(string $line): bool
    {
        return (bool) preg_match('/(?:রোড|সড়ক|বাড়ি|বাসা|গ্রাম|থানা|উপজেলা|জেলা|পোস্ট|সেক্টর|মোড়|বাজার|road|house|village|thana|upazila|district|sector|bazar|para|পাড়া|লেন|lane|দোকান|এলাকা|holding|হোল্ডিং|ফ্ল্যাট|flat)/iu', $line)
            || self::detectDistrict($line) !== null;
    }

    private static function cleanName(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s, " ,.-");
    }

    public static function detectDistrict(string $address): ?string
    {
        if ($address === '') {
            return null;
        }
        $lower = mb_strtolower($address);
        $found = null;
        $pos = -1;
        // ঠিকানার একেবারে শেষের দিকে যে জেলা আছে সেটাই ধরি (যেমন "মিরপুর, ঢাকা")
        foreach (self::DISTRICTS as $bnName => $enName) {
            foreach ([$bnName, mb_strtolower($enName)] as $needle) {
                $p = mb_strrpos($lower, mb_strtolower($needle));
                if ($p !== false && $p > $pos) {
                    $pos = $p;
                    $found = $enName;
                }
            }
        }
        foreach (self::EN_ALIASES as $alias => $enName) {
            $p = mb_strrpos($lower, $alias);
            if ($p !== false && $p > $pos) {
                $pos = $p;
                $found = $enName;
            }
        }
        return $found;
    }

    public static function districtBn(?string $en): ?string
    {
        if ($en === null) {
            return null;
        }
        $bn = array_search($en, self::DISTRICTS, true);
        return $bn === false ? $en : $bn;
    }
}
