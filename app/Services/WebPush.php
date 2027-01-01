<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\HttpClient;

/**
 * ব্রাউজারের Web Push: বার্তা এনক্রিপশন (RFC 8291, aes128gcm) আর VAPID সই (RFC 8292)।
 * কোনো বাইরের অ্যাকাউন্ট লাগে না। প্ল্যাটফর্মের একটাই চাবি, প্রথম দরকারে নিজে তৈরি হয়ে এনক্রিপ্ট অবস্থায় থাকে।
 */
final class WebPush
{
    /** চাবি কোনো দোকানের নয়, পুরো প্ল্যাটফর্মের */
    private const PLATFORM = 0;
    /** ব্রাউজারগুলোর নিজস্ব সার্ভার। ঠিকানা ব্রাউজার থেকে আসে, তাই এর বাইরে কোথাও কিছু পাঠানো হয় না। */
    private const HOSTS = '/^(fcm\.googleapis\.com|android\.googleapis\.com|[a-z0-9.-]+\.push\.services\.mozilla\.com|[a-z0-9.-]+\.push\.apple\.com|[a-z0-9.-]+\.notify\.windows\.com)$/';
    private const SPKI = "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x03\x42\x00";

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), false);
    }

    public static function validEndpoint(string $url): bool
    {
        $p = parse_url($url);
        return is_array($p) && ($p['scheme'] ?? '') === 'https' && !isset($p['port']) && !isset($p['user'])
            && strlen($url) <= 1000 && preg_match(self::HOSTS, strtolower($p['host'] ?? '')) === 1;
    }

    private static function newKey(): \OpenSSLAsymmetricKey
    {
        return openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'private_key_bits' => 2048, 'config' => BASE_PATH . '/app/Data/openssl.cnf'])
            ?: throw new \RuntimeException('নোটিফিকেশনের চাবি বানানো যায়নি: ' . openssl_error_string());
    }

    private static function raw(\OpenSSLAsymmetricKey $k): string
    {
        $ec = openssl_pkey_get_details($k)['ec'];
        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    private static function vapid(): \OpenSSLAsymmetricKey
    {
        $pem = Settings::get(self::PLATFORM, 'push_vapid_key');
        if (!$pem) {
            openssl_pkey_export(self::newKey(), $pem, null, ['config' => BASE_PATH . '/app/Data/openssl.cnf']);
            try {
                Settings::set(self::PLATFORM, 'push_vapid_key', $pem);
            } catch (\PDOException $e) {
                if (!str_starts_with((string) $e->getCode(), '23')) {
                    throw $e;
                }
            }
            Settings::flush(); // একসাথে দুজন হলে যেটা আগে বসেছে সেটাই
            $pem = (string) Settings::get(self::PLATFORM, 'push_vapid_key');
        }
        return openssl_pkey_get_private($pem) ?: throw new \RuntimeException('নোটিফিকেশনের চাবি পড়া যায়নি');
    }

    public static function publicKey(): string
    {
        return self::b64(self::raw(self::vapid()));
    }

    /** @return string এনক্রিপ্ট করা পুরো বডি */
    public static function encrypt(string $plain, string $p256dh, string $auth): string
    {
        $ua = self::unb64($p256dh);
        $secret = self::unb64($auth);
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(self::SPKI . $ua), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $peer = strlen($ua) === 65 && strlen($secret) === 16 ? openssl_pkey_get_public($pem) : false;
        if (!$peer) {
            throw new \InvalidArgumentException('ফোনের চাবি ঠিক নেই');
        }
        $me = self::newKey();
        $mine = self::raw($me);
        $shared = str_pad((string) openssl_pkey_derive($peer, $me), 32, "\0", STR_PAD_LEFT);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $ua . $mine, $secret);
        $salt = random_bytes(16);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $tag = '';
        $ct = openssl_encrypt($plain . "\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        return $salt . pack('N', 4096) . chr(65) . $mine . $ct . $tag;
    }

    private static function jwt(string $aud): string
    {
        $head = self::b64('{"typ":"JWT","alg":"ES256"}') . '.' . self::b64((string) json_encode(['aud' => $aud, 'exp' => time() + 43200, 'sub' => url('/')], JSON_UNESCAPED_SLASHES));
        openssl_sign($head, $der, self::vapid(), OPENSSL_ALGO_SHA256);
        // DER (SEQUENCE r, s) → ৬৪ বাইট
        $rl = ord($der[3]);
        $r = substr($der, 4, $rl);
        $s = substr($der, 6 + $rl, ord($der[5 + $rl]));
        $fix = fn(string $x) => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);
        return $head . '.' . self::b64($fix($r) . $fix($s));
    }

    /** @return array{ok:bool,gone:bool,error:?string} gone = ফোন থেকে বন্ধ করা বা অ্যাপ মুছে ফেলা */
    public static function send(array $device, array $message): array
    {
        $url = (string) $device['endpoint'];
        if (!self::validEndpoint($url)) {
            return ['ok' => false, 'gone' => true, 'error' => 'endpoint'];
        }
        $p = parse_url($url);
        $r = HttpClient::request('POST', $url, [
            'Authorization' => 'vapid t=' . self::jwt('https://' . $p['host']) . ', k=' . self::publicKey(),
            'Content-Encoding' => 'aes128gcm', 'Content-Type' => 'application/octet-stream', 'TTL' => '43200', 'Urgency' => 'high',
        ], self::encrypt((string) json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) $device['p256dh'], (string) $device['auth']), 8);
        $ok = $r['status'] >= 200 && $r['status'] < 300;
        return ['ok' => $ok, 'gone' => in_array($r['status'], [404, 410], true), 'error' => $ok ? null : ($r['error'] ?? 'HTTP ' . $r['status'])];
    }
}
