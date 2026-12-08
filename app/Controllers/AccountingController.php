<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\AccountingService;
use App\Services\Activity;
use App\Services\Settings;
use App\Services\StoreService;

/** মার্কেটিং ও হিসাব: ডলার রেট, বিজ্ঞাপন খরচ, বিক্রি গণার নিয়ম */
final class AccountingController
{
    public function index(Request $req): string
    {
        $b = bid();
        $tab = in_array($req->str('tab'), ['settings', 'ads'], true) ? $req->str('tab') : 'settings';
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
            'canSettings' => Auth::can('settings.manage'),
        ]);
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
