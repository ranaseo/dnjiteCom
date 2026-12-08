<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\HttpClient;

/**
 * ছবি আপলোড। Vercel-এ: Vercel Blob (BLOB_READ_WRITE_TOKEN)। লোকালে: public/uploads।
 * শুধু ছবি (JPG/PNG/WebP/GIF), সর্বোচ্চ ৪ MB — ফাইলের আসল ধরন দেখে যাচাই, নাম দেখে নয়।
 */
final class Storage
{
    public const MAX_BYTES = 4 * 1024 * 1024;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /** @param array{tmp_name:string,name:string,size:int,error:int} $file */
    public static function uploadImage(array $file, int $businessId, string $folder = 'images'): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string) $file['tmp_name'])) {
            throw new \InvalidArgumentException('ছবি আপলোড হয়নি, আবার চেষ্টা করুন');
        }
        $size = (int) filesize($file['tmp_name']);
        if ($size > self::MAX_BYTES) {
            throw new \InvalidArgumentException('ছবি ৪ MB-এর বেশি — ছোট করে দিন');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::TYPES[$mime])) {
            throw new \InvalidArgumentException('শুধু JPG, PNG, WebP বা GIF ছবি দেওয়া যাবে');
        }
        $base = StoreService::slugify(pathinfo((string) $file['name'], PATHINFO_FILENAME), 'image');
        $base = preg_replace('/[^a-z0-9-]/', '', $base) ?: 'image';
        $path = sprintf('b%d/%s/%s.%s', $businessId, $folder, substr($base, 0, 40), self::TYPES[$mime]);
        $data = (string) file_get_contents($file['tmp_name']);
        return self::put($path, $data, $mime);
    }

    public static function put(string $path, string $data, string $mime): string
    {
        $token = (string) env('BLOB_READ_WRITE_TOKEN', '');
        if ($token !== '') {
            // @vercel/blob-এর put()-এর মতোই HTTP কল (SDK v2, API version 13)
            $storeId = explode('_', $token)[3] ?? '';
            $r = HttpClient::request('PUT', 'https://vercel.com/api/blob/?pathname=' . rawurlencode($path), [
                'authorization' => 'Bearer ' . $token,
                'x-api-version' => '13',
                'x-vercel-blob-store-id' => $storeId,
                'x-vercel-blob-access' => 'public',
                'x-add-random-suffix' => '1',
                'x-content-type' => $mime,
                'x-content-length' => (string) strlen($data),
                'x-cache-control-max-age' => '31536000',
            ], $data, 30);
            $url = (string) ($r['json']['url'] ?? '');
            if ($r['status'] !== 200 || !str_starts_with($url, 'https://')) {
                throw new \RuntimeException('ছবি রাখা গেল না (' . ($r['json']['error']['message'] ?? $r['error'] ?? ('HTTP ' . $r['status'])) . ')');
            }
            return $url;
        }
        if (getenv('VERCEL')) {
            throw new \RuntimeException('ছবি রাখার জায়গা (Vercel Blob) সেট করা নেই');
        }
        $dir = BASE_PATH . '/public/uploads/' . dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('আপলোড ফোল্ডার তৈরি করা গেল না');
        }
        $name = pathinfo($path, PATHINFO_FILENAME) . '-' . bin2hex(random_bytes(4)) . '.' . pathinfo($path, PATHINFO_EXTENSION);
        file_put_contents($dir . '/' . $name, $data);
        return url('uploads/' . dirname($path) . '/' . $name);
    }
}
