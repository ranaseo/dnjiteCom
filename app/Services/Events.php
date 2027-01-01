<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * অর্ডারের জীবনের ঘটনাগুলো এক জায়গায়: নতুন অর্ডার আর অবস্থা বদল।
 * যেখান থেকেই বদলাক (হাতে, কুরিয়ারের webhook, cron, WooCommerce), এখানে আসে —
 * তারপর ট্র্যাকিং, Telegram, রিটার্ন আর অসম্পূর্ণ অর্ডারের কাজগুলো চলে।
 * এখানে কোনো ভুল হলে মূল কাজ (অর্ডার সেভ) যেন ব্যর্থ না হয়, তাই প্রতিটা ধাপ আলাদা করে ধরা হয়।
 */
final class Events
{
    /** পুরোনো অর্ডার ইমপোর্টের সময় true — Telegram/পিক্সেল/শিটে পুরোনো অর্ডার যেন না যায় */
    public static bool $muted = false;

    public static function orderCreated(int $orderId): void
    {
        if (self::$muted) {
            return;
        }
        $order = DB::one('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if (!$order) {
            return;
        }
        self::safe(fn() => IncompleteService::markConverted($order));
        self::safe(fn() => Messenger::markConverted($order));
        self::safe(fn() => Telegram::onEvent($order, 'new'));
        self::safe(fn() => PhoneNotice::onOrder($order));
        self::safe(fn() => GoogleSheets::onEvent($order));
        self::safe(fn() => AutoCall::onOrderCreated($order));
        if ($order['status'] !== 'new') {
            self::orderStatusChanged($orderId, 'new', (string) $order['status']);
        }
    }

    public static function orderStatusChanged(int $orderId, string $from, string $to): void
    {
        if ($from === $to || self::$muted) {
            return;
        }
        $order = DB::one('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if (!$order) {
            return;
        }
        if (in_array($to, ['returned', 'partial'], true)) {
            self::safe(fn() => ReturnService::open($order));
        }
        self::safe(fn() => Tracking::onStatus($order, $to));
        self::safe(fn() => GoogleSheets::onEvent($order));
        self::safe(fn() => SiteStatus::onEvent($order));
        $tg = match ($to) {
            'cancelled' => 'cancelled',
            'delivered', 'partial' => 'delivered',
            'returned' => 'returned',
            default => null,
        };
        if ($tg !== null) {
            self::safe(fn() => Telegram::onEvent($order, $tg));
        }
    }

    /** বুকিং শেষ: ট্র্যাকিং কোড এখন আছে */
    public static function orderBooked(int $orderId): void
    {
        $order = DB::one('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if ($order && !self::$muted) {
            self::safe(fn() => SiteStatus::onEvent($order));
        }
    }

    private static function safe(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            error_log('[events] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        }
    }
}
