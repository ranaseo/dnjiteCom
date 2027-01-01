<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\Activity;
use App\Services\Phone;
use App\Services\Plans;
use App\Services\Telegram;

final class AuthController
{
    private const MAX_ATTEMPTS = 8;
    /** এক IP থেকে ১৫ মিনিটে অ্যাকাউন্ট খোলার চেষ্টা */
    private const MAX_SIGNUPS = 8;

    public function showLogin(Request $req): string
    {
        $canRegister = self::registrationOpen();
        return view('auth/login', ['canRegister' => $canRegister], 'layouts/guest');
    }

    public function login(Request $req): never
    {
        $login = $req->str('login');
        $key = 'login:' . client_ip() . ':' . mb_strtolower($login);
        DB::run('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 900)]);
        $attempts = (int) DB::value('SELECT COUNT(*) FROM login_attempts WHERE ' . DB::ident('key') . ' = ?', [$key]);
        if ($attempts >= self::MAX_ATTEMPTS) {
            flash('error', 'অনেকবার ভুল চেষ্টা হয়েছে। ১৫ মিনিট পর আবার চেষ্টা করুন।');
            redirect('/login');
        }
        if (!Auth::attempt($login, (string) ($req->post['password'] ?? ''))) {
            DB::insert('login_attempts', ['key' => $key, 'created_at' => now()]);
            $_SESSION['_old'] = ['login' => $login];
            flash('error', 'মোবাইল/ইমেইল বা পাসওয়ার্ড মিলছে না।');
            redirect('/login');
        }
        DB::run('DELETE FROM login_attempts WHERE ' . DB::ident('key') . ' = ?', [$key]);
        Activity::log('auth.login');
        $to = $_SESSION['_intended'] ?? '/';
        unset($_SESSION['_intended']);
        redirect(Auth::business() ? $to : '/business/select');
    }

    public function logout(Request $req): never
    {
        \App\Services\PhoneNotice::onLogout();
        Auth::logout();
        redirect('/login');
    }

    /**
     * ALLOW_REGISTRATION: approval (ডিফল্ট — মালিক অনুমোদন দিলে চালু), true (সাথে সাথে চালু), false (বন্ধ)
     */
    private static function registrationMode(): string
    {
        $m = (string) env('ALLOW_REGISTRATION', 'approval');
        return in_array($m, ['true', 'false'], true) ? $m : 'approval';
    }

    public static function registrationOpen(): bool
    {
        return self::registrationMode() !== 'false' || (int) DB::value('SELECT COUNT(*) FROM users') === 0;
    }

    public function showRegister(Request $req): string
    {
        if (!self::registrationOpen()) {
            redirect('/login');
        }
        $first = (int) DB::value('SELECT COUNT(*) FROM users') === 0;
        return view('auth/register', ['first' => $first, 'approval' => !$first && self::registrationMode() === 'approval'], 'layouts/guest');
    }

    public function register(Request $req): never
    {
        if (!self::registrationOpen()) {
            redirect('/login');
        }
        if ($req->str('website') !== '') {
            redirect('/login'); // লুকানো ঘর শুধু বট পূরণ করে
        }
        $key = 'register:' . client_ip();
        if ((int) DB::value('SELECT COUNT(*) FROM login_attempts WHERE ' . DB::ident('key') . ' = ? AND created_at >= ?', [$key, date('Y-m-d H:i:s', time() - 900)]) >= self::MAX_SIGNUPS) {
            throw new \InvalidArgumentException('অনেকবার চেষ্টা হয়েছে। ১৫ মিনিট পর আবার চেষ্টা করুন।');
        }
        DB::insert('login_attempts', ['key' => $key, 'created_at' => now()]);
        $name = mb_substr($req->str('name'), 0, 120);
        $shop = mb_substr($req->str('shop'), 0, 150);
        $phone = Phone::normalize($req->str('phone'));
        $email = $req->str('email') ?: null;
        $password = (string) ($req->post['password'] ?? '');
        $_SESSION['_old'] = ['name' => $name, 'shop' => $shop, 'phone' => $req->str('phone'), 'email' => $email];
        if ($name === '' || $shop === '') {
            throw new \InvalidArgumentException('আপনার নাম ও ব্যবসার নাম দিন');
        }
        if (!$phone) {
            throw new \InvalidArgumentException('সঠিক মোবাইল নম্বর দিন (01XXXXXXXXX)');
        }
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('ইমেইল সঠিক নয়');
        }
        if (mb_strlen($password) < 8) {
            throw new \InvalidArgumentException('পাসওয়ার্ড অন্তত ৮ অক্ষরের হতে হবে');
        }
        if (DB::value('SELECT id FROM users WHERE phone = ? OR (email IS NOT NULL AND lower(email) = lower(?))', [$phone, (string) $email])) {
            throw new \InvalidArgumentException('এই মোবাইল বা ইমেইল দিয়ে আগেই অ্যাকাউন্ট আছে — লগইন করুন');
        }
        $first = (int) DB::value('SELECT COUNT(*) FROM users') === 0;
        $pending = !$first && self::registrationMode() === 'approval';
        $uid = DB::transaction(function () use ($name, $shop, $phone, $email, $password, $first, $pending) {
            $uid = DB::insert('users', [
                'name' => $name, 'phone' => $phone, 'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'is_super_admin' => $first ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $bid = DB::insert('businesses', ['name' => $shop, 'phone' => $phone, 'status' => $pending ? 'pending' : 'active', 'plan' => $first ? 'free' : 'trial', 'plan_expires_at' => $first ? null : Plans::trialEnds(), 'webhook_token' => random_token(24), 'created_at' => now(), 'updated_at' => now()]);
            DB::insert('business_user', ['business_id' => $bid, 'user_id' => $uid, 'role' => 'owner', 'created_at' => now()]);
            return $uid;
        });
        unset($_SESSION['_old']);
        Auth::login($uid);
        if ($pending) {
            Telegram::onSignup($shop, $name, $phone);
            redirect('/business/select');
        }
        flash('success', 'স্বাগতম! প্রথমে সেটিংসে কুরিয়ারের API কী বসান।');
        redirect('/');
    }

    public function selectBusiness(Request $req): string
    {
        $list = Auth::businesses();
        if (count($list) === 1 && !Auth::business()) {
            Auth::switchBusiness((int) $list[0]['id']); // অনুমোদন পাওয়ার পর রিফ্রেশ করলেই ঢুকে যায়
            redirect('/');
        }
        $waiting = $list ? null : DB::one("SELECT b.name, b.status FROM businesses b JOIN business_user bu ON bu.business_id = b.id WHERE bu.user_id = ? AND bu.role = 'owner' AND b.status IN ('pending','rejected','suspended') ORDER BY b.id DESC LIMIT 1", [Auth::id()]);
        return view('auth/select-business', ['businesses' => $list, 'waiting' => $waiting], 'layouts/guest');
    }

    /** মালিক নিজের আরেকটা দোকান খোলেন (যেমন OwnCare BD, Lubab) */
    public function createBusiness(Request $req): never
    {
        $uid = Auth::id();
        // চালু দোকানের মালিক হতে হবে — নইলে অনুমোদনের অপেক্ষায় থাকা কেউ এখান দিয়ে ঢুকে পড়ত
        $isOwner = (bool) DB::value("SELECT COUNT(*) FROM business_user bu JOIN businesses b ON b.id = bu.business_id WHERE bu.user_id = ? AND bu.role = 'owner' AND b.status = 'active'", [$uid]);
        $super = (int) (Auth::user()['is_super_admin'] ?? 0) === 1;
        if (!$isOwner && !$super) {
            throw new \InvalidArgumentException('শুধু দোকানের মালিক নতুন দোকান খুলতে পারেন');
        }
        $name = $req->str('name');
        if ($name === '') {
            throw new \InvalidArgumentException('দোকানের নাম দিন');
        }
        // প্ল্যাটফর্ম মালিকের দোকান ফ্রি; সেলারের দ্বিতীয় দোকানে আবার ট্রায়াল নেই (নইলে বারবার দোকান খুলে ফ্রি চালানো যেত)
        $plan = Auth::isPlatformAdmin() ? ['plan' => 'free', 'plan_expires_at' => null] : ['plan' => 'trial', 'plan_expires_at' => now()];
        $bid = DB::insert('businesses', $plan + ['name' => mb_substr($name, 0, 150), 'phone' => Auth::user()['phone'], 'webhook_token' => random_token(24), 'created_at' => now(), 'updated_at' => now()]);
        DB::insert('business_user', ['business_id' => $bid, 'user_id' => $uid, 'role' => 'owner', 'created_at' => now()]);
        Auth::switchBusiness($bid);
        flash('success', $name . ' খোলা হয়েছে। এই দোকানের কুরিয়ার API আলাদা করে সেটিংসে দিন।');
        redirect('/settings');
    }

    public function switchBusiness(Request $req): never
    {
        if (!Auth::switchBusiness($req->int('business_id'))) {
            flash('error', 'এই ব্যবসায় আপনার অ্যাক্সেস নেই');
            redirect('/business/select');
        }
        redirect('/');
    }
}
