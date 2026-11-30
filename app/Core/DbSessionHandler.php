<?php
declare(strict_types=1);

namespace App\Core;

/**
 * সেশন ডেটাবেসে রাখা — Vercel-এর মতো সার্ভারলেস জায়গায় ফাইল-সেশন টেকে না,
 * প্রতিটা রিকোয়েস্ট আলাদা মেশিনে চলতে পারে।
 */
final class DbSessionHandler implements \SessionHandlerInterface
{
    public function __construct(private int $lifetime = 1209600)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $row = DB::one('SELECT data, last_activity FROM sessions WHERE id = ?', [$id]);
        if (!$row || (int) $row['last_activity'] < time() - $this->lifetime) {
            return '';
        }
        $data = base64_decode((string) $row['data'], true);
        return $data === false ? '' : $data;
    }

    public function write(string $id, string $data): bool
    {
        $encoded = base64_encode($data);
        $updated = DB::run('UPDATE sessions SET data = ?, last_activity = ? WHERE id = ?', [$encoded, time(), $id])->rowCount();
        if ($updated === 0) {
            try {
                DB::run('INSERT INTO sessions (id, data, last_activity) VALUES (?, ?, ?)', [$id, $encoded, time()]);
            } catch (\PDOException) {
                // একই মুহূর্তে অন্য রিকোয়েস্ট বানিয়ে ফেললে আপডেট করি
                DB::run('UPDATE sessions SET data = ?, last_activity = ? WHERE id = ?', [$encoded, time(), $id]);
            }
        }
        return true;
    }

    public function destroy(string $id): bool
    {
        DB::run('DELETE FROM sessions WHERE id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return DB::run('DELETE FROM sessions WHERE last_activity < ?', [time() - $this->lifetime])->rowCount();
    }
}
