<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Services\FraudService;
use App\Services\Messenger;
use App\Services\Settings;

/** ফেসবুক মেসেঞ্জার: Meta webhook আর প্যানেলের "মেসেঞ্জার অর্ডার" */
final class MessengerController
{
    private function business(string $token): ?array
    {
        return strlen($token) >= 16 ? DB::one("SELECT * FROM businesses WHERE webhook_token = ? AND status = 'active'", [$token]) : null;
    }

    /** Meta যখন Callback URL যাচাই করে: hub.mode=subscribe, hub.verify_token, hub.challenge */
    public function verify(Request $req, string $token): Response
    {
        $b = $this->business($token);
        $mode = $req->str('hub_mode') ?: $req->str('hub.mode');
        $vt = $req->str('hub_verify_token') ?: $req->str('hub.verify_token');
        $challenge = $req->str('hub_challenge') ?: $req->str('hub.challenge');
        if (!$b || $mode !== 'subscribe' || !hash_equals(Messenger::verifyToken((int) $b['id']), $vt)) {
            return new Response('forbidden', 403, ['Content-Type' => 'text/plain']);
        }
        return new Response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $req, string $token): Response
    {
        $b = $this->business($token);
        if (!$b) {
            return new Response('not found', 404, ['Content-Type' => 'text/plain']);
        }
        $bid = (int) $b['id'];
        if (!Messenger::validSignature($bid, $req->raw, (string) ($req->header('x-hub-signature-256') ?? ''))) {
            return new Response('bad signature', 403, ['Content-Type' => 'text/plain']);
        }
        if (Messenger::enabled($bid)) {
            $payload = json_decode($req->raw, true);
            Messenger::handle($bid, is_array($payload) ? $payload : []);
        }
        // Meta ২০০ না পেলে বারবার পাঠায়
        return new Response('EVENT_RECEIVED', 200, ['Content-Type' => 'text/plain']);
    }

    /** রিভিউয়ার শুধু পরীক্ষার খসড়া দেখে — আসল কাস্টমারের তথ্য কখনো না */
    private function scope(string $alias = ''): string
    {
        return Auth::isReviewer() ? " AND (lower({$alias}name) = 'test user' OR {$alias}phone = '01712345678')" : '';
    }

    public function index(Request $req): string
    {
        $b = bid();
        $sc = $this->scope();
        $tab = in_array($req->str('tab'), ['pending', 'done'], true) ? $req->str('tab') : 'pending';
        $rows = $tab === 'pending'
            ? DB::all("SELECT * FROM messenger_drafts WHERE business_id = ? AND status = 'pending'$sc ORDER BY updated_at DESC LIMIT 200", [$b])
            : DB::all("SELECT d.*, o.invoice FROM messenger_drafts d LEFT JOIN orders o ON o.id = d.order_id WHERE d.business_id = ? AND d.status <> 'pending'{$this->scope('d.')} ORDER BY d.updated_at DESC LIMIT 100", [$b]);
        $ratios = [];
        foreach ($rows as $r) {
            if ($r['phone'] && $tab === 'pending' && !Auth::isReviewer()) {
                $ratios[$r['id']] = FraudService::check($b, (string) $r['phone'], false, false);
            }
        }
        return view('messenger/index', [
            'title' => 'মেসেঞ্জার অর্ডার', 'tab' => $tab, 'rows' => $rows, 'ratios' => $ratios,
            'connected' => Messenger::enabled($b) && Settings::get($b, 'messenger_page_token', '') !== '',
            'pendingCount' => (int) DB::value("SELECT COUNT(*) FROM messenger_drafts WHERE business_id = ? AND status = 'pending'$sc", [$b]),
            'reviewer' => Auth::isReviewer(),
        ]);
    }

    /** কথোপকথনের মেসেজগুলো (খসড়ার পাশে দেখাতে) */
    public function thread(Request $req, string $id): string
    {
        $d = DB::one('SELECT * FROM messenger_drafts WHERE id = ? AND business_id = ?' . $this->scope(), [(int) $id, bid()]) ?? throw new HttpError(404);
        $msgs = DB::all('SELECT text, from_page, created_at FROM messenger_messages WHERE business_id = ? AND psid = ? ORDER BY id DESC LIMIT 40', [bid(), $d['psid']]);
        return view('messenger/thread', ['title' => 'মেসেঞ্জার কথোপকথন', 'd' => $d, 'msgs' => array_reverse($msgs), 'reviewer' => Auth::isReviewer()]);
    }

    public function convert(Request $req, string $id): never
    {
        $d = DB::one("SELECT * FROM messenger_drafts WHERE id = ? AND business_id = ? AND status = 'pending'" . $this->scope(), [(int) $id, bid()]) ?? throw new HttpError(404);
        $raw = implode("\n", array_column(DB::all('SELECT text FROM messenger_messages WHERE business_id = ? AND psid = ? AND from_page = 0 ORDER BY id DESC LIMIT 12', [bid(), $d['psid']]), 'text'));
        $_SESSION['_prefill_order'] = [
            'recipient_name' => (string) ($d['name'] ?: $d['profile_name']), 'recipient_phone' => (string) $d['phone'],
            'recipient_address' => (string) $d['address'], 'items' => [], 'source' => 'facebook',
            'note' => trim('মেসেঞ্জার থেকে' . ($d['product'] ? ' · ' . $d['product'] . ($d['qty'] ? ' × ' . $d['qty'] : '') : '') . ($d['alt_phone'] ? ' · বিকল্প নম্বর ' . $d['alt_phone'] : '')),
            'raw' => $raw,
        ];
        redirect('/orders/create', ['from_messenger' => $d['id']]);
    }

    public function dismiss(Request $req, string $id): never
    {
        DB::run("UPDATE messenger_drafts SET status = 'dismissed', updated_at = ? WHERE id = ? AND business_id = ? AND status = 'pending'", [now(), (int) $id, bid()]);
        flash('success', 'খসড়া সরানো হয়েছে');
        back();
    }
}
