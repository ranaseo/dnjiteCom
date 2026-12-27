<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * অটো কল: নতুন অর্ডারে গ্রাহককে কল যায়, ১ চাপলে কনফার্ম, ২ চাপলে বাতিল।
 * কল দেয় AwajDigital (https://awajdigital.com/api-docs/surveys/direct); অ্যাকাউন্ট আর খরচ দোকানদারের নিজের।
 * প্রতিটা কল auto_calls-এ একটা সারি: queued → calling → answered | no_answer | failed, অথবা skipped।
 */
final class AutoCall
{
    private const BASE = 'https://api.awajdigital.com/api';
    public const SLOTS = ['question', 'yes', 'no', 'invalid'];
    public const SCOPES = ['web' => 'শুধু ওয়েবসাইট আর ল্যান্ডিং পেজের অর্ডার', 'all' => 'সব নতুন অর্ডার'];
    public const DEFAULTS = ['autocall_scope' => 'web', 'autocall_delay' => '0', 'autocall_from' => '10:00', 'autocall_to' => '20:00', 'autocall_retry' => '1', 'autocall_gap' => '30', 'autocall_apply' => '1'];
    /** এক নম্বরে ২৪ ঘণ্টায় এর বেশি নিজে থেকে কল নয় — গ্রাহক যেন বিরক্ত না হন */
    private const MAX_PER_DAY = 4;

    public static function opt(int $bid, string $key): string
    {
        return (string) Settings::get($bid, $key, self::DEFAULTS[$key] ?? '');
    }

    /** কল দেওয়ার মতো সব বসানো আছে কি না (সুইচ আলাদা) */
    public static function ready(int $bid): bool
    {
        foreach (['awaj_api_token', 'autocall_sender', 'autocall_voice_question'] as $k) {
            if (Settings::get($bid, $k, '') === '') {
                return false;
            }
        }
        return true;
    }

    public static function enabled(int $bid): bool
    {
        return Settings::get($bid, 'autocall_on', '0') === '1' && self::ready($bid);
    }

    /** গ্রাহক যা শুনবেন — রেকর্ড করার সময় পড়ার জন্য */
    public static function script(string $slot, string $shop): string
    {
        return [
            'question' => 'আসসালামু আলাইকুম। ' . $shop . ' থেকে বলছি। আপনার একটা অর্ডার পেয়েছি। অর্ডারটা কনফার্ম করতে এক চাপুন, বাতিল করতে দুই চাপুন।',
            'yes' => 'ধন্যবাদ। আপনার অর্ডার কনফার্ম হয়েছে। খুব তাড়াতাড়ি পণ্য পাঠিয়ে দিচ্ছি।',
            'no' => 'ঠিক আছে, আপনার অর্ডার বাতিল করা হলো। ধন্যবাদ।',
            'invalid' => 'বোতামটা ঠিক হয়নি। কনফার্ম করতে এক, বাতিল করতে দুই চাপুন।',
        ][$slot];
    }

    // ---------------------------------------------------------------- সারি

    public static function onOrderCreated(array $order): void
    {
        $bid = (int) $order['business_id'];
        if ($order['status'] !== 'new' || !self::enabled($bid)) {
            return;
        }
        if (self::opt($bid, 'autocall_scope') === 'web' && !in_array($order['source'], ['website', 'woocommerce'], true)) {
            return;
        }
        // ওয়েবসাইট থেকে দেরিতে আসা পুরোনো অর্ডারে কল নয়
        if (strtotime((string) $order['created_at']) < time() - 86400) {
            return;
        }
        self::queue($order, 'auto', 1, time() + 60 * (int) self::opt($bid, 'autocall_delay'));
    }

    private static function queue(array $order, string $kind, int $attempt, int $at): int
    {
        $bid = (int) $order['business_id'];
        return DB::insert('auto_calls', [
            'business_id' => $bid, 'order_id' => $order['id'], 'phone' => $order['recipient_phone'], 'kind' => $kind, 'attempt' => $attempt,
            'status' => 'queued', 'request_id' => random_token(18), 'created_at' => now(),
            'due_at' => date('Y-m-d H:i:s', $kind === 'auto' ? self::slot($bid, $at) : $at),
        ]);
    }

    /** কলের সময়ের বাইরে পড়লে পরের খোলা সময়ে */
    public static function slot(int $bid, int $ts): int
    {
        $from = strtotime(date('Y-m-d', $ts) . ' ' . self::opt($bid, 'autocall_from'));
        $to = strtotime(date('Y-m-d', $ts) . ' ' . self::opt($bid, 'autocall_to'));
        return $ts < $from ? $from : ($ts >= $to ? strtotime('+1 day', $from) : $ts);
    }

    /** হাতে চাপা কল (অর্ডারের পাতা) বা টেস্ট কল: সাথে সাথে যায়, সমস্যা হলে জানায় */
    public static function callNow(int $bid, string $phone, ?array $order = null): void
    {
        if (!self::ready($bid)) {
            throw new \InvalidArgumentException('আগে অটো কলের অ্যাকাউন্ট, নম্বর আর প্রথম কণ্ঠ বসান');
        }
        if (DB::value("SELECT id FROM auto_calls WHERE business_id = ? AND phone = ? AND status = 'calling' AND called_at > ?", [$bid, $phone, date('Y-m-d H:i:s', time() - 120)])) {
            throw new \InvalidArgumentException('এই নম্বরে এখনই একটা কল চলছে, একটু পরে আবার দিন');
        }
        if ($order) {
            // অপেক্ষায় থাকা নিজে-থেকে কলটা আর লাগবে না
            DB::run("UPDATE auto_calls SET status = 'skipped', error = 'হাতে কল দেওয়া হয়েছে' WHERE order_id = ? AND status = 'queued'", [$order['id']]);
        }
        $id = self::queue($order ?? ['id' => null, 'business_id' => $bid, 'recipient_phone' => $phone], $order ? 'manual' : 'test', 1, time());
        self::place($id, true);
        $c = DB::one('SELECT * FROM auto_calls WHERE id = ?', [$id]);
        if ($c['status'] !== 'calling') {
            throw new \RuntimeException('কল যায়নি: ' . $c['error']);
        }
    }

    // ---------------------------------------------------------------- চালানো

    public static function hasWork(): bool
    {
        return (bool) DB::value(
            "SELECT id FROM auto_calls WHERE (status = 'queued' AND due_at <= ?) OR (status = 'calling' AND checked_at <= ?) LIMIT 1",
            [now(), date('Y-m-d H:i:s', time() - 180)]
        );
    }

    /** সময় হওয়া কল দেয়, আর যে কলের খবর আসেনি তার ফল জেনে নেয় */
    public static function run(float $budget = 4.0, int $limit = 3): int
    {
        $start = microtime(true);
        $n = 0;
        foreach (DB::all("SELECT id FROM auto_calls WHERE status = 'queued' AND due_at <= ? ORDER BY due_at LIMIT " . $limit, [now()]) as $r) {
            if (microtime(true) - $start > $budget) {
                return $n;
            }
            self::place((int) $r['id']);
            $n++;
        }
        foreach (DB::all("SELECT * FROM auto_calls WHERE status = 'calling' AND checked_at <= ? ORDER BY checked_at LIMIT " . $limit, [date('Y-m-d H:i:s', time() - 180)]) as $c) {
            if (microtime(true) - $start > $budget) {
                return $n;
            }
            DB::update('auto_calls', ['checked_at' => now()], ['id' => $c['id']]);
            self::check($c);
            $n++;
        }
        return $n;
    }

    private static function place(int $id, bool $now = false): void
    {
        // দুটো রিকোয়েস্ট যেন একই কল দুবার না দেয়: আগে দাবি করি
        if (DB::run("UPDATE auto_calls SET status = 'calling', called_at = ?, checked_at = ? WHERE id = ? AND status = 'queued'", [now(), now(), $id])->rowCount() !== 1) {
            return;
        }
        $c = DB::one('SELECT * FROM auto_calls WHERE id = ?', [$id]);
        $bid = (int) $c['business_id'];
        $set = fn(array $d) => DB::update('auto_calls', $d, ['id' => $id]);
        if ($c['kind'] === 'auto') {
            $status = DB::value('SELECT status FROM orders WHERE id = ?', [$c['order_id']]);
            if (!self::enabled($bid) || $status !== 'new') {
                $set(['status' => 'skipped', 'called_at' => null, 'error' => $status !== 'new' ? 'অর্ডার আগেই দেখা হয়ে গেছে' : 'অটো কল বন্ধ']);
                return;
            }
            if (($slot = self::slot($bid, time())) > time()) {
                $set(['status' => 'queued', 'called_at' => null, 'due_at' => date('Y-m-d H:i:s', $slot)]);
                return;
            }
            $today = (int) DB::value("SELECT COUNT(*) FROM auto_calls WHERE business_id = ? AND phone = ? AND kind = 'auto' AND id <> ? AND called_at > ?", [$bid, $c['phone'], $id, date('Y-m-d H:i:s', time() - 86400)]);
            if ($today >= self::MAX_PER_DAY) {
                $set(['status' => 'skipped', 'called_at' => null, 'error' => 'এই নম্বরে আজ অনেকবার কল গেছে']);
                return;
            }
        }
        $voice = fn(string $slot): array => ($v = (string) Settings::get($bid, 'autocall_voice_' . $slot, '')) !== '' ? [['type' => 'voice', 'name' => $v]] : [];
        $body = [
            'request_id' => $c['request_id'],
            'sender' => (string) Settings::get($bid, 'autocall_sender', ''),
            'phone_numbers' => [$c['phone']],
            'question_voices' => $voice('question'),
            'dtmf_options' => [['key' => '1', 'voices' => $voice('yes')], ['key' => '2', 'voices' => $voice('no')]],
            'metadata' => ['call' => (string) $id],
            'webhook_url' => url('webhook/autocall/' . DB::value('SELECT webhook_token FROM businesses WHERE id = ?', [$bid])),
        ];
        if ($voice('invalid')) {
            $body['invalid_voice'] = $voice('invalid')[0];
        }
        $r = self::api($bid, 'POST', '/v1/surveys/direct-order', $body);
        $ref = $r['json']['survey']['id'] ?? null;
        if ($r['status'] >= 200 && $r['status'] < 300 && $ref !== null) {
            $set(['provider_ref' => (string) $ref, 'error' => null]);
            return;
        }
        // সাময়িক সমস্যা: একই request_id দিয়ে আবার, তাই দুবার কল যায় না
        $tries = (int) $c['tries'] + 1;
        if (!$now && $tries < 3 && ($r['status'] === 0 || $r['status'] === 429 || $r['status'] >= 500)) {
            $set(['status' => 'queued', 'called_at' => null, 'tries' => $tries, 'error' => self::explain($r), 'due_at' => date('Y-m-d H:i:s', time() + 240)]);
            return;
        }
        $set(['status' => 'failed', 'finished_at' => now(), 'tries' => $tries, 'error' => self::explain($r)]);
    }

    /** AwajDigital-এর কাছ থেকে ফল জেনে নেয়। webhook-এর কথা বিশ্বাস করি না (ওতে সই নেই), সবসময় এখান থেকেই ফল নেওয়া হয়। */
    public static function check(array $c): void
    {
        $age = time() - strtotime((string) $c['called_at']);
        if ($c['provider_ref'] === null) {
            if ($age > 900) {
                self::finish($c, 'failed', [], 0, 'কলটা গেছে কি না জানা যায়নি');
            }
            return;
        }
        $r = self::api((int) $c['business_id'], 'GET', '/surveys/' . rawurlencode((string) $c['provider_ref']) . '/result');
        if ($r['status'] === 200 && ($r['json']['isComplete'] ?? false) === true) {
            foreach ((array) ($r['json']['numbers'] ?? []) as $n) {
                if (Phone::normalize((string) ($n['number'] ?? '')) === $c['phone']) {
                    $st = ['answered' => 'answered', 'not_answered' => 'no_answer'][$n['status'] ?? ''] ?? 'failed';
                    self::finish($c, $st, array_map('strval', (array) ($n['pressedKeys'] ?? [])), (int) ($n['duration'] ?? 0), $st === 'failed' ? 'কল লাগেনি' : null);
                    return;
                }
            }
        }
        if ($age > 3600) {
            self::finish($c, 'failed', [], 0, 'কলের ফল আসেনি');
        }
    }

    public static function onWebhook(int $bid, array $p): void
    {
        $ref = (string) (is_scalar($p['survey_id'] ?? null) ? $p['survey_id'] : '');
        $c = ctype_digit($ref) ? DB::one("SELECT * FROM auto_calls WHERE business_id = ? AND provider_ref = ? AND status = 'calling'", [$bid, $ref]) : null;
        if ($c) {
            self::check($c);
        }
    }

    private static function finish(array $c, string $status, array $keys, int $seconds, ?string $error): void
    {
        // শেষ চাপা ১ বা ২-ই গ্রাহকের সিদ্ধান্ত (আগে ভুল বোতাম চেপে থাকতে পারেন)
        $picks = array_values(array_filter($keys, fn($k) => $k === '1' || $k === '2'));
        $pressed = $status === 'answered' && $picks ? end($picks) : null;
        if (DB::run("UPDATE auto_calls SET status = ?, pressed = ?, duration = ?, error = ?, finished_at = ? WHERE id = ? AND status = 'calling'", [$status, $pressed, $seconds, $error, now(), $c['id']])->rowCount() !== 1) {
            return;
        }
        $bid = (int) $c['business_id'];
        $order = $c['order_id'] ? DB::one('SELECT * FROM orders WHERE id = ? AND business_id = ?', [$c['order_id'], $bid]) : null;
        if (!$order) {
            return;
        }
        if ($pressed !== null) {
            // অগ্রিম যাচাই বাকি থাকলে মানুষ দেখে কনফার্ম করবেন
            $wait = $pressed === '1' && $order['adv_status'] === 'pending';
            if (self::opt($bid, 'autocall_apply') === '1' && in_array($order['status'], ['new', 'hold'], true) && !$wait) {
                OrderService::changeStatus($order, $pressed === '1' ? 'confirmed' : 'cancelled', 'অটো কল: গ্রাহক ' . bn_always($pressed) . ' চেপেছেন');
            }
            return;
        }
        if ($status !== 'answered' && $c['kind'] === 'auto' && $order['status'] === 'new' && (int) $c['attempt'] <= (int) self::opt($bid, 'autocall_retry') && self::enabled($bid)) {
            self::queue($order, 'auto', (int) $c['attempt'] + 1, time() + 60 * (int) self::opt($bid, 'autocall_gap'));
        }
    }

    // ---------------------------------------------------------------- AwajDigital

    public static function api(int $bid, string $method, string $path, mixed $body = null, array $headers = [], ?string $token = null): array
    {
        return HttpClient::request($method, self::BASE . $path, ['Authorization' => 'Bearer ' . ($token ?? (string) Settings::get($bid, 'awaj_api_token', ''))] + $headers, $body, 8);
    }

    public static function explain(array $r): string
    {
        $msg = $r['json']['message'] ?? $r['json']['error'] ?? '';
        $msg = is_string($msg) ? $msg : '';
        return mb_substr(match (true) {
            $r['status'] === 0 => 'AwajDigital-এর সাথে যোগাযোগ হয়নি',
            $r['status'] === 401 => 'API টোকেন ঠিক নেই',
            $r['status'] === 402 => 'AwajDigital-এ ব্যালেন্স নেই, রিচার্জ করুন',
            $r['status'] === 403 => 'AwajDigital অনুমতি দেয়নি। Growth প্ল্যান আর কলের নম্বর চালু আছে কি না দেখুন',
            $r['status'] === 400 => 'কণ্ঠ বা নম্বরে সমস্যা। কণ্ঠটা অনুমোদন হয়েছে কি না দেখুন',
            default => 'AwajDigital: সমস্যা ' . $r['status'],
        } . ($msg !== '' ? ' (' . $msg . ')' : ''), 0, 250);
    }

    /** ব্যালেন্স, নম্বর আর কণ্ঠের তালিকা এনে জমা রাখে। @return array{ok:bool,error:?string} */
    public static function refresh(int $bid, ?string $token = null): array
    {
        $out = ['at' => time()];
        foreach (['balance' => '/balance', 'senders' => '/senders', 'voices' => '/voices'] as $k => $path) {
            $r = self::api($bid, 'GET', $path, null, [], $token);
            if ($r['status'] !== 200 || !isset($r['json'][$k])) {
                return ['ok' => false, 'error' => self::explain($r)];
            }
            $out[$k] = $r['json'][$k];
        }
        $out['senders'] = array_values(array_map(fn($s) => (string) $s['callingNumber'], array_filter((array) $out['senders'], fn($s) => ($s['status'] ?? '') === 'active' && !empty($s['callingNumber']))));
        $out['voices'] = array_values(array_map(fn($v) => ['name' => (string) $v['name'], 'status' => (string) ($v['status'] ?? '')], array_filter((array) $out['voices'], fn($v) => !empty($v['name']))));
        Settings::set($bid, 'autocall_account', json_encode($out, JSON_UNESCAPED_UNICODE));
        return ['ok' => true, 'error' => null];
    }

    /** @return array{at:int,balance:float,senders:list<string>,voices:list<array{name:string,status:string}>}|null */
    public static function account(int $bid): ?array
    {
        $a = json_decode((string) Settings::get($bid, 'autocall_account', ''), true);
        return is_array($a) && Settings::get($bid, 'awaj_api_token', '') !== '' ? $a : null;
    }

    public static function upload(int $bid, string $slot, array $file): void
    {
        if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) < 1000) {
            throw new \InvalidArgumentException('অডিও ফাইল পাওয়া যায়নি, আবার চেষ্টা করুন (সর্বোচ্চ ৪ MB)');
        }
        if ($file['size'] > 4 * 1024 * 1024) {
            throw new \InvalidArgumentException('অডিও ৪ MB-র কম হতে হবে');
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'webm', 'flac'], true)) {
            throw new \InvalidArgumentException('mp3, wav, ogg, m4a বা webm ফাইল দিন');
        }
        $name = 'dnj-' . $slot . '-' . date('ymd-His');
        $b = 'dnj' . random_token(12);
        $body = "--$b\r\nContent-Disposition: form-data; name=\"name\"\r\n\r\n$name\r\n--$b\r\nContent-Disposition: form-data; name=\"audio\"; filename=\"$name.$ext\"\r\nContent-Type: application/octet-stream\r\n\r\n" . file_get_contents($file['tmp_name']) . "\r\n--$b--\r\n";
        $r = self::api($bid, 'POST', '/voices/upload', $body, ['Content-Type' => 'multipart/form-data; boundary=' . $b]);
        if ($r['status'] < 200 || $r['status'] >= 300) {
            throw new \RuntimeException(self::explain($r));
        }
        Settings::set($bid, 'autocall_voice_' . $slot, $name);
        self::refresh($bid);
    }

    // ---------------------------------------------------------------- দেখানো

    /** @return array{0:string,1:string} লেখা আর রং */
    public static function describe(array $c): array
    {
        return match (true) {
            $c['status'] === 'queued' => ['কল হবে', 'bg-slate-100 text-slate-700'],
            $c['status'] === 'calling' => ['কল চলছে', 'bg-sky-100 text-sky-800'],
            $c['status'] === 'no_answer' => ['ধরেননি', 'bg-amber-100 text-amber-800'],
            $c['status'] === 'skipped' => ['কল দরকার হয়নি', 'bg-slate-100 text-slate-600'],
            $c['status'] === 'failed' => ['কল যায়নি', 'bg-rose-100 text-rose-800'],
            $c['pressed'] === '1' => ['১ চেপেছেন: কনফার্ম', 'bg-green-100 text-green-800'],
            $c['pressed'] === '2' => ['২ চেপেছেন: বাতিল', 'bg-rose-100 text-rose-800'],
            default => ['ধরেছেন, বোতাম চাপেননি', 'bg-amber-100 text-amber-800'],
        };
    }

    /** @param list<int> $ids @return array<int,array> প্রতি অর্ডারের শেষ কল */
    public static function latest(int $bid, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        foreach (DB::all("SELECT * FROM auto_calls WHERE business_id = ? AND order_id IN ($in) AND status <> 'skipped' ORDER BY id", array_merge([$bid], $ids)) as $c) {
            $out[(int) $c['order_id']] = $c;
        }
        return $out;
    }
}
