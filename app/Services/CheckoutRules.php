<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Cache;
use App\Core\DB;

/**
 * অনলাইন অর্ডারের নিয়ম — স্টোর আর (পরে) ল্যান্ডিং পেজ দুটোই এখান থেকে চলে:
 * ডেলিভারি এলাকা ও চার্জ, অগ্রিম পেমেন্ট, ডুপ্লিকেট/স্প্যাম অর্ডার আটকানো।
 */
final class CheckoutRules
{
    public const ADV_MODES = ['off' => 'বন্ধ (শুধু ক্যাশ অন ডেলিভারি)', 'delivery' => 'শুধু ডেলিভারি চার্জ', 'full' => 'পুরো টাকা', 'fixed' => 'নির্দিষ্ট পরিমাণ'];
    public const ADV_STATUSES = ['pending' => 'যাচাই বাকি', 'verified' => 'যাচাই হয়েছে', 'rejected' => 'বাতিল'];

    /** 'inside' | 'outside' | 'flat' */
    public static function area(array $s, string $district, string $thana, string $radio): ?string
    {
        if ($s['store_delivery_mode'] === 'flat') {
            return 'flat';
        }
        if ($s['store_ask_district'] === '1') {
            if ($district === '') {
                return null;
            }
            $inside = array_map('trim', preg_split('/\R/', (string) $s['store_inside_thanas']) ?: []);
            return $district === $s['store_inside_district'] && in_array($thana, $inside, true) ? 'inside' : 'outside';
        }
        return in_array($radio, ['inside', 'outside'], true) ? $radio : null;
    }

    public static function areaLabel(array $s, string $area): string
    {
        return match ($area) {
            'inside' => (string) $s['store_delivery_inside_label'],
            'outside' => (string) $s['store_delivery_outside_label'],
            default => 'সারা দেশে',
        };
    }

    public static function deliveryCharge(array $s, string $area, float $subtotal): float
    {
        $free = (float) $s['store_free_delivery_over'];
        if ($free > 0 && $subtotal >= $free) {
            return 0.0;
        }
        return (float) match ($area) {
            'inside' => $s['store_delivery_inside'],
            'outside' => $s['store_delivery_outside'],
            default => $s['store_delivery_flat'],
        };
    }

    /** কত টাকা অগ্রিম নিতে হবে (০ = লাগবে না) */
    public static function advanceAmount(array $s, string $area, float $subtotal, float $delivery): float
    {
        $mode = $s['store_adv_mode'];
        if ($mode === 'off' || ($s['store_adv_scope'] === 'outside' && $area === 'inside')) {
            return 0.0;
        }
        $total = $subtotal + $delivery;
        return round(match ($mode) {
            'delivery' => $delivery,
            'full' => $total,
            'fixed' => min((float) $s['store_adv_fixed'], $total),
            default => 0.0,
        }, 2);
    }

    /**
     * একই নম্বর/ডিভাইস/IP থেকে বারবার অর্ডার, IP-প্রতি ঘণ্টার সীমা, খুব দ্রুত ফর্ম পূরণ।
     * @return array{block:?string,warning:?string}
     */
    public static function protect(int $bid, array $s, string $phone, string $device, string $ip, int $formStartedAt, string $againToken = ''): array
    {
        $min = max(0, (int) $s['store_min_fill']);
        if ($min > 0 && $formStartedAt > 0 && time() - $formStartedAt < $min) {
            return ['block' => 'খুব দ্রুত ফর্ম জমা হয়েছে — কয়েক সেকেন্ড পরে আবার "অর্ডার কনফার্ম" চাপুন।', 'warning' => null];
        }
        $limit = max(0, (int) $s['store_ip_hourly']);
        if ($limit > 0 && $ip !== '' && Cache::hit('store_ip_h:' . $bid . ':' . $ip, 3600) > $limit) {
            return ['block' => 'এক ঘণ্টায় অনেকগুলো অর্ডার হয়েছে — একটু পরে চেষ্টা করুন বা ফোন করুন।', 'warning' => null];
        }
        $hours = max(0, (int) $s['store_dup_hours']);
        if ($hours === 0) {
            return ['block' => null, 'warning' => null];
        }
        // থ্যাংক ইউ পেজের "আরেকটি অর্ডার" বাটন থেকে এলে (৭ দিনের মধ্যে, একই নম্বর) আটকাই না
        if ($againToken !== '' && DB::value('SELECT id FROM orders WHERE business_id = ? AND public_token = ? AND recipient_phone = ? AND created_at >= ?', [$bid, $againToken, $phone, date('Y-m-d H:i:s', time() - 7 * 86400)])) {
            return ['block' => null, 'warning' => null];
        }
        $since = date('Y-m-d H:i:s', time() - $hours * 3600);
        $where = ['recipient_phone = ?'];
        $params = [$phone];
        if ($device !== '') {
            $where[] = 'device_id = ?';
            $params[] = $device;
        }
        if ($s['store_dup_ip'] === '1' && $ip !== '') {
            $where[] = 'ip = ?';
            $params[] = $ip;
        }
        $prev = DB::one("SELECT invoice, recipient_phone FROM orders WHERE business_id = ? AND status <> 'cancelled' AND created_at >= ? AND (" . implode(' OR ', $where) . ') ORDER BY id DESC LIMIT 1', array_merge([$bid, $since], $params));
        if (!$prev) {
            return ['block' => null, 'warning' => null];
        }
        $same = $prev['recipient_phone'] === $phone ? 'একই নম্বর' : 'একই ফোন/ব্রাউজার বা IP';
        if ($s['store_dup_block'] === '1') {
            return ['block' => sprintf('আপনার আগের অর্ডার (%s) আমরা পেয়েছি। কিছু যোগ বা বদলাতে চাইলে আমাদের ফোন করুন।', $prev['invoice']), 'warning' => null];
        }
        return ['block' => null, 'warning' => sprintf('%s থেকে %d ঘণ্টার মধ্যে আরেকটা অর্ডার আছে (%s)', $same, $hours, $prev['invoice'])];
    }

    public static function validTrx(string $trx): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{8,12}$/', $trx);
    }

    /** প্যানেল থেকে অগ্রিম যাচাই/বাতিল */
    public static function setAdvance(array $order, bool $verified): void
    {
        if (!$order['adv_status'] || (float) $order['adv_amount'] <= 0) {
            throw new \RuntimeException('এই অর্ডারে অগ্রিম পেমেন্ট নেই');
        }
        if (!in_array($order['status'], ['new', 'confirmed', 'hold'], true)) {
            throw new \RuntimeException('কুরিয়ারে বুক হওয়ার পর অগ্রিম বদলানো যাবে না (COD-এর টাকা কুরিয়ারে চলে গেছে)');
        }
        if ($verified) {
            $adv = (float) $order['adv_amount'];
            DB::update('orders', [
                'adv_status' => 'verified', 'advance_paid' => $adv,
                'cod_amount' => round(max(0.0, (float) $order['total'] - $adv), 2), 'updated_at' => now(),
            ], ['id' => $order['id']]);
        } else {
            DB::update('orders', [
                'adv_status' => 'rejected', 'advance_paid' => 0,
                'cod_amount' => round((float) $order['total'], 2), 'updated_at' => now(),
            ], ['id' => $order['id']]);
        }
        Activity::log('order.advance', 'order', (int) $order['id'], ['verified' => $verified, 'trx' => $order['adv_trx']], (int) $order['business_id']);
    }
}
