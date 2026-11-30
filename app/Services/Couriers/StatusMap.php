<?php
declare(strict_types=1);

namespace App\Services\Couriers;

/**
 * কুরিয়ারের নিজস্ব স্ট্যাটাসকে আমাদের ছোট তালিকায় আনে:
 * pending, hold, in_transit, delivered, partial, returned, cancelled
 */
final class StatusMap
{
    public static function steadfast(?string $s): string
    {
        return match (strtolower((string) $s)) {
            'pending', 'in_review' => 'pending',
            'hold' => 'hold',
            'delivered', 'delivered_approval_pending' => 'delivered',
            'partial_delivered', 'partial_delivered_approval_pending' => 'partial',
            // বুক হওয়ার পর Steadfast-এ "cancelled" মানে ডেলিভারি হয়নি, পার্সেল ফেরত আসবে
            'cancelled', 'cancelled_approval_pending' => 'returned',
            default => 'in_transit', // unknown, exceptional, unknown_approval_pending
        };
    }

    public static function pathao(?string $s): string
    {
        $s = strtolower(trim(preg_replace('/[._\-]+/', ' ', (string) $s) ?? ''));
        $s = preg_replace('/^order\s+/', '', $s) ?? $s; // webhook event যেমন "order.delivered"
        return match (true) {
            $s === '' => 'pending',
            str_contains($s, 'partial') => 'partial',
            str_contains($s, 'pickup cancel') => 'cancelled',
            str_contains($s, 'return') => 'returned',
            str_contains($s, 'deliver') && str_contains($s, 'fail') => 'in_transit',
            str_contains($s, 'delivered') || $s === 'payment invoice' || $s === 'paid' => 'delivered',
            str_contains($s, 'hold') => 'hold',
            in_array($s, ['pending', 'pickup requested', 'assigned for pickup', 'created', 'updated'], true) => 'pending',
            default => 'in_transit',
        };
    }

    /** শিপমেন্টের অবস্থা থেকে অর্ডারের অবস্থা */
    public static function orderStatus(string $shipmentStatus): string
    {
        return match ($shipmentStatus) {
            'pending', 'hold' => 'booked',
            'in_transit' => 'in_transit',
            'delivered' => 'delivered',
            'partial' => 'partial',
            'returned' => 'returned',
            'cancelled' => 'confirmed', // বুকিং বাতিল — আবার বুক করা যাবে
            default => 'booked',
        };
    }

    public static function isFinal(string $shipmentStatus): bool
    {
        return in_array($shipmentStatus, ['delivered', 'partial', 'returned', 'cancelled'], true);
    }
}
