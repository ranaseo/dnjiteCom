<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * WhatsApp ইনবক্স: Meta-র WhatsApp Cloud API।
 * প্রতিটা দোকান নিজের নম্বর আর টোকেন বসায়। মেসেজ আসে webhook-এ (App Secret দিয়ে সই যাচাই), উত্তর যায় Graph API দিয়ে।
 * নিয়ম: গ্রাহকের শেষ মেসেজের ২৪ ঘণ্টার মধ্যে যা খুশি লেখা যায়, তার পরে শুধু Meta-র অনুমোদিত টেমপ্লেট।
 */
final class WhatsApp
{
    private const GRAPH = 'https://graph.facebook.com/v25.0';
    private const WINDOW = 86400;
    public const TYPE_LABELS = ['image' => 'ছবি', 'video' => 'ভিডিও', 'audio' => 'ভয়েস মেসেজ', 'document' => 'ফাইল', 'sticker' => 'স্টিকার', 'location' => 'লোকেশন', 'contacts' => 'কন্টাক্ট', 'other' => 'এই ধরনের মেসেজ এখানে দেখানো যায় না'];

    public static function connected(int $bid): bool
    {
        return Settings::get($bid, 'wa_on', '0') === '1' && Settings::get($bid, 'wa_token', '') !== '' && Settings::get($bid, 'wa_phone_id', '') !== '';
    }

    /** একই Meta অ্যাপে Messenger থাকলে তার App Secret-ই চলে */
    public static function secret(int $bid): string
    {
        return (string) (Settings::get($bid, 'wa_app_secret', '') ?: Settings::get($bid, 'messenger_app_secret', ''));
    }

    public static function validSignature(int $bid, string $raw, string $header): bool
    {
        $s = self::secret($bid);
        return $s !== '' && hash_equals('sha256=' . hash_hmac('sha256', $raw, $s), $header);
    }

    public static function unread(int $bid): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM wa_chats WHERE business_id = ? AND unread > 0', [$bid]);
    }

    public static function canReply(array $chat): bool
    {
        return $chat['last_in_at'] !== null && strtotime((string) $chat['last_in_at']) > time() - self::WINDOW;
    }

    // ---------------------------------------------------------------- আসা মেসেজ

    public static function handle(int $bid, array $payload): int
    {
        if (($payload['object'] ?? '') !== 'whatsapp_business_account') {
            return 0;
        }
        $phoneId = (string) Settings::get($bid, 'wa_phone_id', '');
        $n = 0;
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $ch) {
                $v = $ch['value'] ?? null;
                if (!is_array($v) || (string) ($v['metadata']['phone_number_id'] ?? '') !== $phoneId) {
                    continue; // একই অ্যাকাউন্টের অন্য নম্বর
                }
                $names = [];
                foreach ((array) ($v['contacts'] ?? []) as $c) {
                    foreach (['wa_id', 'user_id'] as $k) {
                        if (!empty($c[$k])) {
                            $names[(string) $c[$k]] = (string) ($c['profile']['name'] ?? '');
                        }
                    }
                }
                foreach ((array) ($v['messages'] ?? []) as $m) {
                    $n += is_array($m) ? self::store($bid, $m, (string) ($m['from'] ?? $m['from_user_id'] ?? ''), $names, 'in') : 0;
                }
                // নম্বরটা ফোনের WhatsApp Business অ্যাপেও চললে ওখান থেকে পাঠানো উত্তর
                foreach ((array) ($v['message_echoes'] ?? []) as $m) {
                    $n += is_array($m) ? self::store($bid, $m, (string) ($m['to'] ?? $m['to_user_id'] ?? ''), $names, 'out') : 0;
                }
                foreach ((array) ($v['statuses'] ?? []) as $s) {
                    self::status($bid, (array) $s);
                }
            }
        }
        return $n;
    }

    /** গ্রাহকের পরিচয়: সাধারণত ফোন নম্বর; username ব্যবহার করলে Meta নম্বরের বদলে আলাদা ID দেয় */
    private static function store(int $bid, array $m, string $who, array $names, string $dir): int
    {
        $mid = mb_substr((string) ($m['id'] ?? ''), 0, 191);
        $type = (string) ($m['type'] ?? '');
        $who = mb_substr($who, 0, 80);
        if ($mid === '' || $who === '' || $type === 'reaction' || DB::value('SELECT id FROM wa_messages WHERE business_id = ? AND mid = ?', [$bid, $mid])) {
            return 0; // Meta একই মেসেজ আবার পাঠাতে পারে
        }
        $o = is_array($m[$type] ?? null) ? $m[$type] : [];
        $text = match ($type) {
            'text' => (string) ($o['body'] ?? ''),
            'button' => (string) ($o['text'] ?? ''),
            'interactive' => (string) ($o['button_reply']['title'] ?? $o['list_reply']['title'] ?? ''),
            'document' => trim((string) ($o['filename'] ?? '') . "\n" . (string) ($o['caption'] ?? '')),
            'location' => trim((string) ($o['name'] ?? '') . ' ' . (string) ($o['address'] ?? '') . "\nhttps://maps.google.com/?q=" . (float) ($o['latitude'] ?? 0) . ',' . (float) ($o['longitude'] ?? 0)),
            'contacts' => implode("\n", array_map(fn($c) => trim((string) ($c['name']['formatted_name'] ?? '') . ' ' . (string) ($c['phones'][0]['phone'] ?? '')), array_slice(array_is_list($o) ? $o : [], 0, 5))),
            default => (string) ($o['caption'] ?? ''),
        };
        $kind = in_array($type, ['text', 'button', 'interactive'], true) ? 'text' : (isset(self::TYPE_LABELS[$type]) ? $type : 'other');
        $at = is_numeric($m['timestamp'] ?? null) ? date('Y-m-d H:i:s', min(time(), (int) $m['timestamp'])) : now();
        $chat = self::chat($bid, $who, $names[$who] ?? '');
        try {
            self::add($bid, $chat, ['mid' => $mid, 'direction' => $dir, 'type' => $kind, 'text' => mb_substr(trim($text), 0, 4096), 'media_id' => isset($o['id']) && $kind !== 'text' ? mb_substr((string) $o['id'], 0, 100) : null, 'mime' => isset($o['mime_type']) ? mb_substr((string) $o['mime_type'], 0, 100) : null, 'status' => $dir === 'in' ? 'received' : 'sent', 'created_at' => $at]);
        } catch (\PDOException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return 0;
            }
            throw $e;
        }
        return 1;
    }

    private static function chat(int $bid, string $who, string $name): array
    {
        $find = fn() => DB::one('SELECT * FROM wa_chats WHERE business_id = ? AND contact = ?', [$bid, $who]);
        $c = $find();
        if (!$c) {
            try {
                DB::insert('wa_chats', ['business_id' => $bid, 'contact' => $who, 'phone' => ctype_digit($who) ? (Phone::normalize($who) ?? null) : null, 'name' => mb_substr($name, 0, 120) ?: null, 'unread' => 0, 'created_at' => now()]);
            } catch (\PDOException $e) {
                if (!str_starts_with((string) $e->getCode(), '23')) {
                    throw $e;
                }
            }
            return $find();
        }
        if ($name !== '' && $name !== $c['name']) {
            DB::update('wa_chats', ['name' => mb_substr($name, 0, 120)], ['id' => $c['id']]);
        }
        return $c;
    }

    private static function add(int $bid, array $chat, array $row): int
    {
        $id = DB::insert('wa_messages', $row + ['business_id' => $bid, 'chat_id' => $chat['id']]);
        $in = $row['direction'] === 'in';
        $short = mb_substr(preg_replace('/\s+/u', ' ', (string) $row['text']) ?? '', 0, 200);
        DB::run(
            'UPDATE wa_chats SET last_text = ?, last_type = ?, last_dir = ?, last_at = ?' . ($in ? ', last_in_at = ?, unread = unread + 1' : ', unread = 0') . ' WHERE id = ?',
            array_merge([$short, $row['type'], $row['direction'], $row['created_at']], $in ? [$row['created_at']] : [], [$chat['id']])
        );
        return $id;
    }

    private static function status(int $bid, array $s): void
    {
        $rank = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
        $new = (string) ($s['status'] ?? '');
        $m = isset($rank[$new]) ? DB::one("SELECT id, status FROM wa_messages WHERE business_id = ? AND mid = ? AND direction = 'out'", [$bid, (string) ($s['id'] ?? '')]) : null;
        // খবর উল্টো ক্রমে আসতে পারে: পড়া হয়ে গেলে আর "পৌঁছেছে"-তে ফেরে না
        if ($m && $rank[$new] > ($rank[$m['status']] ?? 0)) {
            DB::update('wa_messages', ['status' => $new, 'error' => $new === 'failed' ? self::explain(['status' => 400, 'json' => ['error' => (array) ($s['errors'][0] ?? [])]]) : null], ['id' => $m['id']]);
        }
    }

    // ---------------------------------------------------------------- পাঠানো

    public static function sendText(int $bid, array $chat, string $text, ?int $userId): int
    {
        return self::send($bid, $chat, 'text', ['text' => ['body' => $text, 'preview_url' => true]], $text, null, null, $userId);
    }

    /** @param array{tmp_name:string,name:string,size:int,error:int} $file */
    public static function sendImage(int $bid, array $chat, array $file, string $caption, ?int $userId): int
    {
        if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_file((string) $file['tmp_name']) || $file['size'] > 4 * 1024 * 1024) {
            throw new \InvalidArgumentException('ছবি ৪ MB-র কম হতে হবে');
        }
        $mime = (string) ((new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '');
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw new \InvalidArgumentException('শুধু JPG বা PNG ছবি পাঠানো যায়');
        }
        self::assertWindow($chat);
        $b = 'dnj' . random_token(12);
        $body = "--$b\r\nContent-Disposition: form-data; name=\"messaging_product\"\r\n\r\nwhatsapp\r\n--$b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"photo." . ($mime === 'image/png' ? 'png' : 'jpg') . "\"\r\nContent-Type: $mime\r\n\r\n" . file_get_contents($file['tmp_name']) . "\r\n--$b--\r\n";
        $r = self::api($bid, 'POST', '/' . Settings::get($bid, 'wa_phone_id', '') . '/media', $body, ['Content-Type' => 'multipart/form-data; boundary=' . $b], 25);
        $id = (string) ($r['json']['id'] ?? '');
        if ($id === '') {
            throw new \RuntimeException(self::explain($r));
        }
        return self::send($bid, $chat, 'image', ['image' => ['id' => $id] + ($caption !== '' ? ['caption' => mb_substr($caption, 0, 1024)] : [])], $caption, $id, $mime, $userId);
    }

    private static function assertWindow(array $chat): void
    {
        if (!self::canReply($chat)) {
            throw new \InvalidArgumentException('গ্রাহকের শেষ মেসেজের ২৪ ঘণ্টা পেরিয়ে গেছে, তাই WhatsApp এখান থেকে লেখা পাঠাতে দেয় না। গ্রাহক আবার লিখলে পারবেন');
        }
    }

    private static function send(int $bid, array $chat, string $type, array $content, string $text, ?string $mediaId, ?string $mime, ?int $userId): int
    {
        self::assertWindow($chat);
        $to = ctype_digit((string) $chat['contact']) ? ['to' => $chat['contact']] : ['recipient' => $chat['contact']];
        $r = self::api($bid, 'POST', '/' . Settings::get($bid, 'wa_phone_id', '') . '/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'type' => $type] + $to + $content);
        $mid = (string) ($r['json']['messages'][0]['id'] ?? '');
        if ($mid === '') {
            throw new \RuntimeException(self::explain($r));
        }
        return self::add($bid, $chat, ['mid' => mb_substr($mid, 0, 191), 'direction' => 'out', 'type' => $type, 'text' => $text, 'media_id' => $mediaId, 'mime' => $mime, 'status' => 'sent', 'user_id' => $userId, 'created_at' => now()]);
    }

    /** চ্যাট খুললে: আমাদের কাছে পড়া, আর গ্রাহকের কাছে নীল টিক */
    public static function markRead(int $bid, array $chat): void
    {
        if ((int) $chat['unread'] === 0) {
            return;
        }
        DB::update('wa_chats', ['unread' => 0], ['id' => $chat['id']]);
        $mid = DB::value("SELECT mid FROM wa_messages WHERE chat_id = ? AND direction = 'in' ORDER BY id DESC LIMIT 1", [$chat['id']]);
        if ($mid) {
            self::api($bid, 'POST', '/' . Settings::get($bid, 'wa_phone_id', '') . '/messages', ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $mid], [], 4);
        }
    }

    /** ছবি, ভয়েস বা ফাইল Meta থেকে আনা। @return array{body:string,mime:string}|null */
    public static function media(int $bid, string $mediaId): ?array
    {
        $r = self::api($bid, 'GET', '/' . rawurlencode($mediaId));
        $url = (string) ($r['json']['url'] ?? '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        // টোকেনসহ ডাকি, তাই শুধু Meta-র নিজের ঠিকানায়; বড় ফাইল সার্ভার দিয়ে পাঠানো যায় না
        if (!str_starts_with($url, 'https://') || !preg_match('/(^|\.)(fbsbx|facebook|fbcdn|whatsapp)\.(com|net)$/', $host) || (int) ($r['json']['file_size'] ?? 0) > 4 * 1024 * 1024) {
            return null;
        }
        $f = HttpClient::request('GET', $url, ['Authorization' => 'Bearer ' . Settings::get($bid, 'wa_token', ''), 'User-Agent' => 'DNJ-IT-eCom'], null, 25);
        return $f['status'] === 200 && $f['body'] !== '' ? ['body' => $f['body'], 'mime' => strtolower(trim(strtok((string) ($r['json']['mime_type'] ?? ''), ';') ?: ''))] : null;
    }

    // ---------------------------------------------------------------- সংযোগ

    public static function api(int $bid, string $method, string $path, mixed $body = null, array $headers = [], int $timeout = 12, ?string $token = null): array
    {
        return HttpClient::request($method, self::GRAPH . $path, ['Authorization' => 'Bearer ' . ($token ?? (string) Settings::get($bid, 'wa_token', ''))] + $headers, $body, $timeout);
    }

    /** @return list<array{id:string,number:string,name:string,live:bool}> */
    public static function numbers(int $bid, string $waba, string $token): array
    {
        $r = self::api($bid, 'GET', '/' . rawurlencode($waba) . '/phone_numbers?fields=id,display_phone_number,verified_name,status,platform_type', null, [], 12, $token);
        if ($r['status'] !== 200) {
            throw new \RuntimeException(self::explain($r));
        }
        return array_values(array_map(fn($p) => ['id' => (string) $p['id'], 'number' => (string) ($p['display_phone_number'] ?? ''), 'name' => (string) ($p['verified_name'] ?? ''), 'live' => ($p['platform_type'] ?? '') === 'CLOUD_API'], array_filter((array) ($r['json']['data'] ?? []), fn($p) => !empty($p['id']))));
    }

    /** নম্বর চালু করা (৬ সংখ্যার PIN দোকানদার নিজে ঠিক করেন, আমরা জমা রাখি না) */
    public static function register(int $bid, string $phoneId, string $pin, string $token): void
    {
        $r = self::api($bid, 'POST', '/' . rawurlencode($phoneId) . '/register', ['messaging_product' => 'whatsapp', 'pin' => $pin], [], 25, $token);
        if (($r['json']['success'] ?? false) !== true) {
            throw new \RuntimeException(self::explain($r));
        }
    }

    /** মেসেজ আমাদের ঠিকানায় আনা: আগে অ্যাপকে যুক্ত, তারপর এই দোকানের নিজের ঠিকানা (এক অ্যাপে কয়েকটা দোকান চলে) */
    public static function subscribe(int $bid, string $waba, string $token): void
    {
        $path = '/' . rawurlencode($waba) . '/subscribed_apps';
        $hook = url('webhook/whatsapp/' . DB::value('SELECT webhook_token FROM businesses WHERE id = ?', [$bid]));
        foreach ([[], ['override_callback_uri' => $hook, 'verify_token' => Messenger::verifyToken($bid)]] as $body) {
            $r = self::api($bid, 'POST', $path, $body ?: null, [], 20, $token);
            if (($r['json']['success'] ?? false) !== true) {
                throw new \RuntimeException(self::explain($r));
            }
        }
    }

    public static function explain(array $r): string
    {
        $err = (array) ($r['json']['error'] ?? []);
        $code = (int) ($err['code'] ?? 0);
        $msg = (string) ($err['error_data']['details'] ?? $err['message'] ?? $err['title'] ?? '');
        $bn = match (true) {
            $r['status'] === 0 => 'Meta-র সাথে যোগাযোগ হয়নি, আবার চেষ্টা করুন',
            $code === 190 => 'টোকেনের মেয়াদ শেষ বা টোকেন ঠিক নেই',
            in_array($code, [10, 200, 294], true) => 'টোকেনে WhatsApp-এর অনুমতি নেই',
            $code === 131047 => '২৪ ঘণ্টা পেরিয়ে গেছে, এখন লেখা পাঠানো যায় না',
            $code === 131026 => 'এই নম্বরে WhatsApp মেসেজ পৌঁছানো যায়নি',
            $code === 131030 => 'টেস্ট নম্বর থেকে শুধু অনুমোদিত নম্বরে পাঠানো যায়',
            in_array($code, [131031, 368], true) => 'Meta এই WhatsApp অ্যাকাউন্ট আটকে রেখেছে',
            $code === 131042 => 'WhatsApp অ্যাকাউন্টে পেমেন্ট কার্ড যোগ করতে হবে',
            in_array($code, [130429, 131056, 131048, 80007, 4], true) => 'খুব দ্রুত পাঠানো হচ্ছে, একটু পরে আবার দিন',
            $code === 133005 => 'PIN মেলেনি',
            $code === 133010 => 'নম্বরটা এখনো চালু হয়নি, PIN দিয়ে চালু করুন',
            default => 'Meta জানিয়েছে',
        };
        return mb_substr($bn . ($msg !== '' ? ' (' . $msg . ')' : ''), 0, 250);
    }

    public static function preview(array $chat): string
    {
        $t = (string) $chat['last_text'];
        return $t !== '' ? $t : (self::TYPE_LABELS[$chat['last_type']] ?? '');
    }
}
