<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\Permissions;

final class Auth
{
    private static ?array $user = null;
    private static ?array $business = null;
    private static bool $loaded = false;

    public static function attempt(string $login, string $password): bool
    {
        $login = trim(en_digits($login));
        $phone = \App\Services\Phone::normalize($login);
        $user = $phone
            ? DB::one('SELECT * FROM users WHERE phone = ?', [$phone])
            : DB::one('SELECT * FROM users WHERE lower(email) = lower(?)', [$login]);
        if (!$user || !password_verify($password, $user['password'])) {
            return false;
        }
        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password' => password_hash($password, PASSWORD_DEFAULT)], ['id' => $user['id']]);
        }
        self::login((int) $user['id']);
        return true;
    }

    public static function login(int $userId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        DB::update('users', ['last_login_at' => now()], ['id' => $userId]);
        $businesses = self::businesses($userId);
        $_SESSION['business_id'] = count($businesses) === 1 ? (int) $businesses[0]['id'] : null;
        self::$loaded = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
            session_regenerate_id(true);
        }
        self::$user = self::$business = null;
        self::$loaded = false;
    }

    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        self::$user = null;
        self::$business = null;
        $uid = $_SESSION['user_id'] ?? null;
        if (!$uid) {
            return;
        }
        self::$user = DB::one('SELECT id, name, phone, email, is_super_admin FROM users WHERE id = ?', [(int) $uid]);
        $bid = $_SESSION['business_id'] ?? null;
        if (self::$user && $bid) {
            self::$business = DB::one(
                'SELECT b.*, bu.role FROM businesses b JOIN business_user bu ON bu.business_id = b.id WHERE b.id = ? AND bu.user_id = ? AND b.status = ?',
                [(int) $bid, (int) $uid, 'active']
            );
        }
    }

    public static function user(): ?array
    {
        self::load();
        return self::$user;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function business(): ?array
    {
        self::load();
        return self::$business;
    }

    public static function role(): ?string
    {
        return self::business()['role'] ?? null;
    }

    /**
     * প্ল্যাটফর্মের মালিক (নতুন দোকান অনুমোদন দেন)। is_super_admin কেউ না থাকলে সবচেয়ে পুরোনো অ্যাকাউন্ট।
     */
    public static function isPlatformAdmin(): bool
    {
        $u = self::user();
        if (!$u) {
            return false;
        }
        if ((int) $u['is_super_admin'] === 1) {
            return true;
        }
        return !DB::value('SELECT id FROM users WHERE is_super_admin = 1 LIMIT 1') && (int) DB::value('SELECT MIN(id) FROM users') === (int) $u['id'];
    }

    /** Meta অ্যাপ রিভিউয়ার — শুধু পরীক্ষার খসড়া দেখে */
    public static function isReviewer(): bool
    {
        return self::role() === 'reviewer';
    }

    public static function switchBusiness(int $businessId): bool
    {
        $uid = self::id();
        if (!$uid) {
            return false;
        }
        $ok = DB::value('SELECT COUNT(*) FROM business_user WHERE business_id = ? AND user_id = ?', [$businessId, $uid]);
        if (!$ok) {
            return false;
        }
        $_SESSION['business_id'] = $businessId;
        self::$loaded = false;
        return true;
    }

    /** @return array<int,array<string,mixed>> */
    public static function businesses(?int $userId = null): array
    {
        $userId ??= self::id();
        return DB::all(
            'SELECT b.id, b.name, bu.role FROM businesses b JOIN business_user bu ON bu.business_id = b.id WHERE bu.user_id = ? AND b.status = ? ORDER BY b.name',
            [$userId, 'active']
        );
    }

    public static function can(string $permission): bool
    {
        $role = self::role();
        if ($role === null) {
            return false;
        }
        return Permissions::allows($role, $permission, (int) self::business()['id']);
    }

    /** টেস্টের জন্য ক্যাশ রিসেট */
    public static function refresh(): void
    {
        self::$loaded = false;
    }
}
