<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Crypto;
use App\Core\DB;
use App\Core\HttpClient;
use App\Core\Request;
use App\Services\Activity;
use App\Services\Couriers\Couriers;
use App\Services\Couriers\PathaoDriver;
use App\Services\Couriers\SteadfastDriver;
use App\Services\Settings;
use App\Services\SmsService;

final class SettingsController
{
    private const FIELDS = [
        'general' => ['invoice_prefix', 'default_delivery_charge', 'default_courier', 'default_return_charge', 'cod_overdue_days'],
        'steadfast' => ['steadfast_api_key', 'steadfast_secret_key', 'steadfast_webhook_token', 'steadfast_base_url', 'return_charge_steadfast'],
        'pathao' => ['pathao_client_id', 'pathao_client_secret', 'pathao_username', 'pathao_password', 'pathao_store_id', 'pathao_sandbox', 'pathao_webhook_secret', 'return_charge_pathao'],
        'sms' => ['sms_enabled', 'sms_url', 'sms_api_key', 'sms_sender_id', 'sms_on_confirmed', 'sms_on_booked', 'sms_tpl_confirmed', 'sms_tpl_booked'],
        'fraud' => ['fraud_safe_rate', 'fraud_risky_rate'],
    ];

    private const CHECKBOXES = ['pathao_sandbox', 'sms_enabled', 'sms_on_confirmed', 'sms_on_booked'];

    public function index(Request $req): string
    {
        $b = bid();
        $values = [];
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $f) {
                $values[$f] = in_array($f, Settings::SECRET_KEYS, true) ? Settings::masked($b, $f) : (string) Settings::get($b, $f, '');
            }
        }
        $values['sms_tpl_confirmed'] = $values['sms_tpl_confirmed'] ?: SmsService::DEFAULT_TEMPLATES['confirmed'];
        $values['sms_tpl_booked'] = $values['sms_tpl_booked'] ?: SmsService::DEFAULT_TEMPLATES['booked'];
        $biz = business();
        return view('settings/index', [
            'title' => 'সেটিংস',
            'tab' => $req->str('tab', 'general'),
            'v' => $values,
            'business' => $biz,
            'integrations' => DB::all('SELECT * FROM integrations WHERE business_id = ? ORDER BY id', [$b]),
            'webhooks' => [
                'steadfast' => url('webhook/steadfast/' . $biz['webhook_token']),
                'pathao' => url('webhook/pathao/' . $biz['webhook_token']),
            ],
            'configured' => array_keys(Couriers::configured($b)),
            'pathaoStores' => (is_array($ps = $_SESSION['_pathao_stores'][$b] ?? null) && array_is_list($ps)) ? $ps : null, // দোকান-ভিত্তিক
            // Steadfast-এ বসানোর জন্য পুরো টোকেন দেখাতে হয় (সেটিংস পেজ শুধু settings.manage অনুমতিওয়ালারা দেখেন)
            'steadfastToken' => (string) Settings::get($b, 'steadfast_webhook_token', ''),
        ]);
    }

    public function save(Request $req, string $section): never
    {
        $b = bid();
        if ($section === 'business') {
            $name = $req->str('name');
            if ($name === '') {
                throw new \InvalidArgumentException('ব্যবসার নাম দিন');
            }
            DB::update('businesses', ['name' => mb_substr($name, 0, 150), 'phone' => $req->str('phone') ?: null, 'address' => $req->str('address') ?: null, 'updated_at' => now()], ['id' => $b]);
            flash('success', 'ব্যবসার তথ্য সেভ হয়েছে');
            redirect('/settings', ['tab' => 'general']);
        }
        if ($section === 'steadfast-token') {
            // Steadfast-এর অনুমোদিত অক্ষর: অক্ষর, সংখ্যা, - _ (base64url তা-ই দেয়)
            Settings::set($b, 'steadfast_webhook_token', random_token(32));
            Activity::log('settings.saved', 'settings', null, ['section' => 'steadfast-token']);
            flash('success', 'নতুন webhook টোকেন তৈরি হয়েছে — কপি করে Steadfast-এর Auth token ঘরে বসান');
            redirect('/settings', ['tab' => 'couriers']);
        }
        if ($section === 'rotate-webhook') {
            DB::update('businesses', ['webhook_token' => random_token(24)], ['id' => $b]);
            flash('success', 'নতুন webhook URL তৈরি হয়েছে — কুরিয়ারের প্যানেলে আপডেট করুন');
            redirect('/settings', ['tab' => 'webhooks']);
        }
        if (!isset(self::FIELDS[$section])) {
            throw new \InvalidArgumentException('অজানা সেটিংস');
        }
        foreach (self::FIELDS[$section] as $f) {
            if (in_array($f, self::CHECKBOXES, true)) {
                Settings::set($b, $f, $req->str($f) === '1' ? '1' : '0');
                continue;
            }
            if (!array_key_exists($f, $req->post)) {
                continue;
            }
            $val = $req->str($f);
            // গোপন ঘরে মাস্ক করা মান (••••) থাকলে বদলাইনি ধরে নিই
            // গোপন ঘর ফাঁকা পাঠালেও আগের মান থাকে — নইলে পুরোনো/আরেক ট্যাবের ফর্ম সেভ করলে কী মুছে যায়
            if (in_array($f, Settings::SECRET_KEYS, true) && ($val === '' || str_contains($val, '•'))) {
                continue;
            }
            Settings::set($b, $f, $val);
        }
        if ($section === 'pathao') {
            // ক্রেডেনশিয়াল বদলালে পুরোনো টোকেন বাতিল
            Settings::set($b, 'pathao_access_token', null);
            Settings::set($b, 'pathao_token_expires_at', '0');
        }
        Activity::log('settings.saved', 'settings', null, ['section' => $section]);
        flash('success', 'সেটিংস সেভ হয়েছে');
        redirect('/settings', ['tab' => in_array($section, ['steadfast', 'pathao'], true) ? 'couriers' : $section]);
    }

    /** কুরিয়ার API ঠিকমতো কাজ করছে কি না পরীক্ষা */
    public function test(Request $req, string $courier): never
    {
        $b = bid();
        if ($courier === 'steadfast') {
            $d = new SteadfastDriver($b);
            if (!$d->isConfigured()) {
                throw new \InvalidArgumentException('আগে Steadfast API key ও secret key সেভ করুন');
            }
            $base = rtrim((string) Settings::get($b, 'steadfast_base_url', SteadfastDriver::DEFAULT_BASE), '/');
            $r = HttpClient::request('GET', $base . '/get_balance', ['Api-Key' => (string) Settings::get($b, 'steadfast_api_key'), 'Secret-Key' => (string) Settings::get($b, 'steadfast_secret_key')]);
            if ($r['status'] === 200 && isset($r['json']['current_balance'])) {
                flash('success', 'Steadfast সংযোগ ঠিক আছে। বর্তমান ব্যালেন্স: ' . money($r['json']['current_balance']));
            } else {
                flash('error', SteadfastDriver::error($r));
            }
        } elseif ($courier === 'pathao') {
            $d = new PathaoDriver($b);
            $token = $d->token(true);
            if (!$token) {
                flash('error', 'Pathao টোকেন পাওয়া যায়নি — client ID/secret, মার্চেন্ট ইমেইল ও পাসওয়ার্ড দেখুন');
            } else {
                $stores = $d->stores();
                $_SESSION['_pathao_stores'][$b] = array_map(fn($s) => ['id' => $s['store_id'] ?? null, 'name' => $s['store_name'] ?? ''], $stores);
                flash('success', 'Pathao সংযোগ ঠিক আছে। ' . bn(count($stores)) . 'টা স্টোর পাওয়া গেছে — নিচে থেকে Store ID বাছাই করুন।');
            }
        }
        redirect('/settings', ['tab' => 'couriers']);
    }

    public function addIntegration(Request $req): never
    {
        $name = $req->str('name');
        $url = $req->str('url');
        if ($name === '') {
            throw new \InvalidArgumentException('স্টোরের নাম দিন');
        }
        $secret = random_token(24);
        DB::insert('integrations', [
            'business_id' => bid(), 'type' => 'woocommerce', 'name' => mb_substr($name, 0, 120),
            'url' => $url ?: null, 'token' => random_token(18), 'secret' => Crypto::encrypt($secret),
            'is_active' => 1, 'created_at' => now(),
        ]);
        $_SESSION['_new_secret'] = $secret;
        flash('success', 'WooCommerce স্টোর যোগ হয়েছে। নিচের URL ও Secret WooCommerce-এ বসান — Secret একবারই দেখানো হবে।');
        redirect('/settings', ['tab' => 'integrations']);
    }

    public function deleteIntegration(Request $req, string $id): never
    {
        DB::run('DELETE FROM integrations WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        flash('success', 'সংযোগ মুছে ফেলা হয়েছে');
        redirect('/settings', ['tab' => 'integrations']);
    }
}
