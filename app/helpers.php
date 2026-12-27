<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Env;
use App\Core\View;

function env(string $key, ?string $default = null): ?string
{
    return Env::get($key, $default);
}

/** HTML এস্কেপ — টেমপ্লেটে সব ইউজার ডেটা এটা দিয়ে দেখাতে হবে */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** ইংরেজি টেমপ্লেটে e()-র জায়গায়: প্যানেলের নিজের লেবেল হলে অনুবাদ, নইলে হুবহু */
function te(mixed $value): string
{
    return e(App\Services\Lang::tr((string) ($value ?? '')));
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function url(string $path = '', array $query = []): string
{
    $base = rtrim((string) env('APP_URL', ''), '/');
    if ($base === '' && !empty($_SERVER['HTTP_HOST'])) {
        $https = ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off');
        $base = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
    }
    $u = $base . '/' . ltrim($path, '/');
    if ($query) {
        $u .= '?' . http_build_query($query);
    }
    return $u;
}

function asset(string $path): string
{
    // ফাইলের কনটেন্ট-হ্যাশ দিয়ে ভার্সন (Vercel-এ filemtime সবসময় ০, তাই আগে ক্যাশ বদলাত না)
    static $cache = [];
    $file = BASE_PATH . '/public/assets/' . $path;
    $cache[$path] ??= is_file($file) ? substr(md5_file($file), 0, 8) : '1';
    return url('assets/' . $path) . '?v=' . $cache[$path];
}

function view(string $template, array $data = [], ?string $layout = 'layouts/app'): string
{
    return View::render($template, $data, $layout);
}

function redirect(string $path, array $query = []): never
{
    throw new App\Core\HttpRedirect(str_starts_with($path, 'http') ? $path : url($path, $query));
}

function back(): never
{
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    // শুধু নিজের সাইটের ভেতরে ফেরত পাঠাই (open redirect ঠেকাতে)
    $host = parse_url($ref, PHP_URL_HOST);
    if ($ref !== '' && $host !== null && $host === parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
        redirect($ref);
    }
    redirect('/');
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int,array{type:string,message:string}> */
function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

function csrf_token(): string
{
    return App\Core\Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function auth(): ?array
{
    return Auth::user();
}

function business(): ?array
{
    return Auth::business();
}

function bid(): int
{
    $b = Auth::business();
    if (!$b) {
        throw new RuntimeException('No active business');
    }
    return (int) $b['id'];
}

function can(string $permission): bool
{
    return Auth::can($permission);
}

/** ইংরেজি সংখ্যাকে বাংলা সংখ্যায় */
function bn(mixed $value): string
{
    if (App\Services\Lang::active()) {
        return en_digits((string) $value);
    }
    return strtr((string) $value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
}

/** বাংলা সংখ্যাকে ইংরেজিতে (ইনপুট পরিষ্কার করার জন্য) */
function en_digits(string $value): string
{
    return strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
}

/** টাকার ফরম্যাট: ৳১২,৩৪৫ (দক্ষিণ এশীয় কমা নয়, সহজ হাজার-কমা) */
function money(mixed $amount, bool $withSymbol = true): string
{
    $n = (float) $amount;
    $neg = $n < 0;
    $s = number_format(abs($n), (fmod(abs($n), 1.0) > 0.001) ? 2 : 0);
    return ($neg ? '−' : '') . ($withSymbol ? '৳' : '') . bn($s);
}

/** গ্রাহকের কাছে যাওয়া বাংলা লেখার সংখ্যা: প্যানেল ইংরেজিতে থাকলেও বাংলা অঙ্ক */
function bn_always(int|float|string $v): string
{
    return strtr((string) $v, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
}

function bn_date(?string $datetime, bool $withTime = false): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return e($datetime);
    }
    $months = ['জানু', 'ফেব্রু', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টে', 'অক্টো', 'নভে', 'ডিসে'];
    if (App\Services\Lang::active()) {
        return date('j M' . (date('Y', $ts) !== date('Y') ? ' Y' : '') . ($withTime ? ', g:i A' : ''), $ts);
    }
    $s = bn(date('j', $ts)) . ' ' . $months[(int) date('n', $ts) - 1];
    if (date('Y', $ts) !== date('Y')) {
        $s .= ' ' . bn(date('Y', $ts));
    }
    if ($withTime) {
        $s .= ', ' . bn(date('g:i', $ts)) . (date('A', $ts) === 'AM' ? ' AM' : ' PM');
    }
    return $s;
}

function random_token(int $bytes = 24): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function request_path(): string
{
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = parse_url((string) env('APP_URL', ''), PHP_URL_PATH) ?: '';
    if ($base !== '' && $base !== '/' && str_starts_with($uri, $base)) {
        $uri = substr($uri, strlen($base)) ?: '/';
    }
    return '/' . trim($uri, '/');
}

function active_nav(string $prefix): string
{
    $p = request_path();
    $on = $prefix === '/' ? $p === '/' : str_starts_with($p, $prefix);
    return $on ? 'bg-emerald-50 text-emerald-800 font-semibold' : 'text-slate-600 hover:bg-slate-100';
}

function status_label(string $status): string
{
    return App\Services\OrderStatus::label($status);
}

function status_badge(string $status): string
{
    return '<span class="badge ' . App\Services\OrderStatus::color($status) . '">' . (App\Services\Lang::active() ? te(status_label($status)) : e(status_label($status))) . '</span>';
}
