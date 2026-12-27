<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\Activity;
use App\Services\Messenger;
use App\Services\OrderMessage;
use App\Services\OrderParser;
use App\Services\Settings;
use App\Services\WhatsApp;

/** WhatsApp ইনবক্স: চ্যাটের তালিকা, কথোপকথন, উত্তর আর নম্বর যুক্ত করা */
final class InboxController
{
    private function shop(string $token): ?array
    {
        return strlen($token) >= 16 ? DB::one("SELECT id FROM businesses WHERE webhook_token = ? AND status = 'active'", [$token]) : null;
    }

    public function verify(Request $req, string $token): Response
    {
        $b = $this->shop($token);
        $get = fn(string $k) => $req->str('hub_' . $k) ?: $req->str('hub.' . $k);
        if (!$b || $get('mode') !== 'subscribe' || !hash_equals(Messenger::verifyToken((int) $b['id']), $get('verify_token'))) {
            return new Response('forbidden', 403, ['Content-Type' => 'text/plain']);
        }
        return new Response($get('challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $req, string $token): Response
    {
        $b = $this->shop($token);
        if (!$b || !WhatsApp::validSignature((int) $b['id'], $req->raw, (string) ($req->header('x-hub-signature-256') ?? ''))) {
            return new Response('forbidden', 403, ['Content-Type' => 'text/plain']);
        }
        if (WhatsApp::connected((int) $b['id'])) {
            WhatsApp::handle((int) $b['id'], (array) (json_decode($req->raw, true) ?: []));
        }
        return new Response('ok', 200, ['Content-Type' => 'text/plain']);
    }

    /** @return list<array<string,mixed>> */
    private function chats(Request $req): array
    {
        $w = ['business_id = ?'];
        $p = [bid()];
        if ($req->str('show') === 'unread') {
            $w[] = 'unread > 0';
        }
        $q = trim(en_digits($req->str('q')));
        if ($q !== '') {
            $l = DB::like();
            $w[] = "(name $l ? OR contact LIKE ? OR last_text $l ?)";
            array_push($p, "%$q%", '%' . (ltrim($q, '0+') ?: $q) . '%', "%$q%");
        }
        return DB::all('SELECT * FROM wa_chats WHERE ' . implode(' AND ', $w) . ' AND last_at IS NOT NULL ORDER BY last_at DESC, id DESC LIMIT 100', $p);
    }

    private function find(string $id): array
    {
        return DB::one('SELECT * FROM wa_chats WHERE id = ? AND business_id = ?', [(int) $id, bid()]) ?? throw new HttpError(404);
    }

    public function index(Request $req): string
    {
        return $this->page($req, null);
    }

    public function thread(Request $req, string $id): string
    {
        return $this->page($req, $this->find($id));
    }

    private function page(Request $req, ?array $chat): string
    {
        $b = bid();
        if ($chat) {
            WhatsApp::markRead($b, $chat);
        }
        $orders = $chat && $chat['phone'] ? DB::all('SELECT * FROM orders WHERE business_id = ? AND recipient_phone = ? ORDER BY id DESC LIMIT 3', [$b, $chat['phone']]) : [];
        $ready = [];
        if ($orders) {
            $vars = OrderMessage::forOrders($b, (string) business()['name'], [$orders[0]])[(int) $orders[0]['id']]['vars'];
            foreach (OrderMessage::templates($b) as $k => $t) {
                if ($k !== 'blank') {
                    $ready[] = ['label' => $t['label'], 'text' => OrderMessage::fill($t['text'], $vars)];
                }
            }
        }
        $msgs = $chat ? array_reverse(DB::all('SELECT * FROM wa_messages WHERE chat_id = ? AND business_id = ? ORDER BY id DESC LIMIT 60', [$chat['id'], $b])) : [];
        return view('inbox/index', [
            'title' => 'WhatsApp ইনবক্স', 'connected' => WhatsApp::connected($b), 'chats' => $this->chats($req), 'chat' => $chat, 'msgs' => $msgs,
            'orders' => $orders, 'ready' => $ready, 'q' => $req->str('q'), 'show' => $req->str('show') === 'unread' ? 'unread' : '',
            'canReply' => $chat && WhatsApp::canReply($chat),
        ]);
    }

    /** খোলা পাতা কয়েক সেকেন্ড পরপর নতুন মেসেজ আছে কি না দেখে */
    public function poll(Request $req): Response
    {
        $b = bid();
        $out = ['ok' => true, 'list' => View::partial('inbox/_list', ['chats' => $this->chats($req), 'active' => $req->int('chat')])];
        if ($req->int('chat') > 0) {
            $c = $this->find((string) $req->int('chat'));
            $out += $this->news($c, $req->int('after'));
            if ($out['last'] > $req->int('after')) {
                WhatsApp::markRead($b, $c);
            }
        }
        return Response::json($out);
    }

    private function news(array $chat, int $after): array
    {
        $rows = DB::all('SELECT * FROM wa_messages WHERE chat_id = ? AND business_id = ? AND id > ? ORDER BY id LIMIT 50', [$chat['id'], bid(), $after]);
        $ticks = [];
        foreach (DB::all("SELECT id, status, error FROM wa_messages WHERE chat_id = ? AND direction = 'out' ORDER BY id DESC LIMIT 20", [$chat['id']]) as $m) {
            $ticks[(int) $m['id']] = View::partial('inbox/_tick', ['m' => $m]);
        }
        return ['html' => implode('', array_map(fn($m) => View::partial('inbox/_bubble', ['m' => $m]), $rows)), 'last' => $rows ? (int) end($rows)['id'] : $after, 'ticks' => $ticks, 'canReply' => WhatsApp::canReply($this->find((string) $chat['id']))];
    }

    public function send(Request $req, string $id): Response
    {
        $b = bid();
        $c = $this->find($id);
        if (!WhatsApp::connected($b)) {
            throw new \InvalidArgumentException('আগে WhatsApp নম্বর যুক্ত করুন');
        }
        $text = trim(str_replace("\r", '', $req->str('text')));
        if (mb_strlen($text) > 4000) {
            throw new \InvalidArgumentException('মেসেজ বেশি লম্বা');
        }
        $file = $req->files['image'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            WhatsApp::sendImage($b, $c, $file, $text, Auth::id());
        } elseif ($text !== '') {
            WhatsApp::sendText($b, $c, $text, Auth::id());
        } else {
            throw new \InvalidArgumentException('মেসেজ লিখুন');
        }
        return Response::json(['ok' => true] + $this->news($c, $req->int('after')));
    }

    public function media(Request $req, string $id): Response
    {
        $m = DB::one('SELECT * FROM wa_messages WHERE id = ? AND business_id = ? AND media_id IS NOT NULL', [(int) $id, bid()]) ?? throw new HttpError(404);
        $f = WhatsApp::media(bid(), (string) $m['media_id']);
        if (!$f) {
            throw new HttpError(404, 'ফাইলটা আর পাওয়া যাচ্ছে না, বা ৪ MB-র বেশি');
        }
        // গ্রাহকের পাঠানো ফাইল আমাদের সাইটে খুলে চলতে পারবে না: শুধু ছবি, অডিও, ভিডিও দেখানো হয়, বাকি সব ডাউনলোড
        $inline = preg_match('#^(image/(jpeg|png|webp|gif)|audio/(ogg|mpeg|mp4|aac|amr)|video/(mp4|3gpp))$#', $f['mime']) === 1;
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', strtok((string) $m['text'], "\n") ?: '') ?: 'file';
        return new Response($f['body'], 200, [
            'Content-Type' => $inline ? $f['mime'] : 'application/octet-stream',
            'Content-Disposition' => $inline ? 'inline' : 'attachment; filename="' . substr($name, 0, 80) . '"',
            'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function order(Request $req, string $id): never
    {
        $c = $this->find($id);
        $texts = array_reverse(array_column(DB::all("SELECT text FROM wa_messages WHERE chat_id = ? AND direction = 'in' AND type = 'text' ORDER BY id DESC LIMIT 12", [$c['id']]), 'text'));
        $p = OrderParser::parse(implode("\n", $texts));
        $_SESSION['_prefill_order'] = [
            'recipient_name' => (string) ($p['name'] ?: $c['name']), 'recipient_phone' => (string) ($p['phone'] ?: $c['phone']), 'recipient_address' => (string) $p['address'],
            'items' => [], 'source' => 'whatsapp', 'note' => trim('WhatsApp থেকে' . (!empty($p['product']) ? ' · ' . $p['product'] : '')), 'raw' => implode("\n", $texts),
        ];
        redirect('/orders/create');
    }

    // ---------------------------------------------------------------- নম্বর যুক্ত করা

    public function setup(): string
    {
        $b = bid();
        return view('inbox/setup', [
            'title' => 'WhatsApp নম্বর', 'connected' => WhatsApp::connected($b), 'number' => (string) Settings::get($b, 'wa_number', ''),
            'token' => Settings::masked($b, 'wa_token'), 'secret' => Settings::masked($b, 'wa_app_secret'), 'waba' => (string) Settings::get($b, 'wa_waba_id', ''),
            'phoneId' => (string) Settings::get($b, 'wa_phone_id', ''), 'numbers' => json_decode((string) Settings::get($b, 'wa_numbers', '[]'), true) ?: [],
            'sharedSecret' => Settings::get($b, 'messenger_app_secret', '') !== '', 'verify' => Messenger::verifyToken($b), 'hook' => url('webhook/whatsapp/' . business()['webhook_token']),
        ]);
    }

    public function connect(Request $req): never
    {
        $b = bid();
        if ($req->str('forget') === '1') {
            foreach (['wa_token', 'wa_app_secret', 'wa_phone_id', 'wa_waba_id', 'wa_number', 'wa_numbers'] as $k) {
                Settings::set($b, $k, null);
            }
            Settings::set($b, 'wa_on', '0');
            flash('success', 'WhatsApp নম্বর সরানো হয়েছে। আগের মেসেজগুলো থাকবে');
            redirect('/inbox/setup');
        }
        $keep = fn(string $f): ?string => ($v = trim($req->str($f))) === '' || str_contains($v, '•') ? null : $v;
        $token = $keep('wa_token');
        $secret = $keep('wa_app_secret');
        $waba = trim(en_digits($req->str('wa_waba_id')));
        $pin = trim(en_digits($req->str('pin')));
        if ($token !== null && !preg_match('/^EA[A-Za-z0-9]{40,}$/', $token)) {
            throw new \InvalidArgumentException('টোকেন EA দিয়ে শুরু হয়, আবার কপি করুন');
        }
        if ($secret !== null && !preg_match('/^[a-f0-9]{32}$/', $secret)) {
            throw new \InvalidArgumentException('App Secret ৩২ অক্ষরের (Meta অ্যাপ → App settings → Basic থেকে কপি করুন)');
        }
        if (!preg_match('/^\d{8,25}$/', $waba)) {
            throw new \InvalidArgumentException('WhatsApp Business Account ID শুধু সংখ্যা');
        }
        if ($pin !== '' && !preg_match('/^\d{6}$/', $pin)) {
            throw new \InvalidArgumentException('PIN ৬ সংখ্যার হতে হবে');
        }
        $use = $token ?? (string) Settings::get($b, 'wa_token', '');
        if ($use === '') {
            throw new \InvalidArgumentException('টোকেন দিন');
        }
        if ($secret === null && WhatsApp::secret($b) === '') {
            throw new \InvalidArgumentException('App Secret দিন');
        }
        $nums = WhatsApp::numbers($b, $waba, $use);
        if (!$nums) {
            throw new \InvalidArgumentException('এই অ্যাকাউন্টে কোনো নম্বর নেই। আগে WhatsApp Manager-এ নম্বর যোগ করুন');
        }
        if ($token !== null) {
            Settings::set($b, 'wa_token', $token);
        }
        if ($secret !== null) {
            Settings::set($b, 'wa_app_secret', $secret);
        }
        Settings::set($b, 'wa_waba_id', $waba);
        Settings::set($b, 'wa_numbers', json_encode($nums, JSON_UNESCAPED_UNICODE));
        $pick = $req->str('wa_phone_id') ?: (count($nums) === 1 ? $nums[0]['id'] : '');
        $num = current(array_filter($nums, fn($n) => $n['id'] === $pick)) ?: null;
        if (!$num) {
            Settings::set($b, 'wa_on', '0');
            flash('success', 'কয়েকটা নম্বর পাওয়া গেছে। একটা বাছাই করে আবার সেভ করুন');
            redirect('/inbox/setup');
        }
        if ($pin !== '') {
            WhatsApp::register($b, $num['id'], $pin, $use);
        } elseif (!$num['live']) {
            Settings::set($b, 'wa_on', '0');
            throw new \InvalidArgumentException('নম্বরটা এখনো চালু হয়নি। নিজের মতো ৬ সংখ্যার একটা PIN ঠিক করে নিচে বসিয়ে আবার সেভ করুন');
        }
        WhatsApp::subscribe($b, $waba, $use);
        Settings::set($b, 'wa_phone_id', $num['id']);
        Settings::set($b, 'wa_number', $num['number']);
        Settings::set($b, 'wa_on', '1');
        Activity::log('settings.saved', 'settings', null, ['section' => 'whatsapp', 'number' => $num['number']]);
        flash('success', $num['number'] . ' যুক্ত হয়েছে। অন্য ফোন থেকে এই নম্বরে একটা মেসেজ দিয়ে দেখুন');
        redirect('/inbox');
    }
}
