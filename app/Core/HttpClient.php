<?php
declare(strict_types=1);

namespace App\Core;

/**
 * বাইরের API কল করার জন্য ছোট curl ক্লায়েন্ট।
 * টেস্টে আসল নেটওয়ার্ক ছাড়াই চালানোর জন্য HttpClient::fake() দিয়ে নকল উত্তর বসানো যায়।
 */
class HttpClient
{
    /** @var null|callable(string,string,array,mixed):array */
    private static $fake = null;
    /** @var array<int,array{method:string,url:string,headers:array,body:mixed}> */
    public static array $sent = [];

    public static function fake(?callable $handler): void
    {
        self::$fake = $handler;
        self::$sent = [];
    }

    /**
     * @return array{status:int,body:string,json:?array,error:?string}
     */
    public static function request(string $method, string $url, array $headers = [], mixed $body = null, int $timeout = 30): array
    {
        self::$sent[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        if (self::$fake !== null) {
            $r = (self::$fake)($method, $url, $headers, $body);
            $r += ['status' => 200, 'body' => '', 'error' => null];
            if (!isset($r['json'])) {
                $r['json'] = is_array($d = json_decode((string) $r['body'], true)) ? $d : null;
            }
            return $r;
        }

        $ch = curl_init($url);
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = "$k: $v";
        }
        if (is_array($body)) {
            $body = json_encode($body, JSON_UNESCAPED_UNICODE);
            $h[] = 'Content-Type: application/json';
        }
        $h[] = 'Accept: application/json';
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $h,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($body !== null && strtoupper($method) !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $resp = curl_exec($ch);
        $err = $resp === false ? curl_error($ch) : null;
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $text = $resp === false ? '' : (string) $resp;
        $json = json_decode($text, true);
        return ['status' => $status, 'body' => $text, 'json' => is_array($json) ? $json : null, 'error' => $err];
    }
}
