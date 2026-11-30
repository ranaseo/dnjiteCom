<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function check(string $token): bool
    {
        return !empty($_SESSION['_csrf']) && $token !== '' && hash_equals($_SESSION['_csrf'], $token);
    }
}
