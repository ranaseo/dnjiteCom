<?php
declare(strict_types=1);

namespace App\Services\Couriers;

final class Couriers
{
    public const ALL = ['steadfast' => 'Steadfast', 'pathao' => 'Pathao'];

    public static function make(string $key, int $businessId): CourierDriver
    {
        return match ($key) {
            'steadfast' => new SteadfastDriver($businessId),
            'pathao' => new PathaoDriver($businessId),
            default => throw new \InvalidArgumentException("Unknown courier $key"),
        };
    }

    /** @return CourierDriver[] */
    public static function configured(int $businessId): array
    {
        $out = [];
        foreach (array_keys(self::ALL) as $k) {
            $d = self::make($k, $businessId);
            if ($d->isConfigured()) {
                $out[$k] = $d;
            }
        }
        return $out;
    }
}
