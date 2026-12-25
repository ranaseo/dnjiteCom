<?php
declare(strict_types=1);

namespace App\Services;

final class OrderStatus
{
    public const LABELS = [
        'new' => 'নতুন',
        'confirmed' => 'কনফার্ম',
        'hold' => 'হোল্ড',
        'cancelled' => 'বাতিল',
        'booked' => 'কুরিয়ারে বুকড',
        'in_transit' => 'পথে আছে',
        'delivered' => 'ডেলিভারড',
        'partial' => 'আংশিক ডেলিভারি',
        'returned' => 'রিটার্ন',
    ];

    public const COLORS = [
        'new' => 'bg-sky-100 text-sky-800',
        'confirmed' => 'bg-emerald-100 text-emerald-800',
        'hold' => 'bg-amber-100 text-amber-800',
        'cancelled' => 'bg-slate-200 text-slate-700',
        'booked' => 'bg-indigo-100 text-indigo-800',
        'in_transit' => 'bg-violet-100 text-violet-800',
        'delivered' => 'bg-green-600 text-white',
        'partial' => 'bg-lime-100 text-lime-800',
        'returned' => 'bg-rose-100 text-rose-800',
    ];

    /** ম্যানুয়ালি কোন অবস্থা থেকে কোথায় যাওয়া যায় (কুরিয়ারের পরের ধাপ webhook/সিঙ্ক থেকে আসে) */
    public const MANUAL = [
        'new' => ['confirmed', 'hold', 'cancelled'],
        'hold' => ['confirmed', 'cancelled', 'new'],
        'confirmed' => ['hold', 'cancelled', 'new'],
        'cancelled' => ['new'],
        'booked' => ['in_transit', 'delivered', 'partial', 'returned'],
        'in_transit' => ['delivered', 'partial', 'returned'],
        'delivered' => [],
        'partial' => [],
        'returned' => [],
    ];

    public const FINAL = ['delivered', 'partial', 'returned', 'cancelled'];

    /** অবস্থা বদলের বোতামের লেখা (ইংরেজিতে লেবেল আর কাজ আলাদা শব্দ) */
    public static function action(string $status): string
    {
        $en = ['confirmed' => 'Confirm', 'hold' => 'Put on hold', 'cancelled' => 'Cancel order', 'delivered' => 'Mark delivered', 'partial' => 'Mark partial', 'returned' => 'Mark returned'];
        return Lang::active() ? ($en[$status] ?? self::label($status)) : self::label($status);
    }

    public static function label(string $s): string
    {
        $l = self::LABELS[$s] ?? $s;
        return Lang::active() ? Lang::tr($l) : $l;
    }

    public static function color(string $s): string
    {
        return self::COLORS[$s] ?? 'bg-slate-100 text-slate-700';
    }

    public static function canMove(string $from, string $to): bool
    {
        return in_array($to, self::MANUAL[$from] ?? [], true);
    }
}
