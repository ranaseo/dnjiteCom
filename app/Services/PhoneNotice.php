<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * নতুন অর্ডার এলে দোকানের লোকদের ফোনে নোটিফিকেশন, অ্যাপ বন্ধ থাকলেও।
 * প্রতিটা ফোন একজন ব্যবহারকারীর; তিনি যে যে দোকানে আছেন সব দোকানের অর্ডার পান।
 * দোকান থেকে বাদ পড়লে পাঠানোর সময়ই বাদ যায়, আলাদা করে ফোন মুছতে হয় না।
 */
final class PhoneNotice
{
    private const MAX_DEVICES = 10;

    public static function registerHandler(): void
    {
        Outbox::register('push', fn(array $p, int $bid) => self::deliver($bid, (int) $p['order']));
    }

    public static function subscribe(int $userId, string $endpoint, string $p256dh, string $auth, string $agent, string $lang): int
    {
        if (!WebPush::validEndpoint($endpoint) || strlen(WebPush::unb64($p256dh)) !== 65 || strlen(WebPush::unb64($auth)) !== 16) {
            throw new \InvalidArgumentException('এই ব্রাউজারে নোটিফিকেশন চালু করা গেল না');
        }
        $hash = hash('sha256', $endpoint);
        $row = ['user_id' => $userId, 'endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth, 'agent' => mb_substr($agent, 0, 200), 'lang' => $lang === 'en' ? 'en' : 'bn', 'seen_at' => now()];
        $find = fn() => DB::value('SELECT id FROM push_devices WHERE hash = ?', [$hash]);
        if (!$find()) {
            try {
                DB::insert('push_devices', $row + ['hash' => $hash, 'created_at' => now()]);
            } catch (\PDOException $e) {
                if (!str_starts_with((string) $e->getCode(), '23')) {
                    throw $e;
                }
            }
        }
        $id = (int) $find();
        DB::update('push_devices', $row, ['id' => $id]); // একই ফোনে অন্য কেউ লগইন করলে ফোনটা তার
        foreach (array_slice(DB::all('SELECT id FROM push_devices WHERE user_id = ? ORDER BY seen_at DESC, id DESC', [$userId]), self::MAX_DEVICES) as $old) {
            DB::delete('push_devices', ['id' => $old['id']]);
        }
        $_SESSION['push_device'] = $id;
        return $id;
    }

    public static function unsubscribe(int $userId, string $endpoint): void
    {
        DB::run('DELETE FROM push_devices WHERE hash = ? AND user_id = ?', [hash('sha256', $endpoint), $userId]);
        unset($_SESSION['push_device']);
    }

    /** লগআউট করলে ওই ফোনে আর অর্ডারের খবর যাবে না */
    public static function onLogout(): void
    {
        if (!empty($_SESSION['push_device']) && !empty($_SESSION['user_id'])) {
            DB::run('DELETE FROM push_devices WHERE id = ? AND user_id = ?', [(int) $_SESSION['push_device'], (int) $_SESSION['user_id']]);
        }
    }

    /** @return list<array<string,mixed>> যে অর্ডার নিজে তুলেছেন তার খবর নিজের ফোনে যায় না */
    private static function devices(int $bid, ?int $except): array
    {
        $rows = DB::all('SELECT d.*, bu.role FROM push_devices d JOIN business_user bu ON bu.user_id = d.user_id WHERE bu.business_id = ? ORDER BY d.id', [$bid]);
        return array_values(array_filter($rows, fn($d) => (int) $d['user_id'] !== (int) $except && $d['role'] !== 'reviewer' && Permissions::allows((string) $d['role'], 'orders.view', $bid)));
    }

    public static function onOrder(array $order): void
    {
        $bid = (int) $order['business_id'];
        if (self::devices($bid, (int) $order['created_by'])) {
            Outbox::push($bid, 'push', ['order' => (int) $order['id']], "order:{$order['id']}:push");
        }
    }

    public static function message(array $order, string $shop, string $lang): array
    {
        $items = DB::all('SELECT name, qty FROM order_items WHERE order_id = ? ORDER BY id LIMIT 3', [$order['id']]);
        // bn() এখনকার ব্যবহারকারীর ভাষা ধরে, এখানে দরকার যার ফোন তার ভাষা
        $num = fn($n) => $lang === 'en' ? (string) $n : strtr((string) $n, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']);
        $line = implode(', ', array_map(fn($i) => mb_substr((string) $i['name'], 0, 40) . ' × ' . $num((int) $i['qty']), $items));
        return [
            'title' => ($lang === 'en' ? 'New order' : 'নতুন অর্ডার') . ' ৳' . $num(number_format((float) $order['total'])) . ' · ' . $shop,
            'body' => $order['recipient_name'] . ($line !== '' ? "\n" . $line : ''),
            'url' => '/notice/order/' . $order['id'], 'tag' => 'order-' . $order['id'],
        ];
    }

    /** @return array{ok:bool,error:?string,permanent?:bool} */
    private static function deliver(int $bid, int $orderId): array
    {
        $order = DB::one('SELECT * FROM orders WHERE id = ? AND business_id = ?', [$orderId, $bid]);
        // অনেকক্ষণ আটকে থাকা পুরোনো খবর পাঠিয়ে লাভ নেই
        if (!$order || strtotime((string) $order['created_at']) < time() - 43200) {
            return ['ok' => false, 'error' => 'পুরোনো', 'permanent' => true];
        }
        $shop = (string) DB::value('SELECT name FROM businesses WHERE id = ?', [$bid]);
        $sent = 0;
        $error = null;
        foreach (self::devices($bid, (int) $order['created_by']) as $d) {
            $r = self::to($d, self::message($order, $shop, (string) $d['lang']));
            $sent += $r['ok'] ? 1 : 0;
            $error = $r['ok'] || $r['gone'] ? $error : $r['error'];
        }
        // একটা ফোনেও পৌঁছালে আবার পাঠানো হয় না, নইলে অন্যরা একই খবর দুবার পেত
        return ['ok' => $sent > 0 || $error === null, 'error' => $error];
    }

    /** @return array{ok:bool,gone:bool,error:?string} */
    public static function to(array $device, array $message): array
    {
        try {
            $r = WebPush::send($device, $message);
        } catch (\InvalidArgumentException $e) {
            $r = ['ok' => false, 'gone' => true, 'error' => $e->getMessage()];
        }
        if ($r['gone']) {
            DB::delete('push_devices', ['id' => $device['id']]);
        }
        return $r;
    }
}
