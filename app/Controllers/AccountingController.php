<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\AccountingService;
use App\Services\Activity;
use App\Services\FacebookAds;
use App\Services\Settings;
use App\Services\StoreService;

/** মার্কেটিং ও হিসাব: ডলার রেট, বিজ্ঞাপন খরচ, বিক্রি গণার নিয়ম */
final class AccountingController
{
    public function index(Request $req): string
    {
        $b = bid();
        $tab = in_array($req->str('tab'), ['settings', 'ads', 'facebook'], true) ? $req->str('tab') : 'settings';
        $month = preg_match('/^\d{4}-\d{2}$/', $req->str('month')) ? $req->str('month') : date('Y-m');
        $from = "$month-01";
        $to = date('Y-m-t', strtotime($from));
        $s = StoreService::settings($b);
        return view('accounting/index', [
            'title' => 'মার্কেটিং ও হিসাব', 'tab' => $tab, 'month' => $month,
            'rate' => AccountingService::currentRate($b),
            'rates' => DB::all('SELECT * FROM fx_rates WHERE business_id = ? ORDER BY effective_on DESC LIMIT 50', [$b]),
            'currency' => AccountingService::adCurrency($b),
            'fee' => AccountingService::feePercent($b),
            'basis' => AccountingService::saleBasis($b),
            'inside' => (float) Settings::get($b, 'default_delivery_charge', $s['store_delivery_inside']),
            'outside' => (float) $s['store_delivery_outside'],
            'spends' => $tab === 'ads' ? DB::all('SELECT a.*, u.name AS user_name FROM ad_spends a LEFT JOIN users u ON u.id = a.created_by WHERE a.business_id = ? AND a.spent_on BETWEEN ? AND ? ORDER BY a.spent_on DESC, a.id DESC', [$b, $from, $to]) : [],
            'spendSum' => AccountingService::adSpend($b, $from, $to),
            'fb' => ['donors' => $tab === 'facebook' ? FacebookAds::donors($b, (int) Auth::id()) : [], 'on' => FacebookAds::connected($b), 'token' => Settings::masked($b, 'fbads_token'), 'accounts' => FacebookAds::accounts($b), 'list' => json_decode((string) Settings::get($b, 'fbads_list', '[]'), true) ?: [], 'at' => Settings::get($b, 'fbads_synced_at'), 'error' => Settings::get($b, 'fbads_error'), 'overlap' => $tab === 'settings' ? 0 : FacebookAds::overlapDays($b)],
            'canSettings' => Auth::can('settings.manage'),
        ]);
    }

    /** টোকেন যাচাই, অ্যাকাউন্ট বাছাই, তারপর গত ৯০ দিনের খরচ আনা */
    public function facebook(Request $req): never
    {
        $b = bid();
        $back = fn() => redirect('/accounting', ['tab' => 'facebook']);
        if ($req->str('forget') === '1') {
            foreach (['fbads_token', 'fbads_accounts', 'fbads_list', 'fbads_synced_at', 'fbads_error'] as $k) {
                Settings::set($b, $k, null);
            }
            flash('success', 'ফেসবুক অ্যাড অ্যাকাউন্ট সরানো হয়েছে। আগে আসা খরচ থেকে যাবে');
            $back();
        }
        $from = $req->int('from_shop');
        if ($from) {
            if (!isset(FacebookAds::donors($b, (int) Auth::id())[$from])) {
                throw new \InvalidArgumentException('ওই দোকানের টোকেন ব্যবহার করা যাবে না');
            }
            $t = (string) Settings::get($from, 'fbads_token', '');
        } else {
            $t = trim($req->str('fbads_token'));
        }
        if ($t !== '' && !str_contains($t, '•')) {
            if (!preg_match('/^EA[A-Za-z0-9]{40,}$/', $t)) {
                throw new \InvalidArgumentException('টোকেন EA দিয়ে শুরু হয়, আবার কপি করুন');
            }
            $list = FacebookAds::available($t);
            if (!$list) {
                throw new \InvalidArgumentException('এই টোকেনে কোনো অ্যাড অ্যাকাউন্ট নেই। System user-কে অ্যাড অ্যাকাউন্টের অনুমতি দিন');
            }
            Settings::set($b, 'fbads_token', $t);
            Settings::set($b, 'fbads_list', json_encode($list, JSON_UNESCAPED_UNICODE));
            Activity::log('settings.saved', 'settings', null, ['section' => 'facebook-ads']);
            if ($from || count($list) > 1) { // অন্য দোকানের টোকেনে একটাই থাকলে সেটা ওই দোকানেরই হতে পারে, তাই নিজে বাছাই হয় না
                flash('success', 'টোকেন ঠিক আছে। এবার এই দোকানের অ্যাড অ্যাকাউন্ট বাছাই করুন');
                $back();
            }
            $pick = [$list[0]['id']];
        } else {
            $pick = array_map('strval', (array) ($req->post['accounts'] ?? []));
        }
        $list = json_decode((string) Settings::get($b, 'fbads_list', '[]'), true) ?: [];
        $chosen = array_values(array_filter($list, fn($a) => in_array($a['id'], $pick, true)));
        if (!$chosen) {
            throw new \InvalidArgumentException('অন্তত একটা অ্যাড অ্যাকাউন্ট বাছাই করুন');
        }
        foreach ($chosen as $a) {
            if (!isset(AccountingService::CURRENCIES[$a['currency']])) {
                throw new \InvalidArgumentException('শুধু ডলার বা টাকার অ্যাড অ্যাকাউন্ট যুক্ত করা যায়');
            }
            if ($a['currency'] === 'USD' && AccountingService::currentRate($b) === null) {
                throw new \InvalidArgumentException('আগে "হিসাব সেটিংস" থেকে ডলার রেট দিন, তারপর অ্যাকাউন্ট বাছাই করুন');
            }
        }
        // বাদ দেওয়া অ্যাকাউন্টের আগে আসা খরচও সরে যাক, নইলে অন্য দোকানের খরচ হিসাবে থেকে যায়
        foreach (FacebookAds::accounts($b) as $old) {
            if (!in_array($old['id'], $pick, true)) {
                DB::run("DELETE FROM ad_spends WHERE business_id = ? AND source = 'meta' AND ref LIKE ?", [$b, $old['id'] . ':%']);
            }
        }
        Settings::set($b, 'fbads_accounts', json_encode($chosen, JSON_UNESCAPED_UNICODE));
        $r = FacebookAds::sync($b, 90);
        flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'যুক্ত হয়েছে। গত ৯০ দিনের খরচ এসেছে, এখন থেকে নিজে আসবে' : (string) $r['error']);
        $r['ok'] ? redirect('/reports/profit') : $back();
    }

    public function facebookSync(Request $req): never
    {
        if (!FacebookAds::connected(bid())) {
            throw new \InvalidArgumentException('আগে ফেসবুক অ্যাড অ্যাকাউন্ট যুক্ত করুন');
        }
        $r = FacebookAds::sync(bid(), 7);
        flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'ফেসবুকের খরচ হালনাগাদ হয়েছে' : (string) $r['error']);
        back();
    }

    public function saveSettings(Request $req): never
    {
        $b = bid();
        $rate = $req->num('rate');
        if ($rate > 0) {
            AccountingService::setRate($b, $rate, $req->str('effective_on') ?: today());
        }
        $cur = $req->str('ad_currency');
        Settings::set($b, 'acc_ad_currency', isset(AccountingService::CURRENCIES[$cur]) ? $cur : 'USD');
        $fee = $req->num('ad_fee_percent');
        if ($fee < 0 || $fee > 50) {
            throw new \InvalidArgumentException('বাড়তি ফি ০ থেকে ৫০%-এর মধ্যে দিন');
        }
        Settings::set($b, 'acc_ad_fee_percent', (string) round($fee, 2));
        $basis = $req->str('sale_basis');
        Settings::set($b, 'acc_sale_basis', isset(AccountingService::SALE_BASIS[$basis]) ? $basis : 'delivered');
        Activity::log('settings.saved', 'settings', null, ['section' => 'accounting']);
        flash('success', 'হিসাবের সেটিংস সেভ হয়েছে');
        redirect('/accounting');
    }

    public function deleteRate(Request $req, string $id): never
    {
        DB::run('DELETE FROM fx_rates WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        flash('success', 'রেট মুছে ফেলা হয়েছে (আগে লেখা খরচ আগের রেটেই থাকবে)');
        redirect('/accounting');
    }

    public function addSpend(Request $req): never
    {
        $date = $req->str('spent_on') ?: today();
        $id = AccountingService::addSpend(bid(), $date, $req->str('platform'), $req->num('amount'), $req->str('currency'), $req->str('campaign'), $req->str('note'));
        Activity::log('ad_spend.created', 'ad_spend', $id, ['amount' => $req->num('amount'), 'currency' => $req->str('currency')]);
        flash('success', 'বিজ্ঞাপন খরচ যোগ হয়েছে: ' . money(DB::value('SELECT amount_bdt FROM ad_spends WHERE id = ?', [$id])));
        redirect('/accounting', ['tab' => 'ads', 'month' => substr($date, 0, 7)]);
    }

    public function deleteSpend(Request $req, string $id): never
    {
        $row = DB::one('SELECT * FROM ad_spends WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        if ($row) {
            DB::delete('ad_spends', ['id' => $row['id']]);
            Activity::log('ad_spend.deleted', 'ad_spend', (int) $row['id'], ['amount_bdt' => $row['amount_bdt']]);
            flash('success', 'খরচ মুছে ফেলা হয়েছে');
        }
        redirect('/accounting', ['tab' => 'ads', 'month' => $row ? substr((string) $row['spent_on'], 0, 7) : date('Y-m')]);
    }
}
