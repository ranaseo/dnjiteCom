<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Services\Activity;
use App\Services\Landing;
use App\Services\Plans;
use App\Services\StoreService;

/** প্যানেলে ল্যান্ডিং পেজ বানানো ও ফলাফল দেখা */
final class LandingController
{
    private function business(): array
    {
        return DB::one('SELECT * FROM businesses WHERE id = ?', [bid()]) ?? throw new HttpError(404);
    }

    private function find(string $id): array
    {
        return DB::one('SELECT * FROM landing_pages WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404);
    }

    public function index(Request $req): string
    {
        $rows = DB::all("SELECT l.*, p.name AS product,
            (SELECT COUNT(*) FROM orders o WHERE o.landing_id = l.id) AS orders,
            (SELECT COUNT(*) FROM orders o WHERE o.landing_id = l.id AND o.status = 'delivered') AS delivered,
            (SELECT COALESCE(SUM(o.total), 0) FROM orders o WHERE o.landing_id = l.id AND o.status NOT IN ('cancelled','returned')) AS sales
            FROM landing_pages l LEFT JOIN products p ON p.id = l.product_id WHERE l.business_id = ? ORDER BY l.id DESC", [bid()]);
        $b = $this->business();
        return view('store/admin/landings', ['title' => 'ল্যান্ডিং পেজ', 'rows' => $rows, 'b' => $b, 'base' => $b['store_slug'] ? StoreService::baseUrl($b) : null]);
    }

    private function form(?array $page): string
    {
        $b = $this->business();
        return view('store/admin/landing-edit', [
            'title' => $page ? $page['title'] : 'নতুন ল্যান্ডিং পেজ', 'p' => $page, 'b' => $b,
            'products' => DB::all('SELECT id, name, sale_price FROM products WHERE business_id = ? AND (is_active = 1 OR id = ?) ORDER BY name LIMIT 1000', [bid(), (int) ($page['product_id'] ?? 0)]),
            'preview' => $page && $b['store_slug'] ? url('s/' . $b['store_slug'] . '/l/' . rawurlencode((string) $page['slug']), ['draft' => Landing::draftKey((int) $page['id'])]) : null,
            'live' => $page && $b['store_slug'] ? StoreService::baseUrl($b) . '/l/' . rawurlencode((string) $page['slug']) : null,
        ]);
    }

    public function create(Request $req): string
    {
        if (!$this->business()['store_slug']) {
            flash('error', 'আগে স্টোরের লিংক ঠিক করুন, ল্যান্ডিং পেজ ওই ঠিকানাতেই খোলে');
            redirect('/store');
        }
        Plans::ensureRoom(bid(), 'landing');
        return $this->form(null);
    }

    public function edit(Request $req, string $id): string
    {
        return $this->form($this->find($id));
    }

    /** পাশাপাশি ঘরগুলো (name[], name2[]) থেকে সারি বানায় */
    private static function rows(Request $req, array $fields, int $max, callable $keep): string
    {
        $out = [];
        $first = array_key_first($fields);
        foreach ((array) ($req->post[$first] ?? []) as $i => $_) {
            $row = [];
            foreach ($fields as $post => [$key, $len]) {
                $row[$key] = mb_substr(trim((string) (((array) ($req->post[$post] ?? []))[$i] ?? '')), 0, $len);
            }
            if ($keep($row) && count($out) < $max) {
                $out[] = $row;
            }
        }
        return (string) json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function save(Request $req, ?string $id = null): never
    {
        $old = $id ? $this->find($id) : null;
        if (!$old) {
            Plans::ensureRoom(bid(), 'landing');
        }
        $pid = $req->int('product_id');
        $product = DB::one('SELECT id, name FROM products WHERE id = ? AND business_id = ?', [$pid, bid()]) ?? throw new \InvalidArgumentException('পণ্য বাছাই করুন');
        $title = $req->str('title') ?: (string) $product['name'];
        $headline = $req->str('headline') ?: (string) $product['name'];
        $video = $req->str('video_url');
        if ($video !== '' && !Landing::embed($video)) {
            throw new \InvalidArgumentException('ভিডিওর লিংক YouTube বা Facebook থেকে দিন');
        }
        $images = [];
        foreach (preg_split('/\s+/', (string) ($req->post['images'] ?? '')) ?: [] as $u) {
            if (preg_match('#^(https?://|/)\S+$#', $u) && mb_strlen($u) <= 500 && count($images) < 12) {
                $images[] = $u;
            }
        }
        $packs = array_map(function (array $p) {
            foreach (['qty', 'price', 'was'] as $k) {
                $p[$k] = str_replace([',', '৳', ' '], '', en_digits($p[$k]));
            }
            if (!is_numeric($p['price']) || (float) $p['price'] <= 0 || (float) $p['price'] > 1000000) {
                throw new \InvalidArgumentException('প্রতিটা প্যাকের দাম সংখ্যায় দিন');
            }
            return ['label' => $p['label'], 'qty' => max(1, min(50, (int) $p['qty'])), 'price' => round((float) $p['price'], 2), 'was' => is_numeric($p['was']) ? round((float) $p['was'], 2) : 0];
        }, Landing::list(self::rows($req, ['pack_label' => ['label', 80], 'pack_qty' => ['qty', 5], 'pack_price' => ['price', 12], 'pack_was' => ['was', 12]], 6, fn($r) => $r['price'] !== '')));
        $color = $req->str('color');
        $data = [
            'product_id' => $pid, 'title' => mb_substr($title, 0, 150),
            'slug' => StoreService::uniqueSlug('landing_pages', bid(), StoreService::slugify($req->str('slug') ?: $title, 'offer'), $old ? (int) $old['id'] : null),
            'style' => isset(Landing::STYLES[$req->str('style')]) ? $req->str('style') : 'clean',
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : null,
            'headline' => mb_substr($headline, 0, 200), 'subhead' => mb_substr(trim((string) ($req->post['subhead'] ?? '')), 0, 1000),
            'notice' => mb_substr($req->str('notice'), 0, 200), 'video_url' => mb_substr($video, 0, 255),
            'images' => json_encode($images, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'points' => mb_substr(trim((string) ($req->post['points'] ?? '')), 0, 3000), 'body' => mb_substr(trim((string) ($req->post['body'] ?? '')), 0, 20000),
            'packs' => json_encode($packs, JSON_UNESCAPED_UNICODE),
            'reviews' => self::rows($req, ['rv_name' => ['name', 60], 'rv_text' => ['text', 600], 'rv_image' => ['image', 500]], 12, fn($r) => $r['text'] !== '' || preg_match('#^(https?://|/)#', $r['image'])),
            'faq' => self::rows($req, ['faq_q' => ['q', 160], 'faq_a' => ['a', 800]], 12, fn($r) => $r['q'] !== '' && $r['a'] !== ''),
            'button' => mb_substr($req->str('button'), 0, 60), 'is_published' => $req->str('is_published') === '1' ? 1 : 0, 'updated_at' => now(),
        ];
        if ($old) {
            DB::update('landing_pages', $data, ['id' => $old['id']]);
            $lid = (int) $old['id'];
        } else {
            $lid = DB::insert('landing_pages', $data + ['business_id' => bid(), 'created_at' => now()]);
        }
        Activity::log('landing.saved', 'landing_page', $lid);
        flash('success', $data['is_published'] ? 'সেভ হয়েছে, পাতাটা চালু আছে' : 'খসড়া সেভ হয়েছে, গ্রাহক এখনো দেখতে পাচ্ছে না');
        redirect('/store/landing/' . $lid);
    }

    public function copy(Request $req, string $id): never
    {
        $p = $this->find($id);
        Plans::ensureRoom(bid(), 'landing');
        unset($p['id']);
        $p['title'] = mb_substr($p['title'] . ' (কপি)', 0, 150);
        $new = DB::insert('landing_pages', array_merge($p, ['slug' => StoreService::uniqueSlug('landing_pages', bid(), (string) $p['slug']), 'is_published' => 0, 'views' => 0, 'created_at' => now(), 'updated_at' => now()]));
        flash('success', 'কপি হয়েছে, বদলে নিয়ে প্রকাশ করুন');
        redirect('/store/landing/' . $new);
    }

    public function delete(Request $req, string $id): never
    {
        $p = $this->find($id);
        DB::delete('landing_pages', ['id' => $p['id']]);
        flash('success', 'ল্যান্ডিং পেজ মুছে ফেলা হয়েছে, অর্ডারগুলো রয়ে গেছে');
        redirect('/store/landing');
    }
}
