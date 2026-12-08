<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Services\Activity;
use App\Services\DomainService;
use App\Services\Settings;
use App\Services\Storage;
use App\Services\StoreService;

/** প্যানেলের "অনলাইন স্টোর" অংশ: সেটিংস, থিম, ক্যাটাগরি, পেজ, ডোমেইন */
final class StoreAdminController
{
    /** সেকশন => সেভ হওয়া কী */
    private const SECTIONS = [
        'look' => ['store_tagline', 'store_logo', 'store_favicon', 'store_color', 'store_announcement', 'store_home_title', 'store_footer_text'],
        'delivery' => ['store_delivery_inside', 'store_delivery_outside', 'store_delivery_inside_label', 'store_delivery_outside_label', 'store_free_delivery_over', 'store_block_out_of_stock', 'store_checkout_note'],
        'contact' => ['store_phone', 'store_whatsapp', 'store_email', 'store_address', 'store_facebook', 'store_instagram', 'store_youtube', 'store_tiktok'],
        'seo' => ['store_seo_title', 'store_seo_description'],
    ];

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
        foreach ($keys as $k) {
            $v = $k === 'store_block_out_of_stock' ? ($req->str($k) === '1' ? '1' : '0') : mb_substr($req->str($k), 0, $k === 'store_footer_text' || $k === 'store_seo_description' ? 500 : 250);
            $v = $this->clean($k, $v);
            Settings::set(bid(), $k, $v);
        }
        flash('success', 'সেভ হয়েছে');
        redirect('/store', ['tab' => $section === 'look' ? 'look' : $section]);
    }

    private function clean(string $k, string $v): string
    {
        if ($k === 'store_color') {
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $v)) {
                throw new \InvalidArgumentException('রঙ #047857-এর মতো করে দিন');
            }
            return strtolower($v);
        }
        if (in_array($k, ['store_delivery_inside', 'store_delivery_outside', 'store_free_delivery_over'], true)) {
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
            ['প্রাইভেসি পলিসি', 'privacy', "অর্ডার ডেলিভারির জন্য আমরা আপনার নাম, ফোন আর ঠিকানা নিই। এই তথ্য শুধু অর্ডার পৌঁছানো আর যোগাযোগের কাজে ব্যবহার হয়, কারও কাছে বিক্রি করা হয় না।"],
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
