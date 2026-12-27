<?php
declare(strict_types=1);

namespace App;

use App\Core\HttpError;
use App\Core\HttpRedirect;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

final class Kernel
{
    private static ?Router $router = null;

    public static function router(): Router
    {
        if (self::$router === null) {
            self::$router = new Router();
            $r = self::$router;
            require BASE_PATH . '/app/routes.php';
        }
        return self::$router;
    }

    /** @param array|false|null $store স্টোরের context (null = এখানে খুঁজে দেখি, false = প্যানেল) */
    public static function handle(Request $req, array|false|null $store = null): Response
    {
        $store ??= \App\Services\Storefront::detect($req) ?? false;
        $res = $store ? \App\Services\Storefront::handle($req, $store) : self::dispatch($req);
        // রিডাইরেক্ট বা এরর হলেও (অর্ডার সেভ হয়ে রিডাইরেক্ট — সবচেয়ে সাধারণ) বাকি নোটিফিকেশন পাঠাই
        self::drainOutbox($req);
        return $res;
    }

    private static function dispatch(Request $req): Response
    {
        try {
            $res = self::router()->dispatch($req);
            unset($_SESSION['_old']);
            return self::localize($req, $res);
        } catch (HttpRedirect $r) {
            return new Response('', 302, ['Location' => $r->location]);
        } catch (HttpError $e) {
            return self::error($req, $e->status, $e->getMessage());
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            // ব্যবহারকারীর ভুল (ফর্মে ভুল তথ্য ইত্যাদি) — বার্তা দেখিয়ে আগের পেজে ফেরত
            if ($req->isPost() && !$req->wantsJson() && !($e instanceof \PDOException)) {
                $_SESSION['_old'] = array_diff_key($req->post, array_flip(array_merge(['password', 'password_confirmation', '_token'], \App\Services\Settings::SECRET_KEYS)));
                flash('error', $e->getMessage());
                $ref = (string) ($req->header('referer') ?? '');
                $host = parse_url($ref, PHP_URL_HOST);
                return new Response('', 302, ['Location' => ($host && $host === parse_url('http://' . ($req->header('host') ?? ''), PHP_URL_HOST)) ? $ref : url('/')]);
            }
            if ($req->wantsJson() && !($e instanceof \PDOException)) {
                return self::localize($req, Response::json(['ok' => false, 'error' => $e->getMessage()], 422));
            }
            return self::fatal($req, $e);
        } catch (\Throwable $e) {
            return self::fatal($req, $e);
        }
    }

    /** ইংরেজি বেছে নিলে প্যানেলের JSON বার্তাও ইংরেজিতে */
    private static function localize(Request $req, Response $res): Response
    {
        if (!str_contains($res->headers['Content-Type'] ?? '', 'json') || preg_match('#^/(webhook|cron|collect|health)#', $req->path) || !\App\Services\Lang::isEnglish()) {
            return $res;
        }
        $data = json_decode($res->body, true);
        return is_array($data) ? Response::json(\App\Services\Lang::json($data), $res->status) : $res;
    }

    /**
     * রিকোয়েস্টের শেষে অল্প সময়ের মধ্যে বাকি নোটিফিকেশন/ট্র্যাকিং পাঠানো (বাকি থাকলে cron পাঠাবে)।
     * এখানকার কোনো ভুলে ব্যবহারকারীর পেজ যেন ভাঙে না।
     */
    private static function drainOutbox(Request $req): void
    {
        if (str_starts_with($req->path, '/cron') || str_starts_with($req->path, '/health') || str_starts_with($req->path, '/collect')) {
            return;
        }
        try {
            if (\App\Services\Outbox::hasDue()) {
                \App\Services\Outbox::drain(3.0, 8);
            }
            if (\App\Services\AutoCall::hasWork()) {
                \App\Services\AutoCall::run(3.0, 2);
            }
        } catch (\Throwable $e) {
            error_log('[outbox] ' . $e->getMessage());
        }
    }

    private static function fatal(Request $req, \Throwable $e): Response
    {
        error_log(sprintf("[%s] %s: %s in %s:%d\n%s", date('c'), $e::class, $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString()));
        $msg = env('APP_DEBUG', 'false') === 'true' ? $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : 'কিছু একটা সমস্যা হয়েছে। আবার চেষ্টা করুন।';
        return self::error($req, 500, $msg);
    }

    private static function error(Request $req, int $status, string $message): Response
    {
        $titles = [403 => 'অনুমতি নেই', 404 => 'পেজ পাওয়া যায়নি', 405 => 'এই পদ্ধতি চলবে না', 419 => 'মেয়াদ শেষ', 401 => 'লগইন প্রয়োজন', 500 => 'সার্ভার সমস্যা'];
        if ($req->wantsJson() || str_starts_with($req->path, '/webhook') || str_starts_with($req->path, '/api')) {
            return Response::json(['ok' => false, 'error' => $message ?: ($titles[$status] ?? 'Error')], $status);
        }
        $body = view('errors/error', ['status' => $status, 'title' => $titles[$status] ?? 'সমস্যা', 'message' => $message], 'layouts/guest');
        return new Response($body, $status);
    }
}
