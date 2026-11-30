<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\Activity;
use App\Services\Phone;

final class AuthController
{
    private const MAX_ATTEMPTS = 8;

    public function showLogin(Request $req): string
    {
        $canRegister = $this->registrationOpen();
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
        Auth::logout();
        redirect('/login');
    }

    private function registrationOpen(): bool
    {
        return env('ALLOW_REGISTRATION', 'false') === 'true' || (int) DB::value('SELECT COUNT(*) FROM users') === 0;
    }

    public function showRegister(Request $req): string
    {
        if (!$this->registrationOpen()) {
            redirect('/login');
        }
        return view('auth/register', ['first' => (int) DB::value('SELECT COUNT(*) FROM users') === 0], 'layouts/guest');
    }

    public function register(Request $req): never
    {
        if (!$this->registrationOpen()) {
            redirect('/login');
        }
        $name = $req->str('name');
        $shop = $req->str('shop');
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
        $uid = DB::transaction(function () use ($name, $shop, $phone, $email, $password, $first) {
            $uid = DB::insert('users', [
                'name' => $name, 'phone' => $phone, 'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'is_super_admin' => $first ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $bid = DB::insert('businesses', ['name' => $shop, 'phone' => $phone, 'webhook_token' => random_token(24), 'created_at' => now(), 'updated_at' => now()]);
            DB::insert('business_user', ['business_id' => $bid, 'user_id' => $uid, 'role' => 'owner', 'created_at' => now()]);
            return $uid;
        });
        unset($_SESSION['_old']);
        Auth::login($uid);
        flash('success', 'স্বাগতম! প্রথমে সেটিংসে কুরিয়ারের API কী বসান।');
        redirect('/');
    }

    public function selectBusiness(Request $req): string
    {
        return view('auth/select-business', ['businesses' => Auth::businesses()], 'layouts/guest');
    }

    /** মালিক নিজের আরেকটা দোকান খোলেন (যেমন OwnCare BD, Lubab) */
    public function createBusiness(Request $req): never
    {
        $uid = Auth::id();
        $isOwner = (bool) DB::value("SELECT COUNT(*) FROM business_user WHERE user_id = ? AND role = 'owner'", [$uid]);
        $super = (int) (Auth::user()['is_super_admin'] ?? 0) === 1;
        if (!$isOwner && !$super) {
            throw new \InvalidArgumentException('শুধু দোকানের মালিক নতুন দোকান খুলতে পারেন');
        }
        $name = $req->str('name');
        if ($name === '') {
            throw new \InvalidArgumentException('দোকানের নাম দিন');
        }
        $bid = DB::insert('businesses', ['name' => mb_substr($name, 0, 150), 'phone' => Auth::user()['phone'], 'webhook_token' => random_token(24), 'created_at' => now(), 'updated_at' => now()]);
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
