<?php
declare(strict_types=1);

namespace App\Core;

/**
 * সহজ স্কিমা সিঙ্ক: টেবিল না থাকলে বানায়, কলাম না থাকলে যোগ করে, ইনডেক্স না থাকলে বানায়।
 * কিছু মুছে ফেলে না — ডেটা নিরাপদ থাকে।
 */
final class Migrator
{
    /** @return string[] কী কী করা হলো তার তালিকা */
    public static function run(array $schema): array
    {
        $log = [];
        foreach ($schema as $table => $def) {
            if (!self::tableExists($table)) {
                $cols = [];
                foreach ($def['columns'] as $name => $spec) {
                    $cols[] = DB::ident($name) . ' ' . self::columnSql($spec);
                }
                $suffix = DB::driver() === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
                DB::pdo()->exec('CREATE TABLE ' . DB::ident($table) . " (\n  " . implode(",\n  ", $cols) . "\n)" . $suffix);
                $log[] = "created table $table";
            } else {
                $existing = self::columns($table);
                foreach ($def['columns'] as $name => $spec) {
                    if (!in_array($name, $existing, true)) {
                        DB::pdo()->exec('ALTER TABLE ' . DB::ident($table) . ' ADD COLUMN ' . DB::ident($name) . ' ' . self::columnSql($spec, true));
                        $log[] = "added column $table.$name";
                    }
                }
            }
            foreach ($def['indexes'] ?? [] as [$cols, $unique]) {
                $name = ($unique ? 'uq_' : 'ix_') . $table . '_' . str_replace(',', '_', $cols);
                if (!self::indexExists($table, $name)) {
                    $colSql = implode(', ', array_map([DB::class, 'ident'], explode(',', $cols)));
                    DB::pdo()->exec(sprintf('CREATE %sINDEX %s ON %s (%s)', $unique ? 'UNIQUE ' : '', DB::ident($name), DB::ident($table), $colSql));
                    $log[] = "created index $name";
                }
            }
        }
        return $log;
    }

    /**
     * স্কিমা ফাইল বদলালে (নতুন deploy) নিজে থেকে মাইগ্রেশন চালায়। প্রতি প্রসেসে একবার একটা ছোট কোয়েরি।
     * Vercel-এ কনসোল নেই, তাই এভাবেই টেবিল তৈরি/আপডেট হয়।
     */
    public static function auto(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $file = BASE_PATH . '/database/schema.php';
        $hash = md5_file($file) ?: '';
        try {
            $current = DB::value('SELECT value FROM meta WHERE ' . DB::ident('key') . " = 'schema_hash'");
            if ($current === $hash) {
                return;
            }
        } catch (\PDOException) {
            // meta টেবিল নেই — প্রথমবার
        }
        $pg = DB::driver() === 'pgsql';
        if ($pg) {
            DB::pdo()->exec('SELECT pg_advisory_lock(727001)');
        }
        try {
            self::run(require $file);
            DB::run('DELETE FROM meta WHERE ' . DB::ident('key') . " = 'schema_hash'");
            DB::run('INSERT INTO meta (' . DB::ident('key') . ', value) VALUES (?, ?)', ['schema_hash', $hash]);
        } finally {
            if ($pg) {
                DB::pdo()->exec('SELECT pg_advisory_unlock(727001)');
            }
        }
    }

    public static function columnSql(string $spec, bool $alter = false): string
    {
        $parts = explode('|', $spec);
        [$type, $len] = array_pad(explode(':', array_shift($parts), 2), 2, null);
        $mysql = DB::driver() === 'mysql';
        $nullable = false;
        $default = null;
        $pk = false;
        foreach ($parts as $p) {
            if ($p === 'pk') {
                $pk = true;
            } elseif ($p === 'null') {
                $nullable = true;
            } elseif (str_starts_with($p, 'default:')) {
                $default = substr($p, 8);
            }
        }
        $pg = DB::driver() === 'pgsql';
        if ($type === 'id') {
            return $mysql ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : ($pg ? 'BIGSERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
        }
        $sql = match ($type) {
            'fk' => $mysql ? 'BIGINT UNSIGNED' : ($pg ? 'BIGINT' : 'INTEGER'),
            'int' => $mysql ? 'INT' : 'INTEGER',
            'string' => 'VARCHAR(' . ((int)($len ?? 255)) . ')',
            'text' => 'TEXT',
            'money' => $mysql || $pg ? 'DECIMAL(12,2)' : 'NUMERIC',
            'bool' => $mysql ? 'TINYINT(1)' : ($pg ? 'SMALLINT' : 'INTEGER'),
            'datetime' => $mysql ? 'DATETIME' : ($pg ? 'TIMESTAMP(0)' : 'TEXT'),
            'date' => $mysql || $pg ? 'DATE' : 'TEXT',
            default => throw new \InvalidArgumentException("Unknown column type $type"),
        };
        if ($pk) {
            return $sql . ' NOT NULL PRIMARY KEY';
        }
        if ($default !== null) {
            $sql .= ' DEFAULT ' . (is_numeric($default) ? $default : DB::pdo()->quote($default));
            $sql .= $nullable ? ' NULL' : ' NOT NULL';
        } else {
            // ALTER TABLE ADD COLUMN-এ NOT NULL দিলে ডিফল্ট লাগে, তাই তখন NULL রাখি
            $sql .= ($nullable || $alter) ? ' NULL' : ' NOT NULL';
        }
        return $sql;
    }

    private static function tableExists(string $table): bool
    {
        if (DB::driver() === 'pgsql') {
            return (bool) DB::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = ?", [$table]);
        }
        if (DB::driver() === 'mysql') {
            return (bool) DB::value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
        }
        return (bool) DB::value("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name = ?", [$table]);
    }

    /** @return string[] */
    private static function columns(string $table): array
    {
        if (DB::driver() === 'pgsql') {
            return array_column(DB::all('SELECT column_name AS name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ?', [$table]), 'name');
        }
        if (DB::driver() === 'mysql') {
            return array_column(DB::all('SELECT column_name AS name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?', [$table]), 'name');
        }
        return array_column(DB::all('PRAGMA table_info(' . DB::ident($table) . ')'), 'name');
    }

    private static function indexExists(string $table, string $name): bool
    {
        if (DB::driver() === 'pgsql') {
            return (bool) DB::value('SELECT COUNT(*) FROM pg_indexes WHERE schemaname = current_schema() AND indexname = ?', [$name]);
        }
        if (DB::driver() === 'mysql') {
            return (bool) DB::value('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?', [$table, $name]);
        }
        return (bool) DB::value("SELECT COUNT(*) FROM sqlite_master WHERE type='index' AND name = ?", [$name]);
    }
}
