<?php
declare(strict_types=1);

namespace App\Services;

/**
 * রোল ও অনুমতি। মালিক (owner) সবসময় সব পারে।
 * অন্য রোলের অনুমতি মালিক সেটিংস থেকে বদলাতে পারে (settings.role_permissions)।
 */
final class Permissions
{
    public const ROLES = [
        'owner' => 'মালিক',
        'manager' => 'ম্যানেজার',
        'moderator' => 'মডারেটর',
        'packer' => 'প্যাকার',
        'accountant' => 'হিসাবরক্ষক',
        'reviewer' => 'রিভিউয়ার (শুধু টেস্ট)',
    ];

    public const PERMISSIONS = [
        'orders.view' => 'অর্ডার দেখা',
        'orders.edit' => 'অর্ডার তৈরি ও এডিট',
        'orders.confirm' => 'অর্ডার কনফার্ম/হোল্ড/বাতিল',
        'customers.block' => 'গ্রাহক ব্লক করা',
        'fraud.check' => 'ফ্রড চেক করা',
        'courier.book' => 'কুরিয়ারে বুকিং',
        'labels.print' => 'লেবেল প্রিন্ট',
        'products.manage' => 'পণ্য ও স্টক এডিট',
        'cost.view' => 'ক্রয়মূল্য দেখা',
        'cod.manage' => 'COD মিলানো',
        'expenses.manage' => 'খরচ এন্ট্রি',
        'reports.profit' => 'লাভ-ক্ষতি রিপোর্ট',
        'settings.manage' => 'সেটিংস ও কুরিয়ার API',
        'users.manage' => 'স্টাফ যোগ/বাদ',
    ];

    public const DEFAULTS = [
        'manager' => ['orders.view', 'orders.edit', 'orders.confirm', 'customers.block', 'fraud.check', 'courier.book', 'labels.print', 'products.manage', 'cost.view', 'cod.manage', 'expenses.manage', 'reports.profit'],
        'moderator' => ['orders.view', 'orders.edit', 'orders.confirm', 'fraud.check'],
        'packer' => ['orders.view', 'labels.print'],
        'accountant' => ['orders.view', 'cod.manage', 'expenses.manage', 'reports.profit', 'cost.view'],
    ];

    /**
     * রিভিউয়ার: Meta অ্যাপ রিভিউর জন্য বাইরের লোক। শুধু পরীক্ষার মেসেঞ্জার খসড়া দেখে, কিছু সেভ করতে পারে না।
     * নিচের তালিকার বাইরে সব পাতা বন্ধ (Middleware::auth) — মালিকও অনুমতির ছক থেকে এটা বাড়াতে পারে না।
     */
    private const REVIEWER_PATHS = [
        'GET' => '#^/(messenger|messenger/\d+|orders/create|business/select)$#',
        'POST' => '#^/(messenger/\d+/convert|business/select)$#',
    ];

    public static function reviewerMay(string $method, string $path): bool
    {
        return isset(self::REVIEWER_PATHS[$method]) && preg_match(self::REVIEWER_PATHS[$method], $path) === 1;
    }

    /** @var array<int,array<string,string[]>> */
    private static array $cache = [];

    public static function allows(string $role, string $permission, int $businessId): bool
    {
        if ($role === 'owner') {
            return true;
        }
        return in_array($permission, self::forRole($role, $businessId), true);
    }

    /** @return string[] */
    public static function forRole(string $role, int $businessId): array
    {
        if ($role === 'reviewer') {
            return ['orders.edit'];
        }
        if (!isset(self::$cache[$businessId])) {
            $custom = Settings::get($businessId, 'role_permissions');
            $decoded = $custom ? json_decode($custom, true) : null;
            self::$cache[$businessId] = is_array($decoded) ? $decoded + self::DEFAULTS : self::DEFAULTS;
        }
        return self::$cache[$businessId][$role] ?? [];
    }

    public static function save(int $businessId, array $matrix): void
    {
        $clean = [];
        foreach (array_keys(self::DEFAULTS) as $role) {
            $clean[$role] = array_values(array_intersect(array_keys(self::PERMISSIONS), (array) ($matrix[$role] ?? [])));
        }
        Settings::set($businessId, 'role_permissions', json_encode($clean));
        unset(self::$cache[$businessId]);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
