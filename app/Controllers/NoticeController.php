<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Services\Lang;
use App\Services\PhoneNotice;
use App\Services\WebPush;

/** ফোনের নোটিফিকেশন চালু/বন্ধ, আর নোটিফিকেশনে চাপলে ঠিক দোকানের অর্ডার খোলা */
final class NoticeController
{
    public function key(Request $req): Response
    {
        return Response::json(['key' => WebPush::publicKey()]);
    }

    public function subscribe(Request $req): Response
    {
        $uid = (int) Auth::id();
        $id = PhoneNotice::subscribe($uid, $req->str('endpoint'), $req->str('p256dh'), $req->str('auth'), (string) $req->header('user-agent'), Lang::current());
        if ($req->str('hello') !== '1') {
            return Response::json(['ok' => true]);
        }
        $en = Lang::current() === 'en';
        $r = PhoneNotice::to(DB::one('SELECT * FROM push_devices WHERE id = ?', [$id]), [
            'title' => $en ? 'Notifications are on' : 'নোটিফিকেশন চালু হয়েছে',
            'body' => $en ? 'New orders will show up here.' : 'নতুন অর্ডার এলে এখানেই দেখাবে।', 'url' => '/', 'tag' => 'hello',
        ]);
        return Response::json(['ok' => $r['ok'], 'error' => $r['error']]);
    }

    public function unsubscribe(Request $req): Response
    {
        PhoneNotice::unsubscribe((int) Auth::id(), $req->str('endpoint'));
        return Response::json(['ok' => true]);
    }

    public function order(Request $req, string $id): never
    {
        $bid = (int) DB::value('SELECT business_id FROM orders WHERE id = ?', [(int) $id]);
        if (!$bid || ($bid !== (int) (Auth::business()['id'] ?? 0) && !Auth::switchBusiness($bid))) {
            throw new HttpError(404);
        }
        redirect('/orders/' . (int) $id);
    }
}
