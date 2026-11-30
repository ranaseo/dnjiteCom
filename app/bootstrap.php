<?php
/**
 * DNJ IT eCom — bootstrap.
 * কোনো Composer ডিপেন্ডেন্সি ছাড়া চলে: PHP 8.2+, PDO (SQLite বা MySQL), curl, sodium, mbstring.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require BASE_PATH . '/app/helpers.php';
require BASE_PATH . '/app/Core/Http.php'; // Request, Response, HttpError, HttpRedirect

App\Core\Env::load(BASE_PATH . '/.env');

date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Dhaka'));
mb_internal_encoding('UTF-8');

error_reporting(E_ALL);
ini_set('display_errors', env('APP_DEBUG', 'false') === 'true' ? '1' : '0');
ini_set('log_errors', '1');
// Vercel-এ ফাইলে লেখা যায় না — লগ যায় Vercel-এর Logs-এ
if (!getenv('VERCEL')) {
    ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');
}
