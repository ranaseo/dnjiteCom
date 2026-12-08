<?php
declare(strict_types=1);

use App\Core\HttpError;
use App\Core\HttpRedirect;
use App\Core\Request;
use App\Core\Response;

// `php -S` দিয়ে চালালে আসল ফাইল (CSS, JS, ফন্ট) সরাসরি দেওয়া
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($file !== __DIR__ . '/' && is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

$https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
// প্রথম deploy-এ দরকারি সেটিং না থাকলে বাংলায় নির্দেশনা দেখাই
$missing = [];
$rawKey = (string) env('APP_KEY', '');
if (strlen((string) base64_decode(str_starts_with($rawKey, 'base64:') ? substr($rawKey, 7) : $rawKey, true)) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
    $missing['APP_KEY'] = App\Core\Crypto::generateKey();
}
if (getenv('VERCEL') && !env('DATABASE_URL') && !env('POSTGRES_URL')) {
    $missing['DATABASE_URL'] = null;
}
if (getenv('VERCEL') && !env('CRON_SECRET')) {
    $missing['CRON_SECRET'] = random_token(24);
}
if ($missing) {
    http_response_code(503);
    echo App\Core\View::render('errors/setup', ['missing' => $missing], 'layouts/guest');
    return;
}

if (env('AUTO_MIGRATE', getenv('VERCEL') ? 'true' : 'false') === 'true') {
    App\Core\Migrator::auto();
}
// অনলাইন স্টোর (shop.dnjit.com/<slug>, /s/<slug>, নিজের ডোমেইন) — সেশন/লগইন ছাড়াই
$req = Request::capture();
$store = App\Services\Storefront::detect($req) ?? false;
if ($store) {
    $response = App\Kernel::handle($req, $store);
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    $response->send();
    return;
}

if (env('SESSION_DRIVER', getenv('VERCEL') ? 'database' : 'file') === 'database') {
    session_set_save_handler(new App\Core\DbSessionHandler(), true);
}
session_name('dnjecom');
session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 14,
    'path' => '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$response = App\Kernel::handle($req, false);

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
$response->send();
