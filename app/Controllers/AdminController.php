<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Services\Phone;
use App\Services\Plans;
use App\Services\Settings;

/** প্ল্যাটফর্মের মালিকের জন্য: দোকানের আবেদন, প্ল্যান, পেমেন্ট আর ডোমেইন */
final class AdminController
{
    private function guard(): void
    {
        if (!Auth::isPlatformAdmin()) {
            throw new HttpError(403, 'এই কাজের অনুমতি আপনার নেই।');
        }
    }

    public function shops(Request $req): string
    {
        $this->guard();
        $sql = "SELECT b.id, b.name, b.status, b.plan, b.plan_expires_at, b.created_at, u.name AS owner, u.phone, u.email, (SELECT COUNT(*) FROM orders o WHERE o.business_id = b.id) AS orders
            FROM businesses b LEFT JOIN business_user bu ON bu.business_id = b.id AND bu.role = 'owner' LEFT JOIN users u ON u.id = bu.user_id";
        return view('admin/shops', [
            'title' => 'দোকান ও বিল',
            'on' => Plans::billingOn(), 'plans' => Plans::all(),
            'payments' => DB::all("SELECT p.*, b.name AS shop FROM plan_payments p JOIN businesses b ON b.id = p.business_id ORDER BY CASE WHEN p.status = 'pending' THEN 0 ELSE 1 END, p.id DESC LIMIT 30"),
            'domains' => DB::all("SELECT d.id, d.host, b.name AS shop FROM domains d JOIN businesses b ON b.id = d.business_id WHERE d.status = 'manual' ORDER BY d.id"),
            'waiting' => DB::all("$sql WHERE b.status = 'pending' ORDER BY b.id"),
            'others' => DB::all("$sql WHERE b.status <> 'pending' ORDER BY b.id DESC LIMIT 200"),
        ]);
    }

    public function approve(Request $req, string $id): never
    {
        $this->decide((int) $id, 'active', ['pending', 'rejected']);
        // ট্রায়াল গোনা শুরু অনুমোদনের দিন থেকে, আবেদনের দিন থেকে নয়
        DB::run("UPDATE businesses SET plan_expires_at = ? WHERE id = ? AND plan = 'trial'", [Plans::trialEnds(), (int) $id]);
        flash('success', 'দোকান চালু হয়েছে — মালিককে জানিয়ে দিন');
        redirect('/admin/shops');
    }

    public function reject(Request $req, string $id): never
    {
        $this->decide((int) $id, 'rejected', ['pending']);
        flash('success', 'আবেদন বাতিল করা হয়েছে');
        redirect('/admin/shops');
    }

    /** চালু দোকান সাময়িক বন্ধ বা আবার চালু (ডেটা থাকে) */
    public function suspend(Request $req, string $id): never
    {
        $this->guard();
        if (DB::value('SELECT 1 FROM business_user WHERE business_id = ? AND user_id = ?', [(int) $id, Auth::id()])) {
            throw new \InvalidArgumentException('নিজের দোকান বন্ধ করা যাবে না');
        }
        $this->decide((int) $id, 'suspended', ['active']);
        flash('success', 'দোকান বন্ধ করা হয়েছে, ডেটা রয়ে গেছে');
        redirect('/admin/shops');
    }

    public function resume(Request $req, string $id): never
    {
        $this->decide((int) $id, 'active', ['suspended']);
        flash('success', 'দোকান আবার চালু হয়েছে');
        redirect('/admin/shops');
    }

    /** নগদ/ব্যাংকে টাকা নিলে বা ছাড় দিলে হাতে মেয়াদ বসানো */
    public function setPlan(Request $req, string $id): never
    {
        $this->guard();
        $plan = $req->str('plan');
        if (!DB::value('SELECT id FROM businesses WHERE id = ?', [(int) $id]) || !in_array($plan, ['free', 'trial', ...Plans::KEYS], true)) {
            throw new HttpError(404);
        }
        $until = $req->str('until');
        if ($plan !== 'free' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $until)) {
            throw new \InvalidArgumentException('মেয়াদ শেষের তারিখ দিন');
        }
        DB::update('businesses', ['plan' => $plan, 'plan_expires_at' => $plan === 'free' ? null : $until . ' 23:59:59', 'updated_at' => now()], ['id' => (int) $id]);
        flash('success', 'প্ল্যান বদলানো হয়েছে');
        redirect('/admin/shops');
    }

    public function payment(Request $req, string $id): never
    {
        $this->guard();
        if ($req->str('decision') === 'approve') {
            $r = Plans::approve((int) $id);
            flash('success', $r['business']['name'] . ': মেয়াদ ' . bn_date($r['until']) . ' পর্যন্ত বাড়ল');
        } else {
            if (DB::update('plan_payments', ['status' => 'rejected', 'note' => mb_substr($req->str('note'), 0, 250) ?: null, 'decided_at' => now()], ['id' => (int) $id, 'status' => 'pending']) !== 1) {
                throw new \InvalidArgumentException('এই পেমেন্টের সিদ্ধান্ত আগেই নেওয়া হয়েছে');
            }
            flash('success', 'পেমেন্ট বাতিল করা হয়েছে');
        }
        redirect('/admin/shops');
    }

    /** Vercel-এ হাতে ডোমেইন যোগ করার পর চালু বলে চিহ্ন */
    public function domainActive(Request $req, string $id): never
    {
        $this->guard();
        DB::update('domains', ['status' => 'active', 'verified_at' => now()], ['id' => (int) $id, 'status' => 'manual']);
        flash('success', 'ডোমেইন চালু হিসেবে চিহ্নিত হয়েছে');
        redirect('/admin/shops');
    }

    public function plans(Request $req): string
    {
        $this->guard();
        return view('admin/plans', ['title' => 'প্ল্যান ও দাম', 'plans' => Plans::all(), 'on' => Plans::billingOn(), 'trial' => Plans::trialDays(), 'grace' => Plans::graceDays(),
            'bkash' => Plans::setting('bkash'), 'nagad' => Plans::setting('nagad'), 'note' => Plans::setting('pay_note')]);
    }

    public function savePlans(Request $req): never
    {
        $this->guard();
        $out = [];
        $num = function (string $v, string $what): float {
            $n = str_replace([',', '৳', ' '], '', en_digits($v));
            if ($n !== '' && (!is_numeric($n) || (float) $n < 0 || (float) $n > 1000000)) {
                throw new \InvalidArgumentException($what . ' সংখ্যায় দিন');
            }
            return round((float) $n, 2);
        };
        foreach (Plans::all() as $k => $old) {
            $in = (array) ($req->post['plan'][$k] ?? []);
            $row = ['name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 40) ?: $old['name'], 'tagline' => mb_substr(trim((string) ($in['tagline'] ?? '')), 0, 120),
                'month' => $num((string) ($in['month'] ?? ''), 'মাসিক দাম'), 'year' => $num((string) ($in['year'] ?? ''), 'বছরের দাম')];
            foreach (array_keys(Plans::LIMITS) as $l) {
                $v = trim((string) ($in[$l] ?? ''));
                $row[$l] = $v === '' ? null : (int) $num($v, Plans::LIMITS[$l]);
            }
            $row['features'] = array_values(array_intersect(array_keys(Plans::FEATURES), array_map('strval', (array) ($in['features'] ?? []))));
            $out[$k] = $row;
        }
        $pay = [];
        foreach (['bkash', 'nagad'] as $m) {
            $v = $req->str($m);
            $pay[$m] = $v === '' ? '' : (Phone::normalize($v) ?? throw new \InvalidArgumentException('bKash/Nagad নম্বর ০১ দিয়ে ১১ অঙ্কে দিন'));
        }
        $on = $req->str('billing_on') === '1';
        if ($on && !array_filter($out, fn($p) => $p['month'] > 0)) {
            throw new \InvalidArgumentException('চালু করার আগে অন্তত একটা প্ল্যানের মাসিক দাম দিন');
        }
        if ($on && !array_filter($pay)) {
            throw new \InvalidArgumentException('চালু করার আগে টাকা নেওয়ার bKash বা Nagad নম্বর দিন');
        }
        $was = Plans::billingOn();
        $set = fn(string $k, string $v) => Settings::set(Plans::PLATFORM, 'platform_' . $k, $v);
        $set('plans', (string) json_encode($out, JSON_UNESCAPED_UNICODE));
        $set('trial_days', (string) max(0, min(90, (int) en_digits($req->str('trial_days', '7')))));
        $set('grace_days', (string) max(0, min(30, (int) en_digits($req->str('grace_days', '3')))));
        $set('pay_note', mb_substr($req->str('pay_note'), 0, 250));
        foreach ($pay as $m => $v) {
            $set($m, $v);
        }
        $set('billing_on', $on ? '1' : '0');
        if ($on && !$was) {
            // আগে থেকে থাকা সেলারদের ট্রায়াল আজ থেকে শুরু, যাতে চালু করামাত্র কেউ আটকে না যায়
            DB::run("UPDATE businesses SET plan_expires_at = ? WHERE plan = 'trial' AND status = 'active'", [Plans::trialEnds()]);
        }
        flash('success', $on ? 'সেভ হয়েছে। দাম এখন হোমপেজে দেখাচ্ছে।' : 'সেভ হয়েছে। বিলিং এখনো বন্ধ।');
        redirect('/admin/plans');
    }

    /** নির্দিষ্ট অবস্থায় থাকলে তবেই বদলায়, দুবার চাপলে বা পুরোনো পাতা থেকে এলে ৪০৪ */
    private function decide(int $id, string $to, array $from): void
    {
        $this->guard();
        $b = DB::one('SELECT id, status FROM businesses WHERE id = ?', [$id]);
        if (!$b || !in_array($b['status'], $from, true)) {
            throw new HttpError(404);
        }
        DB::update('businesses', ['status' => $to, 'updated_at' => now()], ['id' => $id]);
    }
}
