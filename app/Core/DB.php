<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * পাতলা PDO র‍্যাপার। সব কোয়েরি prepared statement দিয়ে চলে।
 * SQLite (ডেভেলপমেন্ট/ছোট দোকান) আর MySQL (প্রোডাকশন) দুটোই সাপোর্ট করে।
 */
final class DB
{
    private static ?PDO $pdo = null;
    private static string $driver = 'sqlite';

    public static function connect(?array $cfg = null): PDO
    {
        if (self::$pdo !== null && $cfg === null) {
            return self::$pdo;
        }
        $cfg ??= self::configFromEnv();
        self::$driver = $cfg['driver'];
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (self::$driver === 'mysql') {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'] ?: '3306', $cfg['database']);
            self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
            self::$pdo->exec("SET time_zone = '+06:00'");
        } elseif (self::$driver === 'pgsql') {
            $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $cfg['host'], $cfg['port'] ?: '5432', $cfg['database']);
            if (!empty($cfg['sslmode'])) {
                $dsn .= ';sslmode=' . $cfg['sslmode'];
            }
            // Neon-এর ঘুমন্ত কম্পিউট জাগার সময় সংযোগ ঝুলে গেলে অনন্তকাল অপেক্ষা নয় — ১০ সেকেন্ডে ছেড়ে দিই
            $dsn .= ';connect_timeout=10';
            // Neon/PgBouncer-এর pooled কানেকশনে সার্ভার-সাইড prepared statement-এর নাম বদলে যায়;
            // PDO-র DEALLOCATE তখন ব্যর্থ হয়ে transaction নষ্ট করে। তাই named prepare বন্ধ —
            // প্যারামিটার তবুও আলাদাভাবে যায় (PQexecParams), তাই SQL injection নিরাপত্তা একই থাকে।
            $options[PDO::PGSQL_ATTR_DISABLE_PREPARES] = true;
            self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
            self::$pdo->exec("SET TIME ZONE 'Asia/Dhaka'");
            // কোনো কোয়েরি আটকে গেলে পুরো পেজ ৬০ সেকেন্ড ঝুলে না থেকে পরিষ্কার এরর দেয়
            self::$pdo->exec("SET statement_timeout = '25s'");
        } else {
            $path = $cfg['database'];
            if ($path !== ':memory:' && !str_starts_with($path, '/')) {
                $path = BASE_PATH . '/' . $path;
            }
            self::$pdo = new PDO('sqlite:' . $path, null, null, $options);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
            self::$pdo->exec('PRAGMA journal_mode = WAL');
            self::$pdo->exec('PRAGMA busy_timeout = 5000');
        }
        return self::$pdo;
    }

    /**
     * DATABASE_URL (Neon/Vercel-এর মতো postgres://user:pass@host/db?sslmode=require) থাকলে সেটাই,
     * নইলে .env-এর DB_* মান।
     */
    public static function configFromEnv(): array
    {
        $url = env('DATABASE_URL') ?: env('POSTGRES_URL');
        if ($url) {
            $u = parse_url($url);
            parse_str($u['query'] ?? '', $q);
            $scheme = strtolower($u['scheme'] ?? '');
            return [
                'driver' => in_array($scheme, ['postgres', 'postgresql', 'pgsql'], true) ? 'pgsql' : ($scheme === 'mysql' ? 'mysql' : 'sqlite'),
                'host' => $u['host'] ?? '127.0.0.1',
                'port' => isset($u['port']) ? (string) $u['port'] : '',
                'database' => ltrim($u['path'] ?? '', '/'),
                'username' => isset($u['user']) ? rawurldecode($u['user']) : '',
                'password' => isset($u['pass']) ? rawurldecode($u['pass']) : '',
                'sslmode' => $q['sslmode'] ?? (in_array($scheme, ['postgres', 'postgresql'], true) && !in_array($u['host'] ?? '', ['127.0.0.1', 'localhost'], true) ? 'require' : null),
            ];
        }
        return [
            'driver' => env('DB_DRIVER', 'sqlite'),
            'database' => env('DB_DATABASE', BASE_PATH . '/storage/database.sqlite'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', ''),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'sslmode' => env('DB_SSLMODE'),
        ];
    }

    public static function pdo(): PDO
    {
        return self::$pdo ?? self::connect();
    }

    public static function driver(): string
    {
        self::pdo();
        return self::$driver;
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        foreach (array_values($params) === $params ? $params : [] as $i => $v) {
            $stmt->bindValue($i + 1, $v, self::type($v));
        }
        if (array_values($params) !== $params) {
            foreach ($params as $k => $v) {
                $stmt->bindValue(':' . ltrim((string)$k, ':'), $v, self::type($v));
            }
        }
        $stmt->execute();
        return $stmt;
    }

    private static function type(mixed $v): int
    {
        return match (true) {
            is_int($v) => PDO::PARAM_INT,
            is_bool($v) => PDO::PARAM_INT,
            $v === null => PDO::PARAM_NULL,
            default => PDO::PARAM_STR,
        };
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            self::ident($table),
            implode(', ', array_map([self::class, 'ident'], $cols)),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        $params = array_map(fn($v) => is_bool($v) ? (int)$v : $v, array_values($data));
        if (self::driver() === 'pgsql') {
            return (int) self::run($sql . ' RETURNING id', $params)->fetchColumn();
        }
        self::run($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    /** $where হলো কলাম => মান (AND দিয়ে জোড়া) */
    public static function update(string $table, array $data, array $where): int
    {
        if (!$data) {
            return 0;
        }
        $set = implode(', ', array_map(fn($c) => self::ident($c) . ' = ?', array_keys($data)));
        $cond = implode(' AND ', array_map(fn($c) => self::ident($c) . ' = ?', array_keys($where)));
        $params = array_merge(array_values($data), array_values($where));
        $params = array_map(fn($v) => is_bool($v) ? (int)$v : $v, $params);
        return self::run("UPDATE " . self::ident($table) . " SET $set WHERE $cond", $params)->rowCount();
    }

    public static function delete(string $table, array $where): int
    {
        $cond = implode(' AND ', array_map(fn($c) => self::ident($c) . ' = ?', array_keys($where)));
        return self::run("DELETE FROM " . self::ident($table) . " WHERE $cond", array_values($where))->rowCount();
    }

    /** @var callable[] commit হওয়ার পরে চালানোর কাজ */
    private static array $afterCommit = [];

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            self::$afterCommit = [];
            throw $e;
        }
        $jobs = self::$afterCommit;
        self::$afterCommit = [];
        foreach ($jobs as $job) {
            $job();
        }
        return $result;
    }

    /**
     * transaction-এর ভেতরে থাকলে commit হওয়ার পরে চালায়, না থাকলে এখনই।
     * বাইরের কাজ (ইভেন্ট, নোটিফিকেশন) যেন rollback হওয়া পরিবর্তনের জন্য না চলে,
     * আর সেগুলোর কোনো ভুলে মূল transaction নষ্ট না হয়।
     */
    public static function afterCommit(callable $fn): void
    {
        if (self::$pdo !== null && self::$pdo->inTransaction()) {
            self::$afterCommit[] = $fn;
            return;
        }
        $fn();
    }

    public static function ident(string $name): string
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Invalid identifier: $name");
        }
        return self::driver() === 'mysql' ? "`$name`" : "\"$name\"";
    }

    /** তারিখ থেকে মাস বের করার SQL (দুই ড্রাইভারে আলাদা) */
    public static function monthExpr(string $col): string
    {
        return match (self::driver()) {
            'mysql' => "DATE_FORMAT($col, '%Y-%m')",
            'pgsql' => "to_char($col, 'YYYY-MM')",
            default => "strftime('%Y-%m', $col)",
        };
    }

    public static function dateExpr(string $col): string
    {
        return match (self::driver()) {
            'mysql' => "DATE($col)",
            'pgsql' => "to_char($col, 'YYYY-MM-DD')",
            default => "date($col)",
        };
    }

    /** বড়-ছোট হাতের অক্ষর না মেনে খোঁজা (PostgreSQL-এ LIKE case-sensitive) */
    public static function like(): string
    {
        return self::driver() === 'pgsql' ? 'ILIKE' : 'LIKE';
    }
}
