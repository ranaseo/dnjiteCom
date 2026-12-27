<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Services\Activity;
use App\Services\CheckoutRules;
use App\Services\Phone;
use App\Services\DomainService;
use App\Services\Settings;
use App\Services\Storage;
use App\Services\StoreService;

/** প্যানেলের "অনলাইন স্টোর" অংশ: সেটিংস, থিম, ক্যাটাগরি, পেজ, ডোমেইন */
final class StoreAdminController
{
    /** সেকশন => সেভ হওয়া কী */
    private const SECTIONS = [
        'look' => ['store_tagline', 'store_logo', 'store_favicon', 'store_theme', 'store_color', 'store_announcement', 'store_home_title', 'store_footer_text'],
        'delivery' => ['store_delivery_mode', 'store_delivery_flat', 'store_ask_district', 'store_inside_district', 'store_inside_thanas', 'store_delivery_inside', 'store_delivery_outside', 'store_delivery_inside_label', 'store_delivery_outside_label', 'store_free_delivery_over', 'store_block_out_of_stock', 'store_checkout_note', 'store_delivery_notice', 'store_return_policy'],
        'protect' => ['store_dup_block', 'store_dup_hours', 'store_dup_ip', 'store_ip_hourly', 'store_min_fill'],
        'fields' => ['store_note_mode', 'store_note_label'],
        'thanks' => ['store_thanks_title', 'store_thanks_text', 'store_thanks_special', 'store_again_on', 'store_again_title', 'store_again_text', 'store_again_button', 'store_again_url'],
        'advance' => ['store_adv_mode', 'store_adv_fixed', 'store_adv_scope', 'store_bkash', 'store_nagad', 'store_adv_note'],
        'chat' => ['store_chat_on', 'store_chat_title', 'store_chat_messenger', 'store_chat_call', 'store_chat_message'],
        'contact' => ['store_phone', 'store_whatsapp', 'store_email', 'store_address', 'store_facebook', 'store_instagram', 'store_youtube', 'store_tiktok'],
        'seo' => ['store_seo_title', 'store_seo_description'],
    ];

    private const CHECKBOXES = ['store_block_out_of_stock', 'store_ask_district', 'store_dup_block', 'store_dup_ip', 'store_again_on', 'store_chat_on', 'store_chat_call'];
    private const LONG = ['store_footer_text', 'store_seo_description', 'store_inside_thanas', 'store_return_policy', 'store_thanks_special', 'store_adv_note'];

    private function business(): array
    {
        return DB::one('SELECT * FROM businesses WHERE id = ?', [bid()]) ?? throw new HttpError(404);
    }

    public function index(Request $req): string
    {
        $b = $this->business();
        $tab = $req->str('tab', 'general');
        $stats = [
            'products' => (int) DB::value('SELECT COUNT(*) FROM products WHERE business_id = ? AND is_active = 1 AND is_published = 1', [bid()]),
            'orders' => (int) DB::value("SELECT COUNT(*) FROM orders WHERE business_id = ? AND source = 'website' AND public_token IS NOT NULL", [bid()]),
            'categories' => (int) DB::value('SELECT COUNT(*) FROM categories WHERE business_id = ?', [bid()]),
        ];
        return view('store/admin/index', [
            'title' => 'অনলাইন স্টোর', 'tab' => $tab, 'b' => $b, 's' => StoreService::settings(bid()),
            'banners' => StoreService::banners(bid()), 'stats' => $stats,
            'storeUrl' => $b['store_slug'] ? StoreService::baseUrl($b) : null,
            'previewUrl' => $b['store_slug'] ? url('s/' . $b['store_slug']) : null,
            'suggest' => $b['store_slug'] ?: StoreService::uniqueSlugForBusiness((string) $b['name'], bid()),
        ]);
    }

    public function save(Request $req, string $section): never
    {
        if ($section === 'general') {
            $slug = strtolower(trim($req->str('store_slug')));
            if (!StoreService::validSlug($slug)) {
                throw new \InvalidArgumentException('স্টোরের নাম (লিংক) ইংরেজি ছোট হাতের অক্ষর, সংখ্যা আর হাইফেনে ৩–৪১ অক্ষর দিন, যেমন dnj-shop');
            }
            if (DB::value('SELECT id FROM businesses WHERE store_slug = ? AND id <> ?', [$slug, bid()])) {
                throw new \InvalidArgumentException('এই লিংকটা আরেকটা স্টোর নিয়ে নিয়েছে — অন্য নাম দিন');
            }
            DB::update('businesses', ['store_slug' => $slug, 'store_enabled' => $req->str('store_enabled') === '1' ? 1 : 0], ['id' => bid()]);
            StoreService::publicKey(bid());
            Activity::log('store.updated', 'business', bid());
            flash('success', 'স্টোর সেভ হয়েছে');
            redirect('/store');
        }
        if ($section === 'banners') {
            $out = [];
            $images = (array) ($req->post['banner_image'] ?? []);
            foreach ($images as $i => $img) {
                $img = trim((string) $img);
                if ($img === '' || !preg_match('#^(https?://|/)#', $img)) {
                    continue;
                }
                $link = trim((string) ($req->post['banner_link'][$i] ?? ''));
                $out[] = ['image' => mb_substr($img, 0, 500), 'link' => preg_match('#^(https?://|/)#', $link) ? mb_substr($link, 0, 500) : '', 'title' => mb_substr(trim((string) ($req->post['banner_title'][$i] ?? '')), 0, 120)];
            }
            Settings::set(bid(), 'store_banners', json_encode(array_slice($out, 0, 8), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            flash('success', 'ব্যানার সেভ হয়েছে');
            redirect('/store', ['tab' => 'look']);
        }
        $keys = self::SECTIONS[$section] ?? throw new HttpError(404);
        $vals = [];
        foreach ($keys as $k) {
            $raw = in_array($k, self::LONG, true) ? (string) ($req->post[$k] ?? '') : $req->str($k);
            $v = in_array($k, self::CHECKBOXES, true) ? ($req->str($k) === '1' ? '1' : '0') : mb_substr(trim($raw), 0, in_array($k, self::LONG, true) ? 4000 : 250);
            $vals[$k] = $this->clean($k, $v);
        }
        if ($section === 'fields') {
            $vals['store_custom_fields'] = json_encode($this->customFieldsInput($req), JSON_UNESCAPED_UNICODE);
        }
        if ($section === 'chat') {
            $faq = [];
            foreach ((array) ($req->post['faq_q'] ?? []) as $i => $q) {
                $q = trim((string) $q);
                $a = trim((string) ($req->post['faq_a'][$i] ?? ''));
                if ($q !== '' && $a !== '' && count($faq) < 15) {
                    $faq[] = ['q' => mb_substr($q, 0, 80), 'a' => mb_substr($a, 0, 600)];
                }
            }
            $vals['store_chat_faq'] = json_encode($faq, JSON_UNESCAPED_UNICODE);
        }
        if ($section === 'advance' && $vals['store_adv_mode'] !== 'off' && $vals['store_bkash'] === '' && $vals['store_nagad'] === '') {
            throw new \InvalidArgumentException('অগ্রিম চালু করতে অন্তত একটা bKash বা Nagad নম্বর দিন');
        }
        foreach ($vals as $k => $v) {
            Settings::set(bid(), $k, $v);
        }
        Activity::log('store.settings', 'business', bid(), ['section' => $section]);
        flash('success', 'সেভ হয়েছে');
        redirect('/store', ['tab' => $section]);
    }

    /** @return array<int,array{label:string,type:string,options:string,required:bool}> */
    private function customFieldsInput(Request $req): array
    {
        $out = [];
        foreach ((array) ($req->post['cf_label'] ?? []) as $i => $label) {
            $label = trim((string) $label);
            if ($label === '' || count($out) >= 8) {
                continue;
            }
            $type = (string) ($req->post['cf_type'][$i] ?? 'text');
            $out[] = [
                'label' => mb_substr($label, 0, 60),
                'type' => in_array($type, ['text', 'number', 'select'], true) ? $type : 'text',
                'options' => mb_substr(trim((string) ($req->post['cf_options'][$i] ?? '')), 0, 500),
                'required' => ($req->post['cf_required'][$i] ?? '') === '1',
            ];
        }
        return $out;
    }

    private function clean(string $k, string $v): string
    {
        $enums = [
            'store_theme' => array_keys(StoreService::THEMES), 'store_delivery_mode' => ['zones', 'flat'], 'store_note_mode' => ['optional', 'required', 'hidden'],
            'store_adv_mode' => array_keys(CheckoutRules::ADV_MODES), 'store_adv_scope' => ['all', 'outside'],
        ];
        if (isset($enums[$k])) {
            return in_array($v, $enums[$k], true) ? $v : $enums[$k][0];
        }
        $ints = ['store_dup_hours' => [0, 720], 'store_ip_hourly' => [0, 1000], 'store_min_fill' => [0, 120]];
        if (isset($ints[$k])) {
            $n = en_digits($v);
            if ($n !== '' && (!ctype_digit($n) || (int) $n < $ints[$k][0] || (int) $n > $ints[$k][1])) {
                throw new \InvalidArgumentException(sprintf('সংখ্যা %d থেকে %d-এর মধ্যে দিন', $ints[$k][0], $ints[$k][1]));
            }
            return (string) (int) $n;
        }
        if ($k === 'store_inside_district' && !isset(StoreService::geo()[$v])) {
            throw new \InvalidArgumentException('জেলা তালিকা থেকে বাছাই করুন');
        }
        if ($k === 'store_inside_thanas') {
            $lines = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $v) ?: []))));
            return implode("\n", array_slice($lines, 0, 200));
        }
        if (in_array($k, ['store_bkash', 'store_nagad'], true) && $v !== '') {
            return Phone::normalize($v) ?? throw new \InvalidArgumentException('bKash/Nagad নম্বর ০১ দিয়ে ১১ অঙ্কে দিন');
        }
        if ($k === 'store_chat_messenger' && $v !== '') {
            // facebook.com/yourpage বা m.me/yourpage বা শুধু yourpage
            $u = preg_replace('#^(https?://)?(www\.|m\.)?(facebook\.com|fb\.com|m\.me)/#i', '', $v) ?? '';
            $u = trim(explode('?', $u)[0], '/');
            if (!preg_match('/^[A-Za-z0-9.\-]{3,80}$/', $u)) {
                throw new \InvalidArgumentException('Facebook পেজের লিংক বা username ঠিক নেই');
            }
            return $u;
        }
        if ($k === 'store_again_url' && $v !== '' && !preg_match('#^https://#', $v)) {
            throw new \InvalidArgumentException('লিংক https:// দিয়ে দিন');
        }
        if ($k === 'store_color') {
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $v)) {
                throw new \InvalidArgumentException('রঙ #047857-এর মতো করে দিন');
            }
            return strtolower($v);
        }
        if (in_array($k, ['store_delivery_inside', 'store_delivery_outside', 'store_free_delivery_over', 'store_delivery_flat', 'store_adv_fixed'], true)) {
            $n = str_replace([',', '৳', ' '], '', en_digits($v));
            if ($n === '') {
                return '0';
            }
            if (!is_numeric($n) || (float) $n < 0 || (float) $n > 100000) {
                throw new \InvalidArgumentException('ডেলিভারি চার্জ সংখ্যায় দিন');
            }
            return (string) (float) $n;
        }
        if (in_array($k, ['store_logo', 'store_favicon', 'store_facebook', 'store_instagram', 'store_youtube', 'store_tiktok'], true) && $v !== '' && !preg_match('#^https?://#', $v)) {
            throw new \InvalidArgumentException('লিংক https:// দিয়ে শুরু করুন');
        }
        if ($k === 'store_email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('ইমেইল ঠিক নেই');
        }
        return $v;
    }

    /** ছবি আপলোড (JSON) — লোগো, ব্যানার, পণ্যের ছবি */
    public function upload(Request $req): Response
    {
        $file = $req->files['file'] ?? null;
        if (!is_array($file)) {
            return Response::json(['ok' => false, 'error' => 'ছবি বাছাই করুন'], 422);
        }
        $folder = in_array($req->str('folder'), ['logo', 'banners', 'products', 'categories'], true) ? $req->str('folder') : 'images';
        try {
            return Response::json(['ok' => true, 'url' => Storage::uploadImage($file, bid(), $folder)]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    // ---------------------------------------------------------------- ক্যাটাগরি

    public function categories(Request $req): string
    {
        $rows = DB::all('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS products FROM categories c WHERE c.business_id = ? ORDER BY c.sort, c.name', [bid()]);
        $edit = $req->int('edit') ? DB::one('SELECT * FROM categories WHERE id = ? AND business_id = ?', [$req->int('edit'), bid()]) : null;
        return view('store/admin/categories', ['title' => 'ক্যাটাগরি', 'rows' => $rows, 'edit' => $edit]);
    }

    public function saveCategory(Request $req, ?string $id = null): never
    {
        $name = mb_substr($req->str('name'), 0, 120);
        if ($name === '') {
            throw new \InvalidArgumentException('ক্যাটাগরির নাম দিন');
        }
        $existing = $id ? (DB::one('SELECT * FROM categories WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404)) : null;
        $slug = StoreService::uniqueSlug('categories', bid(), StoreService::slugify($req->str('slug') ?: $name, 'category'), $existing ? (int) $existing['id'] : null);
        $data = ['name' => $name, 'slug' => $slug, 'image' => preg_match('#^https?://#', $req->str('image')) ? mb_substr($req->str('image'), 0, 255) : null, 'sort' => $req->int('sort')];
        if ($existing) {
            DB::update('categories', $data, ['id' => $existing['id']]);
        } else {
            DB::insert('categories', $data + ['business_id' => bid(), 'created_at' => now()]);
        }
        flash('success', 'ক্যাটাগরি সেভ হয়েছে');
        redirect('/store/categories');
    }

    public function deleteCategory(Request $req, string $id): never
    {
        $c = DB::one('SELECT * FROM categories WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404);
        DB::transaction(function () use ($c) {
            DB::run('UPDATE products SET category_id = NULL WHERE category_id = ? AND business_id = ?', [$c['id'], bid()]);
            DB::run('DELETE FROM categories WHERE id = ?', [$c['id']]);
        });
        flash('success', 'ক্যাটাগরি মুছে ফেলা হয়েছে (পণ্যগুলো রয়ে গেছে)');
        redirect('/store/categories');
    }

    // ---------------------------------------------------------------- পেজ

    public function pages(Request $req): string
    {
        $rows = DB::all('SELECT id, title, slug, is_published, sort FROM store_pages WHERE business_id = ? ORDER BY sort, id', [bid()]);
        $edit = $req->int('edit') ? DB::one('SELECT * FROM store_pages WHERE id = ? AND business_id = ?', [$req->int('edit'), bid()]) : null;
        return view('store/admin/pages', ['title' => 'স্টোরের পেজ', 'rows' => $rows, 'edit' => $edit, 'new' => $req->str('new') === '1', 'b' => $this->business()]);
    }

    public function savePage(Request $req, ?string $id = null): never
    {
        $title = mb_substr($req->str('title'), 0, 150);
        if ($title === '') {
            throw new \InvalidArgumentException('পেজের শিরোনাম দিন');
        }
        $existing = $id ? (DB::one('SELECT * FROM store_pages WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404)) : null;
        $slug = StoreService::uniqueSlug('store_pages', bid(), StoreService::slugify($req->str('slug') ?: $title, 'page'), $existing ? (int) $existing['id'] : null);
        $data = ['title' => $title, 'slug' => $slug, 'body' => mb_substr((string) ($req->post['body'] ?? ''), 0, 50000), 'is_published' => $req->str('is_published') === '1' ? 1 : 0, 'sort' => $req->int('sort')];
        if ($existing) {
            DB::update('store_pages', $data + ['updated_at' => now()], ['id' => $existing['id']]);
        } else {
            DB::insert('store_pages', $data + ['business_id' => bid(), 'created_at' => now(), 'updated_at' => now()]);
        }
        flash('success', 'পেজ সেভ হয়েছে');
        redirect('/store/pages');
    }

    public function deletePage(Request $req, string $id): never
    {
        DB::run('DELETE FROM store_pages WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        flash('success', 'পেজ মুছে ফেলা হয়েছে');
        redirect('/store/pages');
    }

    /** শুরুর জন্য সাধারণ পেজগুলো একবারে */
    public function starterPages(Request $req): never
    {
        $b = $this->business();
        $pages = [
            ['আমাদের সম্পর্কে', 'about', "{$b['name']} — বিশ্বস্ত অনলাইন শপ। আমরা মানসম্মত পণ্য সারা বাংলাদেশে ক্যাশ অন ডেলিভারিতে পৌঁছে দিই।"],
            ['রিটার্ন ও রিফান্ড নীতি', 'return-policy', "পণ্য হাতে পেয়ে দেখে নিন। ভুল বা ত্রুটিপূর্ণ পণ্য পেলে ডেলিভারিম্যান থাকা অবস্থায় জানান অথবা ৩ দিনের মধ্যে আমাদের ফোন করুন — আমরা বদলে দেব।\n\nব্যবহৃত বা নষ্ট করা পণ্য ফেরত নেওয়া হয় না।"],
            ['ডেলিভারি তথ্য', 'delivery', "ঢাকা সিটির ভেতরে সাধারণত ১–২ দিন, বাইরে ২–৪ দিনে ডেলিভারি হয়। পণ্য হাতে পেয়ে টাকা পরিশোধ করুন।"],
            ['প্রাইভেসি পলিসি', 'privacy', "অর্ডার ডেলিভারির জন্য আমরা আপনার নাম, ফোন আর ঠিকানা নিই। এই তথ্য শুধু অর্ডার পৌঁছানো আর যোগাযোগের কাজে ব্যবহার হয়, কারও কাছে বিক্রি করা হয় না।\n\nচেকআউটে নম্বর লিখে অর্ডার শেষ না করলে সাহায্যের জন্য একবার ফোন বা মেসেজ করতে পারি। না চাইলে আমাদের জানান, নম্বরটা মুছে দেব।\n\nওয়েবসাইট কেমন চলছে বুঝতে আমরা Google Analytics আর Microsoft Clarity-র মতো টুল ব্যবহার করতে পারি। এগুলো কোন পাতা দেখা হলো আর কোথায় ক্লিক হলো, তা কুকি দিয়ে জানায়।"],
        ];
        $added = 0;
        foreach ($pages as $i => [$title, $slug, $body]) {
            if (!DB::value('SELECT id FROM store_pages WHERE business_id = ? AND slug = ?', [bid(), $slug])) {
                DB::insert('store_pages', ['business_id' => bid(), 'title' => $title, 'slug' => $slug, 'body' => $body, 'is_published' => 1, 'sort' => $i, 'created_at' => now(), 'updated_at' => now()]);
                $added++;
            }
        }
        flash('success', $added ? bn($added) . 'টা পেজ যোগ হয়েছে — নিজের মতো করে বদলে নিন' : 'পেজগুলো আগেই আছে');
        redirect('/store/pages');
    }

    // ---------------------------------------------------------------- ডোমেইন

    public function domains(Request $req): string
    {
        $b = $this->business();
        $rows = DB::all('SELECT * FROM domains WHERE business_id = ? ORDER BY id', [bid()]);
        return view('store/admin/domains', ['title' => 'ডোমেইন', 'rows' => $rows, 'b' => $b, 'defaultUrl' => $b['store_slug'] ? 'https://' . StoreService::host() . '/' . $b['store_slug'] : null]);
    }

    public function addDomain(Request $req): never
    {
        if (!DB::value('SELECT store_slug FROM businesses WHERE id = ?', [bid()])) {
            throw new \InvalidArgumentException('আগে স্টোরের লিংক ঠিক করুন (অনলাইন স্টোর → সাধারণ)');
        }
        if ((int) DB::value('SELECT COUNT(*) FROM domains WHERE business_id = ?', [bid()]) >= 3) {
            throw new \InvalidArgumentException('একটা স্টোরে সর্বোচ্চ ৩টা ডোমেইন');
        }
        $d = DomainService::add(bid(), $req->str('host'));
        Activity::log('domain.added', 'domain', (int) $d['id']);
        flash($d['status'] === 'error' ? 'error' : 'success', $d['status'] === 'error' ? 'ডোমেইন যোগ করা যায়নি: ' . $d['last_error'] : 'ডোমেইন যোগ হয়েছে — এখন নিচের DNS রেকর্ড বসান');
        redirect('/store/domains');
    }

    public function checkDomain(Request $req, string $id): never
    {
        $d = DB::one('SELECT * FROM domains WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404);
        $d = DomainService::check((int) $d['id']);
        flash($d['status'] === 'active' ? 'success' : 'error', match ($d['status']) {
            'active' => 'ডোমেইন চালু! 🎉',
            'manual' => 'DNS বসানোর পর আমাদের টিম ডোমেইন চালু করে দেবে',
            default => 'DNS এখনো ঠিক হয়নি — রেকর্ড বসানোর পর কয়েক মিনিট থেকে কয়েক ঘণ্টা লাগতে পারে',
        });
        redirect('/store/domains');
    }

    public function deleteDomain(Request $req, string $id): never
    {
        DomainService::remove(bid(), (int) $id);
        flash('success', 'ডোমেইন সরানো হয়েছে');
        redirect('/store/domains');
    }
}
