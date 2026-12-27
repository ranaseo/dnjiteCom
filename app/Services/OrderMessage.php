<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Services\Couriers\Couriers;

/**
 * অর্ডার থেকে এক ক্লিকে গ্রাহককে WhatsApp বা SMS।
 * অর্ডারের অবস্থা দেখে রেডি লেখা নিজে বাছাই হয়; দোকানদার লেখাগুলো বদলাতে পারেন (সেটিংস → মেসেজ)।
 * WhatsApp আর ফোনের SMS আমরা পাঠাই না, লেখা বসিয়ে অ্যাপটা খুলে দিই; পাঠান দোকানদার নিজে।
 */
final class OrderMessage
{
    public const TEMPLATES = [
        'confirm' => ['অর্ডার যাচাই', "আসসালামু আলাইকুম {name}, {shop} থেকে বলছি।\nআপনার অর্ডার পেয়েছি:\n{items}\nপণ্য নেওয়ার সময় দেবেন: {amount} টাকা\nঠিকানা: {address}\n\nসব ঠিক থাকলে \"হ্যাঁ\" লিখে জানান, পার্সেল পাঠিয়ে দিচ্ছি।"],
        'nocall' => ['ফোনে পাইনি', "আসসালামু আলাইকুম {name}, {shop} থেকে বলছি।\nআপনার অর্ডার {invoice} নিয়ে ফোন করেছিলাম, পাইনি।\nঅর্ডারটা পাঠাব কি না এই মেসেজে জানাবেন? কখন ফোন করলে সুবিধা, সেটাও লিখতে পারেন।"],
        'confirmed' => ['কনফার্ম হয়েছে', "আসসালামু আলাইকুম {name},\nআপনার অর্ডার {invoice} কনফার্ম হয়েছে। প্যাক করে কুরিয়ারে দিচ্ছি।\nপণ্য নেওয়ার সময় দেবেন: {amount} টাকা।\n- {shop}"],
        'booked' => ['কুরিয়ারে গেছে', "আসসালামু আলাইকুম {name},\nআপনার পার্সেল {courier} কুরিয়ারে দেওয়া হয়েছে।\nট্র্যাকিং: {tracking}\nডেলিভারিম্যান ফোন করলে ধরবেন। পণ্য নেওয়ার সময় দেবেন: {amount} টাকা।\n- {shop}"],
        'delivered' => ['পণ্য পেয়েছেন', "আসসালামু আলাইকুম {name}, {shop} থেকে বলছি।\nপণ্য হাতে পেয়েছেন তো? কেমন লাগল জানালে খুশি হব।\nকোনো সমস্যা থাকলে এই মেসেজেই বলুন।"],
        'blank' => ['নিজে লিখুন', "আসসালামু আলাইকুম {name}, {shop} থেকে বলছি।\n"],
    ];

    /** @return array<string,array{label:string,text:string}> */
    public static function templates(int $bid): array
    {
        $out = [];
        foreach (self::TEMPLATES as $k => [$label, $text]) {
            $out[$k] = ['label' => Lang::active() ? Lang::tr($label) : $label, 'text' => (string) Settings::get($bid, 'msg_tpl_' . $k, $text)];
        }
        return $out;
    }

    public static function pick(string $status, ?string $lastCall = null): string
    {
        return match ($status) {
            'new' => $lastCall === 'no_answer' ? 'nocall' : 'confirm',
            'hold' => 'nocall',
            'confirmed' => 'confirmed',
            'booked', 'in_transit' => 'booked',
            'delivered', 'partial' => 'delivered',
            default => 'blank',
        };
    }

    public static function fill(string $tpl, array $vars): string
    {
        // তথ্য না থাকলে তার লাইনটাই বাদ (যেমন "ট্র্যাকিং: {tracking}", যখন ট্র্যাকিং এখনো নেই)
        $t = preg_replace_callback('/^[^\n:{}]*:[ ]*(\{[a-z]+\})[ ]*(?:\n|\z)/mu', fn($m) => ($vars[$m[1]] ?? 'x') === '' ? '' : $m[0], $tpl) ?? $tpl;
        return ltrim((string) preg_replace(['/ +([,।])/u', '/ {2,}/', "/\n{3,}/"], ['$1', ' ', "\n\n"], strtr($t, $vars)));
    }

    /**
     * তালিকার অর্ডারগুলোর জন্য বোতামের তথ্য, অল্প কোয়েরিতে।
     * @param list<array<string,mixed>> $orders @param array<int,array> $calls
     * @return array<int,array{phone:string,tpl:string,vars:array<string,string>,wa:string,last:?array}>
     */
    public static function forOrders(int $bid, string $shop, array $orders, array $calls = []): array
    {
        if (!$orders) {
            return [];
        }
        $ids = array_map(fn($o) => (int) $o['id'], $orders);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $items = $ships = $last = [];
        foreach (DB::all("SELECT order_id, name, qty FROM order_items WHERE order_id IN ($in) ORDER BY id", $ids) as $i) {
            $items[(int) $i['order_id']][] = $i;
        }
        foreach (DB::all("SELECT * FROM shipments WHERE order_id IN ($in) AND status <> 'cancelled' ORDER BY id", $ids) as $s) {
            $ships[(int) $s['order_id']] = $s;
        }
        foreach (DB::all("SELECT order_id, status, created_at FROM sms_logs WHERE business_id = ? AND order_id IN ($in) AND status IN ('whatsapp','phone','sent','call') ORDER BY id", array_merge([$bid], $ids)) as $m) {
            $last[(int) $m['order_id']] = $m;
        }
        $tpls = self::templates($bid);
        $out = [];
        foreach ($orders as $o) {
            $id = (int) $o['id'];
            $s = $ships[$id] ?? null;
            $track = $s ? (string) (Couriers::make((string) $s['courier'], $bid)->trackingUrl($s) ?? ($s['tracking_code'] ?: $s['consignment_id'])) : '';
            $lines = array_map(fn($i) => '• ' . IncompleteService::plain((string) $i['name']) . ' × ' . bn_always((int) $i['qty']), array_slice($items[$id] ?? [], 0, 8));
            $vars = [
                '{name}' => mb_substr(IncompleteService::plain((string) $o['recipient_name']), 0, 60),
                '{shop}' => $shop,
                '{invoice}' => (string) $o['invoice'],
                '{items}' => implode("\n", $lines),
                '{amount}' => bn_always(number_format((float) $o['cod_amount'], fmod((float) $o['cod_amount'], 1) ? 2 : 0)),
                '{address}' => IncompleteService::plain((string) $o['recipient_address']),
                '{courier}' => $s ? ucfirst((string) $s['courier']) : '',
                '{tracking}' => $track,
            ];
            $tpl = self::pick((string) $o['status'], $calls[$id]['status'] ?? null);
            $out[$id] = [
                'phone' => (string) $o['recipient_phone'], 'tpl' => $tpl, 'vars' => $vars, 'last' => $last[$id] ?? null,
                'wa' => 'https://wa.me/88' . $o['recipient_phone'] . '?text=' . rawurlencode(self::fill($tpls[$tpl]['text'], $vars)),
            ];
        }
        return $out;
    }

    public static function howLabel(string $status): string
    {
        return ['call' => 'ফোন কল', 'whatsapp' => 'WhatsApp', 'phone' => 'ফোনের SMS', 'sent' => 'SMS', 'failed' => 'SMS যায়নি', 'skipped' => 'SMS বন্ধ'][$status] ?? 'SMS';
    }
}
