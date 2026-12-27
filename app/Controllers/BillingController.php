<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\Activity;
use App\Services\Plans;
use App\Services\Telegram;

/** সেলারের "প্ল্যান ও বিল" পাতা */
final class BillingController
{
    public function index(Request $req): string
    {
        $b = Auth::business();
        return view('billing/index', [
            'title' => 'প্ল্যান ও বিল', 'st' => Plans::state($b), 'usage' => Plans::usage(bid()), 'plans' => Plans::onSale(), 'payTo' => Plans::payTo(),
            'on' => Plans::billingOn(), 'current' => (string) $b['plan'], 'payNote' => Plans::setting('pay_note'),
            'payments' => DB::all('SELECT * FROM plan_payments WHERE business_id = ? ORDER BY id DESC LIMIT 20', [bid()]),
        ]);
    }

    public function pay(Request $req): never
    {
        [$plan, $months] = array_pad(explode(':', $req->str('choice'), 2), 2, '1');
        $id = Plans::submit(bid(), (int) Auth::id(), $plan, (int) $months, $req->str('method'), $req->str('sender'), $req->str('trx'));
        Activity::log('billing.submitted', 'plan_payment', $id);
        $p = DB::one('SELECT * FROM plan_payments WHERE id = ?', [$id]);
        Telegram::toPlatform('💳 <b>প্ল্যানের পেমেন্ট</b>', [(string) Auth::business()['name'], Plans::all()[$plan]['name'] . ' · ৳' . number_format((float) $p['amount']), strtoupper((string) $p['method']) . ' ' . $p['trx'], 'প্যানেলে "দোকান ও বিল" থেকে মিলিয়ে অনুমোদন দিন'], 'planpay:' . $id);
        flash('success', 'পেমেন্টের তথ্য জমা হয়েছে। মিলিয়ে দেখার পর মেয়াদ নিজে থেকে বাড়বে।');
        redirect('/billing');
    }
}
