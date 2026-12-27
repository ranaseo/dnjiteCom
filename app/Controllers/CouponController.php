<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Services\Activity;
use App\Services\Coupons;

final class CouponController
{
    public function index(Request $req): string
    {
        $rows = DB::all("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.business_id = c.business_id AND o.coupon_code = c.code AND o.status <> 'cancelled') AS used,
            (SELECT COALESCE(SUM(o.discount), 0) FROM orders o WHERE o.business_id = c.business_id AND o.coupon_code = c.code AND o.status <> 'cancelled') AS given
            FROM coupons c WHERE c.business_id = ? ORDER BY c.is_active DESC, c.id DESC", [bid()]);
        $edit = $req->int('edit') ? DB::one('SELECT * FROM coupons WHERE id = ? AND business_id = ?', [$req->int('edit'), bid()]) : null;
        return view('store/admin/coupons', ['title' => 'কুপন', 'rows' => $rows, 'edit' => $edit]);
    }

    public function save(Request $req, ?string $id = null): never
    {
        $old = $id ? (DB::one('SELECT * FROM coupons WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404)) : null;
        $code = Coupons::normalize($req->str('code'));
        if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $code)) {
            throw new \InvalidArgumentException('কুপন কোড ইংরেজি অক্ষর আর সংখ্যায় ৩–৩০ অক্ষরের দিন, যেমন EID100');
        }
        $dup = DB::value('SELECT id FROM coupons WHERE business_id = ? AND code = ?', [bid(), $code]);
        if ($dup && (int) $dup !== (int) ($old['id'] ?? 0)) {
            throw new \InvalidArgumentException('এই কোড আগেই আছে');
        }
        $type = $req->str('type');
        if (!isset(Coupons::TYPES[$type])) {
            throw new \InvalidArgumentException('ছাড়ের ধরন বাছাই করুন');
        }
        $num = fn(string $k) => max(0.0, (float) str_replace([',', '৳', '%', ' '], '', en_digits($req->str($k, '0'))));
        $value = $type === 'delivery' ? 0.0 : $num('value');
        if ($type !== 'delivery' && ($value <= 0 || ($type === 'percent' && $value > 100))) {
            throw new \InvalidArgumentException($type === 'percent' ? 'ছাড় ১ থেকে ১০০ শতাংশের মধ্যে দিন' : 'ছাড়ের টাকা দিন');
        }
        $ends = $req->str('ends_on');
        $data = ['code' => $code, 'type' => $type, 'value' => $value, 'max_discount' => $type === 'percent' ? $num('max_discount') : 0, 'min_order' => $num('min_order'),
            'usage_limit' => (int) $num('usage_limit'), 'once_per_phone' => $req->str('once_per_phone') === '1' ? 1 : 0,
            'ends_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $ends) ? $ends : null, 'is_active' => $req->str('is_active') === '1' ? 1 : 0];
        if ($old) {
            DB::update('coupons', $data, ['id' => $old['id']]);
        } else {
            $id = DB::insert('coupons', $data + ['business_id' => bid(), 'created_at' => now()]);
        }
        Activity::log('coupon.saved', 'coupon', (int) $id);
        flash('success', 'কুপন সেভ হয়েছে');
        redirect('/store/coupons');
    }

    public function delete(Request $req, string $id): never
    {
        DB::run('DELETE FROM coupons WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        flash('success', 'কুপন মুছে ফেলা হয়েছে');
        redirect('/store/coupons');
    }
}
