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
use App\Services\GoogleSheets;
use App\Services\WooSync;
use App\Core\HttpError;
use App\Core\Response;
use App\Services\Settings;
use App\Services\Outbox;
use App\Services\SmsService;
use App\Services\Telegram;
use App\Services\Tracking;

final class SettingsController
{
    private const FIELDS = [
        'general' => ['invoice_prefix', 'default_delivery_charge', 'default_courier', 'default_return_charge', 'cod_overdue_days'],
        'steadfast' => ['steadfast_api_key', 'steadfast_secret_key', 'steadfast_webhook_token', 'steadfast_base_url', 'return_charge_steadfast'],
        'pathao' => ['pathao_client_id', 'pathao_client_secret', 'pathao_username', 'pathao_password', 'pathao_store_id', 'pathao_sandbox', 'pathao_webhook_secret', 'return_charge_pathao'],
        'sms' => ['sms_enabled', 'sms_url', 'sms_api_key', 'sms_sender_id', 'sms_on_confirmed', 'sms_on_booked', 'sms_tpl_confirmed', 'sms_tpl_booked'],
        'messages' => ['msg_tpl_confirm', 'msg_tpl_nocall', 'msg_tpl_confirmed', 'msg_tpl_booked', 'msg_tpl_delivered', 'msg_tpl_blank'],
        'fraud' => ['fraud_safe_rate', 'fraud_risky_rate'],
        'tracking' => [
            'meta_pixel_id', 'meta_capi_token', 'meta_test_code', 'meta_event_confirmed', 'meta_event_delivered',
            'tiktok_pixel_code', 'tiktok_access_token', 'tiktok_test_code', 'tiktok_event_confirmed', 'tiktok_event_delivered',
            'ga4_measurement_id', 'ga4_api_secret', 'ga4_event_confirmed', 'ga4_event_delivered', 'gtm_container_id',
        ],
        // সহজ কার্ড দুটো আলাদা সেকশন, যাতে একটা সেভ করলে অন্যটার সুইচ না বদলায়
        'ga4-web' => ['ga4_measurement_id', 'ga4_on'],
        'clarity' => ['clarity_project_id', 'clarity_on'],
        'telegram' => ['telegram_bot_token', 'telegram_chat_id', 'telegram_on_new', 'telegram_on_cancelled', 'telegram_on_delivered', 'telegram_on_returned'],
        'gsheet' => ['gsheet_url', 'gsheet_on'],
        'messenger' => ['messenger_page_id', 'messenger_page_token', 'messenger_app_secret', 'messenger_on'],
    ];

    private const CHECKBOXES = ['pathao_sandbox', 'sms_enabled', 'sms_on_confirmed', 'sms_on_booked', 'telegram_on_new', 'telegram_on_cancelled', 'telegram_on_delivered', 'telegram_on_returned', 'gsheet_on', 'messenger_on', 'ga4_on', 'clarity_on'];

    public function index(Request $req): string
    {
        $b = bid();
        $values = [];
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $f) {
                $values[$f] = in_array($f, Settings::SECRET_KEYS, true) ? Settings::masked($b, $f) : (string) Settings::get($b, $f, '');
            }
        }
        // কখনো সেভ না হওয়া ঘরে ডিফল্ট দেখাই (ফাঁকা সেভ করা মানে বন্ধ — সেটা ফাঁকাই থাকবে)
        foreach (Tracking::DEFAULT_EVENTS as $platform => $events) {
            foreach ($events as $trigger => $default) {
                $values["{$platform}_event_{$trigger}"] = Tracking::eventName($b, $platform, $trigger);
            }
        }
        foreach (\App\Services\OrderMessage::TEMPLATES as $k => [, $text]) {
            $values['msg_tpl_' . $k] = $values['msg_tpl_' . $k] ?: $text;
        }
        $values['ga4_on'] = (string) Settings::get($b, 'ga4_on', '1');
        $values['clarity_on'] = (string) Settings::get($b, 'clarity_on', '1');
        $values['telegram_on_new'] = (string) Settings::get($b, 'telegram_on_new', '1');
        $values['sms_tpl_confirmed'] = $values['sms_tpl_confirmed'] ?: SmsService::DEFAULT_TEMPLATES['confirmed'];
        $values['sms_tpl_booked'] = $values['sms_tpl_booked'] ?: SmsService::DEFAULT_TEMPLATES['booked'];
        $biz = business();
        // পুরোনো স্টোরের (এই ফিচারের আগে যোগ করা) প্রকাশ্য কী তৈরি
        foreach (DB::all("SELECT id FROM integrations WHERE business_id = ? AND type = 'woocommerce' AND public_key IS NULL", [$b]) as $i) {
            DB::update('integrations', ['public_key' => random_token(15)], ['id' => $i['id']]);
        }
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
            'trackingReady' => array_map(fn($p) => Tracking::configured($b, $p), array_combine(array_keys(Tracking::PLATFORMS), array_keys(Tracking::PLATFORMS))),
            'outbox' => in_array($req->str('tab'), ['tracking', 'telegram', 'gsheet'], true) ? Outbox::recent($b, 25) : [],
            'gsheetScript' => $req->str('tab') === 'gsheet' ? GoogleSheets::script($b) : '',
            'messengerVerify' => $req->str('tab') === 'messenger' ? \App\Services\Messenger::verifyToken($b) : '',
        ]);
    }

    /** কিছু ঘরের ফরম্যাট যাচাই — ভুল থাকলে সেভের আগেই জানানো ভালো, পরে ইভেন্ট চুপচাপ ব্যর্থ হওয়ার চেয়ে */
    private static function validate(string $field, string $val): string
    {
        if ($val === '' || str_contains($val, '•')) {
            return $val;
        }
        if ($field === 'meta_pixel_id') {
            $val = preg_replace('/\D+/', '', $val) ?? '';
            if (strlen($val) < 10) {
                throw new \InvalidArgumentException('Meta Pixel ID শুধু সংখ্যা (সাধারণত ১৫-১৬ অঙ্ক)');
            }
        }
        if ($field === 'ga4_measurement_id' && !preg_match('/^G-[A-Z0-9]{4,}$/i', $val)) {
            throw new \InvalidArgumentException('GA4 Measurement ID দেখতে এমন: G-XXXXXXXXXX');
        }
        if (str_starts_with($field, 'msg_tpl_')) {
            $val = mb_substr(trim(str_replace("\r", '', $val)), 0, 1000);
            return $val === trim(\App\Services\OrderMessage::TEMPLATES[substr($field, 8)][1]) ? '' : $val; // না বদলালে জমা রাখি না
        }
        if ($field === 'clarity_project_id') {
            // অনেকে পুরো কোড বা লিংক পেস্ট করেন, সেখান থেকে ID বের করি
            if (preg_match('#clarity\.ms/tag/([a-z0-9]{6,20})\b#i', $val, $m) || preg_match('#clarity\.microsoft\.com/projects/view/([a-z0-9]{6,20})\b#i', $val, $m) || preg_match('#["\']script["\']\s*,\s*["\']([a-z0-9]{6,20})["\']#i', $val, $m)) {
                $val = $m[1];
            }
            $val = strtolower($val);
            if (!preg_match('/^[a-z0-9]{6,20}$/', $val)) {
                throw new \InvalidArgumentException('Clarity Project ID ছোট হাতের অক্ষর আর সংখ্যা, দেখতে এমন: abc123xyz9');
            }
        }
        if ($field === 'gtm_container_id') {
            $val = strtoupper($val);
            if (!preg_match('/^GTM-[A-Z0-9]{4,12}$/', $val)) {
                throw new \InvalidArgumentException('Google Tag Manager-এর Container ID দেখতে এমন: GTM-XXXXXXX');
            }
        }
        if (str_contains($field, '_event_') && !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,39}$/', $val)) {
            throw new \InvalidArgumentException('ইভেন্টের নামে শুধু ইংরেজি অক্ষর, সংখ্যা আর _ (যেমন Purchase বা DeliveredOrder)');
        }
        if ($field === 'telegram_chat_id' && !preg_match('/^(-?\d{5,20}|@[A-Za-z0-9_]{5,32})$/', $val)) {
            throw new \InvalidArgumentException('Telegram chat id সংখ্যা (যেমন -1001234567890) অথবা @channelname');
        }
        if ($field === 'messenger_page_id' && !preg_match('/^\d{5,25}$/', $val)) {
            throw new \InvalidArgumentException('Page ID শুধু সংখ্যা (পেজের About → Page transparency-তে থাকে)');
        }
        if ($field === 'messenger_app_secret' && !preg_match('/^[a-f0-9]{32}$/', $val)) {
            throw new \InvalidArgumentException('App Secret ৩২ অক্ষরের (Meta অ্যাপ → App settings → Basic থেকে কপি করুন)');
        }
        if ($field === 'messenger_page_token' && !preg_match('/^EA[A-Za-z0-9]{40,}$/', $val)) {
            throw new \InvalidArgumentException('Page Access Token EA দিয়ে শুরু হয় — আবার কপি করুন');
        }
        if ($field === 'gsheet_url' && !GoogleSheets::validUrl($val)) {
            throw new \InvalidArgumentException('Web App URL দেখতে এমন: https://script.google.com/macros/s/…/exec (Deploy → New deployment থেকে)');
        }
        if ($field === 'telegram_bot_token' && !preg_match('/^\d{5,15}:[A-Za-z0-9_-]{30,}$/', $val)) {
            throw new \InvalidArgumentException('Telegram bot token দেখতে এমন: 123456789:AA…  (@BotFather থেকে)');
        }
        return $val;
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
        if (str_starts_with($section, 'test-')) {
            // পরীক্ষা: test-meta / test-tiktok / test-ga4 / test-telegram
            $what = substr($section, 5);
            if ($what === 'messenger') {
                $r = \App\Services\Messenger::test($b);
                flash($r['ok'] ? 'success' : 'error', $r['message']);
                redirect('/settings', ['tab' => 'messenger']);
            }
            if ($what === 'gsheet') {
                $o = DB::one('SELECT * FROM orders WHERE business_id = ? ORDER BY id DESC LIMIT 1', [$b]);
                $row = $o ? GoogleSheets::row($o) : ['TEST', date('Y-m-d H:i'), 'পরীক্ষা', 'DNJ IT eCom', "'01700000000", '—', 'পরীক্ষামূলক সারি', 1, 0, 0, 0, 0, 0, 0, '', '', '', '', date('Y-m-d H:i')];
                $r = GoogleSheets::send($b, [$row]);
                flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'শিটে একটা সারি গেছে — Google Sheet খুলে "Orders" ট্যাব দেখুন' : (string) $r['error']);
                redirect('/settings', ['tab' => 'gsheet']);
            }
            if ($what === 'telegram') {
                $r = Telegram::send($b, '✅ DNJ IT eCom থেকে পরীক্ষামূলক বার্তা — ' . e(business()['name']) . "\nTelegram সংযোগ কাজ করছে।");
                $tab = 'telegram';
            } elseif (isset(Tracking::PLATFORMS[$what])) {
                $r = Tracking::test($b, $what);
                $tab = 'tracking';
            } else {
                throw new \InvalidArgumentException('অজানা পরীক্ষা');
            }
            flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'পরীক্ষা সফল — ' . ($what === 'telegram' ? 'Telegram-এ বার্তা দেখুন' : 'প্ল্যাটফর্মের Test events পেজে ইভেন্ট দেখুন') : (string) $r['error']);
            redirect('/settings', ['tab' => $tab]);
        }
        if ($section === 'outbox-retry') {
            Outbox::retry($b, $req->int('id'));
            flash('success', 'আবার পাঠানোর সারিতে রাখা হয়েছে');
            redirect('/settings', ['tab' => in_array($req->str('tab'), ['telegram', 'gsheet'], true) ? $req->str('tab') : 'tracking']);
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
            if (in_array($f, Settings::SECRET_KEYS, true) && $req->str($f . '__clear') === '1') {
                Settings::set($b, $f, null); // "মুছে ফেলুন" টিক দিলে গোপন মান সরানো
                continue;
            }
            if (!array_key_exists($f, $req->post)) {
                continue;
            }
            $val = self::validate($f, $req->str($f));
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
        redirect('/settings', ['tab' => in_array($section, ['steadfast', 'pathao'], true) ? 'couriers' : (in_array($section, ['ga4-web', 'clarity'], true) ? 'tracking' : $section)]);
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
            'url' => $url ?: null, 'token' => random_token(18), 'public_key' => random_token(15), 'secret' => Crypto::encrypt($secret),
            'is_active' => 1, 'created_at' => now(),
        ]);
        $_SESSION['_new_secret'] = $secret;
        flash('success', 'WooCommerce স্টোর যোগ হয়েছে। নিচের URL ও Secret WooCommerce-এ বসান — Secret একবারই দেখানো হবে।');
        redirect('/settings', ['tab' => 'integrations']);
    }

    private function integration(string $id): array
    {
        return DB::one("SELECT * FROM integrations WHERE id = ? AND business_id = ? AND type = 'woocommerce'", [(int) $id, bid()]) ?? throw new HttpError(404);
    }

    /** পুরোনো পণ্য/অর্ডার আনার জন্য WooCommerce REST API কী (মালিক নিজে বসান) */
    public function wooKeys(Request $req, string $id): never
    {
        $i = $this->integration($id);
        WooSync::saveKeys($i, $req->str('url'), trim($req->str('api_key')), trim($req->str('api_secret')));
        $r = WooSync::test($this->integration($id));
        Activity::log('integration.api_keys', 'integration', (int) $i['id']);
        flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'সেভ হয়েছে — ' . $r['message'] . ' এখন ইমপোর্ট চালাতে পারেন।' : 'সেভ হয়েছে, কিন্তু: ' . $r['message']);
        redirect('/settings', ['tab' => 'integrations']);
    }

    /** ব্রাউজার পেজে পেজে ডাকে: what=products|orders, page=n, since=দিন */
    public function wooImport(Request $req, string $id): Response
    {
        $i = $this->integration($id);
        if (!WooSync::hasKeys($i)) {
            return Response::json(['ok' => false, 'message' => 'আগে REST API কী সেভ করুন'], 422);
        }
        @set_time_limit(55);
        $page = max(1, $req->int('page', 1));
        if ($req->str('what') === 'products') {
            $r = WooSync::importProducts($i, $page);
        } else {
            $days = $req->int('since');
            $r = WooSync::importOrders($i, $page, $days > 0 ? gmdate('Y-m-d\TH:i:s', time() - $days * 86400) : null);
        }
        if ($page === 1) {
            Activity::log('integration.import', 'integration', (int) $i['id'], ['what' => $req->str('what')]);
        }
        return Response::json($r, $r['ok'] ? 200 : 422);
    }

    /** আগের অর্ডারগুলো শিটে (পুরোনো থেকে নতুন, প্রতি ডাকে ৫০টা) */
    public function gsheetBackfill(Request $req): Response
    {
        $b = bid();
        if (GoogleSheets::url($b) === '') {
            return Response::json(['ok' => false, 'message' => 'আগে Web App URL সেভ করুন'], 422);
        }
        $after = $req->int('after');
        $orders = DB::all('SELECT * FROM orders WHERE business_id = ? AND id > ? ORDER BY id LIMIT 50', [$b, $after]);
        if (!$orders) {
            return Response::json(['ok' => true, 'sent' => 0, 'next' => null]);
        }
        $r = GoogleSheets::send($b, array_map([GoogleSheets::class, 'row'], $orders));
        if (!$r['ok']) {
            return Response::json(['ok' => false, 'message' => $r['error']], 422);
        }
        $last = (int) end($orders)['id'];
        return Response::json(['ok' => true, 'sent' => count($orders), 'next' => count($orders) === 50 ? $last : null]);
    }

    public function deleteIntegration(Request $req, string $id): never
    {
        DB::run('DELETE FROM integrations WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        flash('success', 'সংযোগ মুছে ফেলা হয়েছে');
        redirect('/settings', ['tab' => 'integrations']);
    }
}
