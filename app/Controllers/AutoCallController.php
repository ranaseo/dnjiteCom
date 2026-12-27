<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Services\Activity;
use App\Services\AutoCall;
use App\Services\Phone;
use App\Services\Settings;

final class AutoCallController
{
    public function index(): string
    {
        $b = bid();
        $acc = AutoCall::account($b);
        // কণ্ঠ অনুমোদনের অপেক্ষায় থাকলে বা তালিকা পুরোনো হলে নিজে থেকে আবার আনি
        $pending = $acc && array_filter($acc['voices'], fn($v) => $v['status'] === 'pending');
        if ($acc && time() - (int) $acc['at'] > ($pending ? 60 : 1800)) {
            AutoCall::refresh($b);
            $acc = AutoCall::account($b);
        }
        $opt = [];
        foreach (array_keys(AutoCall::DEFAULTS) as $k) {
            $opt[$k] = AutoCall::opt($b, $k);
        }
        $voices = [];
        foreach (AutoCall::SLOTS as $s) {
            $voices[$s] = (string) Settings::get($b, 'autocall_voice_' . $s, '');
        }
        $since = date('Y-m-d H:i:s', time() - 30 * 86400);
        return view('autocall/index', [
            'title' => 'অটো কল', 'acc' => $acc, 'opt' => $opt, 'voices' => $voices,
            'on' => Settings::get($b, 'autocall_on', '0') === '1', 'ready' => AutoCall::ready($b),
            'sender' => (string) Settings::get($b, 'autocall_sender', ''),
            'token' => Settings::masked($b, 'awaj_api_token'),
            'myPhone' => Phone::normalize((string) (auth()['phone'] ?? '')) ?? '',
            'calls' => DB::all('SELECT c.*, o.invoice FROM auto_calls c LEFT JOIN orders o ON o.id = c.order_id WHERE c.business_id = ? ORDER BY c.id DESC LIMIT 30', [$b]),
            'sum' => DB::one("SELECT COUNT(*) AS n, SUM(CASE WHEN status = 'answered' THEN 1 ELSE 0 END) AS answered, SUM(CASE WHEN pressed = '1' THEN 1 ELSE 0 END) AS yes, SUM(CASE WHEN pressed = '2' THEN 1 ELSE 0 END) AS no FROM auto_calls WHERE business_id = ? AND kind <> 'test' AND called_at IS NOT NULL AND created_at >= ?", [$b, $since]),
        ]);
    }

    public function connect(Request $req): never
    {
        $b = bid();
        if ($req->str('forget') === '1') {
            Settings::set($b, 'awaj_api_token', null);
            Settings::set($b, 'autocall_account', null);
            Settings::set($b, 'autocall_on', '0');
            flash('success', 'AwajDigital সংযোগ মুছে গেছে, অটো কল বন্ধ');
            redirect('/auto-call');
        }
        $t = trim($req->str('awaj_api_token'));
        $new = $t !== '' && !str_contains($t, '•');
        if ($new && !preg_match('/^[\x21-\x7E]{10,500}$/', $t)) {
            throw new \InvalidArgumentException('API টোকেনটা আবার কপি করুন, মাঝে ফাঁকা জায়গা থাকবে না');
        }
        if (!$new && Settings::get($b, 'awaj_api_token', '') === '') {
            throw new \InvalidArgumentException('API টোকেন দিন');
        }
        $r = AutoCall::refresh($b, $new ? $t : null);
        if (!$r['ok']) {
            throw new \RuntimeException((string) $r['error']);
        }
        if ($new) {
            Settings::set($b, 'awaj_api_token', $t);
            Activity::log('settings.saved', 'settings', null, ['section' => 'autocall']);
        }
        $senders = AutoCall::account($b)['senders'] ?? [];
        if ($senders && !in_array(Settings::get($b, 'autocall_sender', ''), $senders, true)) {
            Settings::set($b, 'autocall_sender', $senders[0]);
        }
        flash('success', $senders ? 'AwajDigital যুক্ত আছে' : 'যুক্ত হয়েছে, তবে কলের কোনো নম্বর নেই। AwajDigital-এ একটা নম্বর নিন');
        redirect('/auto-call');
    }

    public function save(Request $req): never
    {
        $b = bid();
        $num = fn(string $k, int $max): string => (string) max(0, min($max, (int) en_digits($req->str($k))));
        $time = function (string $k) use ($req): string {
            $v = $req->str($k);
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) {
                throw new \InvalidArgumentException('কলের সময় ঠিক করে দিন');
            }
            return $v;
        };
        $from = $time('autocall_from');
        $to = $time('autocall_to');
        if ($from >= $to) {
            throw new \InvalidArgumentException('কল শুরুর সময় শেষের সময়ের আগে হতে হবে');
        }
        $scope = $req->str('autocall_scope');
        $vals = [
            'autocall_scope' => isset(AutoCall::SCOPES[$scope]) ? $scope : 'web',
            'autocall_delay' => $num('autocall_delay', 1440), 'autocall_from' => $from, 'autocall_to' => $to,
            'autocall_retry' => $num('autocall_retry', 3), 'autocall_gap' => (string) max(5, (int) $num('autocall_gap', 1440)),
            'autocall_apply' => $req->str('autocall_apply') === '1' ? '1' : '0',
        ];
        $acc = AutoCall::account($b);
        if ($req->str('autocall_sender') !== '' && in_array($req->str('autocall_sender'), $acc['senders'] ?? [], true)) {
            $vals['autocall_sender'] = $req->str('autocall_sender');
        }
        foreach ($vals as $k => $v) {
            Settings::set($b, $k, $v);
        }
        $on = $req->str('autocall_on') === '1';
        if ($on) {
            $q = (string) Settings::get($b, 'autocall_voice_question', '');
            $okVoice = (bool) array_filter($acc['voices'] ?? [], fn($v) => $v['name'] === $q && $v['status'] === 'approved');
            if (!AutoCall::ready($b) || !$okVoice) {
                Settings::set($b, 'autocall_on', '0');
                throw new \InvalidArgumentException($q !== '' && !$okVoice ? 'নিয়ম সেভ হয়েছে। প্রথম কণ্ঠটা AwajDigital অনুমোদন করলে তারপর চালু করা যাবে' : 'নিয়ম সেভ হয়েছে। চালু করতে আগে ১ আর ২ নম্বর ধাপ শেষ করুন');
            }
        }
        Settings::set($b, 'autocall_on', $on ? '1' : '0');
        Activity::log('settings.saved', 'settings', null, ['section' => 'autocall', 'on' => $on]);
        flash('success', $on ? 'সেভ হয়েছে, অটো কল চালু' : 'সেভ হয়েছে, অটো কল বন্ধ আছে');
        redirect('/auto-call');
    }

    public function voice(Request $req, string $slot): never
    {
        $b = bid();
        if (!in_array($slot, AutoCall::SLOTS, true)) {
            throw new \InvalidArgumentException('অজানা কণ্ঠ');
        }
        $acc = AutoCall::account($b);
        if (!$acc) {
            throw new \InvalidArgumentException('আগে AwajDigital যুক্ত করুন');
        }
        $file = $req->files['audio'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            AutoCall::upload($b, $slot, $file);
            flash('success', 'কণ্ঠ পাঠানো হয়েছে। AwajDigital অনুমোদন করলে ব্যবহার হবে');
            redirect('/auto-call');
        }
        $name = $req->str('name');
        if ($name !== '' && !in_array($name, array_column($acc['voices'], 'name'), true)) {
            throw new \InvalidArgumentException('তালিকা থেকে কণ্ঠ বাছাই করুন');
        }
        if ($name === '' && $slot === 'question' && Settings::get($b, 'autocall_on', '0') === '1') {
            throw new \InvalidArgumentException('প্রথম কণ্ঠটা লাগবেই। সরাতে চাইলে আগে অটো কল বন্ধ করুন');
        }
        Settings::set($b, 'autocall_voice_' . $slot, $name);
        flash('success', 'কণ্ঠ সেভ হয়েছে');
        redirect('/auto-call');
    }

    public function test(Request $req): never
    {
        $phone = Phone::normalize($req->str('phone'));
        if (!$phone) {
            throw new \InvalidArgumentException('সঠিক মোবাইল নম্বর দিন');
        }
        AutoCall::callNow(bid(), $phone);
        flash('success', bn($phone) . ' নম্বরে কল যাচ্ছে। ধরে ১ বা ২ চাপুন, তারপর এই পাতা রিফ্রেশ করুন');
        redirect('/auto-call');
    }

    public function order(Request $req, string $id): never
    {
        $o = DB::one('SELECT * FROM orders WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        if (!$o || !in_array($o['status'], ['new', 'hold'], true)) {
            throw new \InvalidArgumentException('শুধু নতুন বা হোল্ড অর্ডারে কল দেওয়া যায়');
        }
        AutoCall::callNow(bid(), (string) $o['recipient_phone'], $o);
        flash('success', 'গ্রাহকের কাছে কল যাচ্ছে');
        redirect('/orders/' . (int) $id);
    }

    public function webhook(Request $req, string $token): Response
    {
        $b = strlen($token) >= 16 ? DB::one("SELECT id FROM businesses WHERE webhook_token = ? AND status = 'active'", [$token]) : null;
        if (!$b) {
            return Response::json(['ok' => false], 404);
        }
        AutoCall::onWebhook((int) $b['id'], $req->json());
        return Response::json(['ok' => true]);
    }
}
