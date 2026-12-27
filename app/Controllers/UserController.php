<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\Activity;
use App\Services\Permissions;
use App\Services\Phone;

final class UserController
{
    public function index(Request $req): string
    {
        $b = bid();
        $users = DB::all('SELECT u.id, u.name, u.phone, u.email, u.last_login_at, bu.role FROM users u JOIN business_user bu ON bu.user_id = u.id WHERE bu.business_id = ? ORDER BY bu.role = ? DESC, u.name', [$b, 'owner']);
        $matrix = [];
        foreach (array_keys(Permissions::DEFAULTS) as $role) {
            $matrix[$role] = Permissions::forRole($role, $b);
        }
        return view('users/index', ['title' => 'টিম ও অনুমতি', 'users' => $users, 'matrix' => $matrix]);
    }

    public function store(Request $req): never
    {
        $b = bid();
        $name = $req->str('name');
        $phone = Phone::normalize($req->str('phone'));
        $role = $req->str('role');
        $password = (string) ($req->post['password'] ?? '');
        if ($name === '' || !$phone) {
            throw new \InvalidArgumentException('নাম ও সঠিক মোবাইল নম্বর দিন');
        }
        if (!isset(Permissions::ROLES[$role]) || $role === 'owner') {
            throw new \InvalidArgumentException('রোল বাছাই করুন');
        }
        \App\Services\Plans::ensureRoom($b, 'staff');
        $user = DB::one('SELECT * FROM users WHERE phone = ?', [$phone]);
        if (!$user) {
            if (mb_strlen($password) < 8) {
                throw new \InvalidArgumentException('নতুন স্টাফের জন্য অন্তত ৮ অক্ষরের পাসওয়ার্ড দিন');
            }
            $uid = DB::insert('users', ['name' => $name, 'phone' => $phone, 'password' => password_hash($password, PASSWORD_DEFAULT), 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $uid = (int) $user['id'];
            if (DB::value('SELECT id FROM business_user WHERE business_id = ? AND user_id = ?', [$b, $uid])) {
                throw new \InvalidArgumentException('এই স্টাফ আগেই টিমে আছে');
            }
        }
        DB::insert('business_user', ['business_id' => $b, 'user_id' => $uid, 'role' => $role, 'created_at' => now()]);
        Activity::log('user.added', 'user', $uid, ['role' => $role]);
        flash('success', $name . ' টিমে যোগ হয়েছে। লগইন: ' . $phone);
        redirect('/users');
    }

    public function role(Request $req, string $id): never
    {
        $role = $req->str('role');
        if (!isset(Permissions::ROLES[$role]) || $role === 'owner' || (int) $id === Auth::id()) {
            throw new \InvalidArgumentException('এই রোল বদলানো যাবে না');
        }
        DB::run("UPDATE business_user SET role = ? WHERE business_id = ? AND user_id = ? AND role != 'owner'", [$role, bid(), (int) $id]);
        Activity::log('user.role', 'user', (int) $id, ['role' => $role]);
        flash('success', 'রোল বদলানো হয়েছে');
        redirect('/users');
    }

    public function remove(Request $req, string $id): never
    {
        if ((int) $id === Auth::id()) {
            throw new \InvalidArgumentException('নিজেকে বাদ দেওয়া যাবে না');
        }
        DB::run("DELETE FROM business_user WHERE business_id = ? AND user_id = ? AND role != 'owner'", [bid(), (int) $id]);
        Activity::log('user.removed', 'user', (int) $id);
        flash('success', 'স্টাফকে টিম থেকে বাদ দেওয়া হয়েছে');
        redirect('/users');
    }

    public function permissions(Request $req): never
    {
        Permissions::save(bid(), (array) ($req->post['perm'] ?? []));
        Activity::log('permissions.saved');
        flash('success', 'অনুমতি সেভ হয়েছে');
        redirect('/users');
    }

    public function profile(Request $req): string
    {
        return view('users/profile', ['title' => 'আমার প্রোফাইল', 'user' => DB::one('SELECT * FROM users WHERE id = ?', [Auth::id()])]);
    }

    public function updateProfile(Request $req): never
    {
        $user = DB::one('SELECT * FROM users WHERE id = ?', [Auth::id()]);
        $name = $req->str('name');
        if ($name === '') {
            throw new \InvalidArgumentException('নাম দিন');
        }
        $phone = \App\Services\Phone::normalize($req->str('phone', (string) $user['phone']));
        $email = array_key_exists('email', $req->post) ? (strtolower($req->str('email')) ?: null) : $user['email'];
        if (!$phone) {
            throw new \InvalidArgumentException('সঠিক মোবাইল নম্বর দিন (01XXXXXXXXX)');
        }
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('ইমেইল সঠিক নয়');
        }
        if (DB::value('SELECT id FROM users WHERE id <> ? AND (phone = ? OR (email IS NOT NULL AND lower(email) = lower(?)))', [$user['id'], $phone, (string) $email])) {
            throw new \InvalidArgumentException('এই মোবাইল বা ইমেইল আরেকটা অ্যাকাউন্টে আছে');
        }
        $upd = ['name' => $name, 'phone' => $phone, 'email' => $email, 'updated_at' => now()];
        $new = (string) ($req->post['new_password'] ?? '');
        if ($new !== '') {
            if (!password_verify((string) ($req->post['current_password'] ?? ''), $user['password'])) {
                throw new \InvalidArgumentException('বর্তমান পাসওয়ার্ড মিলছে না');
            }
            if (mb_strlen($new) < 8) {
                throw new \InvalidArgumentException('নতুন পাসওয়ার্ড অন্তত ৮ অক্ষরের হতে হবে');
            }
            $upd['password'] = password_hash($new, PASSWORD_DEFAULT);
        }
        DB::update('users', $upd, ['id' => $user['id']]);
        flash('success', 'প্রোফাইল আপডেট হয়েছে');
        redirect('/profile');
    }
}
