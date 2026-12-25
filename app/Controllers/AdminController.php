<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;

/** প্ল্যাটফর্মের মালিকের জন্য: নতুন দোকানের আবেদন অনুমোদন বা বাতিল */
final class AdminController
{
    private function guard(): void
    {
        if (!Auth::isPlatformAdmin()) {
            throw new HttpError(403, 'এই কাজের অনুমতি আপনার নেই।');
        }
    }

    public function shops(Request $req): string
    {
        $this->guard();
        $sql = "SELECT b.id, b.name, b.status, b.created_at, u.name AS owner, u.phone, u.email, (SELECT COUNT(*) FROM orders o WHERE o.business_id = b.id) AS orders
            FROM businesses b LEFT JOIN business_user bu ON bu.business_id = b.id AND bu.role = 'owner' LEFT JOIN users u ON u.id = bu.user_id";
        return view('admin/shops', [
            'title' => 'দোকানের আবেদন',
            'waiting' => DB::all("$sql WHERE b.status = 'pending' ORDER BY b.id"),
            'others' => DB::all("$sql WHERE b.status <> 'pending' ORDER BY b.id DESC LIMIT 200"),
        ]);
    }

    public function approve(Request $req, string $id): never
    {
        $this->decide((int) $id, 'active', ['pending', 'rejected']);
        flash('success', 'দোকান চালু হয়েছে — মালিককে জানিয়ে দিন');
        redirect('/admin/shops');
    }

    public function reject(Request $req, string $id): never
    {
        $this->decide((int) $id, 'rejected', ['pending']);
        flash('success', 'আবেদন বাতিল করা হয়েছে');
        redirect('/admin/shops');
    }

    /** শুধু আবেদনের অবস্থায় থাকা দোকান বদলানো যায়, চালু দোকান এখান থেকে বন্ধ হয় না */
    private function decide(int $id, string $to, array $from): void
    {
        $this->guard();
        $b = DB::one('SELECT id, status FROM businesses WHERE id = ?', [$id]);
        if (!$b || !in_array($b['status'], $from, true)) {
            throw new HttpError(404);
        }
        DB::update('businesses', ['status' => $to, 'updated_at' => now()], ['id' => $id]);
    }
}
