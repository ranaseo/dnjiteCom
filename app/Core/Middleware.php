<?php
declare(strict_types=1);

namespace App\Core;

final class Middleware
{
    public static function handle(string $name, Request $req): void
    {
        [$name, $arg] = array_pad(explode(':', $name, 2), 2, null);
        match ($name) {
            'auth' => self::auth($req),
            'guest' => Auth::user() ? redirect('/') : null,
            'csrf' => self::csrf($req),
            'perm' => self::perm((string) $arg),
            default => throw new \LogicException("Unknown middleware $name"),
        };
    }

    private static function auth(Request $req): void
    {
        if (!Auth::user()) {
            if ($req->wantsJson()) {
                throw new HttpError(401, 'লগইন প্রয়োজন');
            }
            $_SESSION['_intended'] = $req->path;
            redirect('/login');
        }
        if (!Auth::business() && !str_starts_with($req->path, '/business')) {
            redirect('/business/select');
        }
        if (Auth::isReviewer() && !\App\Services\Permissions::reviewerMay($req->method, $req->path)) {
            if ($req->method === 'GET' && $req->path === '/') {
                redirect('/messenger');
            }
            throw new HttpError(403, 'This test account can only open Messenger Orders. (এই টেস্ট অ্যাকাউন্টে শুধু মেসেঞ্জার অর্ডার খোলা)');
        }
        self::plan($req);
    }

    /** প্ল্যানের মেয়াদ আর ফিচার। মেয়াদ শেষে সব দেখা যায়, নতুন কাজ করা যায় না */
    private static function plan(Request $req): void
    {
        $b = Auth::business();
        if (!$b) {
            return;
        }
        $st = \App\Services\Plans::state($b);
        $msg = null;
        if ($st['status'] === 'expired' && $req->method === 'POST' && !\App\Services\Plans::mayPostWhenExpired($req->path)) {
            $msg = 'প্ল্যানের মেয়াদ শেষ। আপনার সব তথ্য আছে, নতুন কাজ করতে প্ল্যান নবায়ন করুন।';
        } elseif ($f = \App\Services\Plans::missingFeature($st, $req->path)) {
            $msg = '"' . $f . '" আপনার প্ল্যানে নেই। বড় প্ল্যান নিলে চালু হবে।';
        }
        if ($msg === null) {
            return;
        }
        if ($req->wantsJson()) {
            throw new HttpError(402, $msg);
        }
        flash('error', $msg);
        redirect(Auth::can('settings.manage') ? '/billing' : '/');
    }

    private static function csrf(Request $req): void
    {
        if ($req->method === 'POST' && !Csrf::check((string) ($req->post['_token'] ?? $req->header('x-csrf-token') ?? ''))) {
            throw new HttpError(419, 'পেজটির মেয়াদ শেষ হয়েছে। রিফ্রেশ করে আবার চেষ্টা করুন।');
        }
    }

    private static function perm(string $permission): void
    {
        if (!Auth::can($permission)) {
            throw new HttpError(403, 'এই কাজের অনুমতি আপনার নেই।');
        }
    }
}
