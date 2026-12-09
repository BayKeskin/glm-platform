<?php

namespace App\Db;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sıralı SQL göçleri (database/sql/NNNN_ad.sql). Uygulananlar schema_migrations tablosunda tutulur.
 * Kural: uygulanmış göç dosyası değişmez; değişiklik yeni numaralı dosyayla yapılır.
 *
 * Dosyalar mysql istemcisi gibi okunur: deyimler ";" ile biter, tetikleyici gövdeleri için
 * "DELIMITER $$" ... "DELIMITER ;" kullanılır. {{COLLATE}} sunucuya uygun harmanlamayla değiştirilir.
 * MySQL'de DDL işlem içinde geri alınamaz; yarıda kalan göç bir sonraki çalıştırmada uyarı verir.
 */
final class Migrator
{
    public function __construct(private ?Connection $db = null)
    {
        $this->db ??= DB::connection();
    }

    public static function dir(): string
    {
        return database_path('sql');
    }

    /** @return list<string> */
    public function files(): array
    {
        $f = array_map('basename', glob(self::dir().'/*.sql') ?: []);
        sort($f);

        return $f;
    }

    /** @return list<string> */
    public function applied(): array
    {
        $this->ensureTable();

        return $this->db->table('schema_migrations')->orderBy('name')->pluck('name')->all();
    }

    /** @return list<string> */
    public function pending(): array
    {
        return array_values(array_diff($this->files(), $this->applied()));
    }

    /**
     * Bekleyen göçleri uygular.
     *
     * @param  callable(string):void|null  $log
     * @return list<string> uygulananlar
     */
    public function run(?callable $log = null): array
    {
        $done = [];
        foreach ($this->pending() as $file) {
            $log && $log("göç: {$file}");
            foreach (self::split($this->render((string) file_get_contents(self::dir().'/'.$file))) as $stmt) {
                try {
                    $this->db->unprepared($stmt);
                } catch (\Throwable $e) {
                    throw new RuntimeException("{$file} uygulanamadı: ".$e->getMessage()."\n--- deyim ---\n".mb_substr($stmt, 0, 400), 0, $e);
                }
            }
            $this->db->table('schema_migrations')->insert(['name' => $file, 'applied_at' => gmdate('Y-m-d H:i:s')]);
            $done[] = $file;
        }

        return $done;
    }

    public function ensureTable(): void
    {
        // DDL örtük COMMIT yapar: tablo varsa hiç çalıştırılmaz (açık bir işlemi, ör. sınamayı, bitirmesin).
        if ($this->db->selectOne('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['schema_migrations'])->n > 0) {
            return;
        }
        $this->db->unprepared('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(191) PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB');
    }

    /** Sunucuya göre harmanlama: büyük/küçük harfe duyarsız, aksana (ş/s, ı/i) duyarlı. */
    public function collation(): string
    {
        $v = (string) $this->db->selectOne('SELECT VERSION() AS v')->v;
        if (stripos($v, 'mariadb') !== false) {
            $has = $this->db->select("SHOW COLLATION WHERE Collation = 'utf8mb4_uca1400_as_ci'");

            return $has ? 'utf8mb4_uca1400_as_ci' : 'utf8mb4_unicode_ci';
        }

        return 'utf8mb4_0900_as_ci';
    }

    public function render(string $sql): string
    {
        return str_replace('{{COLLATE}}', $this->collation(), $sql);
    }

    /**
     * SQL metnini deyimlere böler. DELIMITER yönergesini, tırnak içini ve yorumları tanır.
     *
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        $out = [];
        $delim = ';';
        $buf = '';
        $lines = preg_split("/\r?\n/", $sql);
        $inQuote = null;
        foreach ($lines as $line) {
            if ($inQuote === null && preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $m)) {
                if (trim($buf) !== '') {
                    $out[] = trim($buf);
                    $buf = '';
                }
                $delim = $m[1];

                continue;
            }
            if ($inQuote === null && preg_match('/^\s*--/', $line)) {
                continue;
            }
            $buf .= $line."\n";
            // Tırnak durumunu izle; satır sonundaki ayıracı yakala.
            $len = strlen($line);
            for ($i = 0; $i < $len; $i++) {
                $c = $line[$i];
                if ($inQuote !== null) {
                    if ($c === '\\') {
                        $i++;
                    } elseif ($c === $inQuote) {
                        $inQuote = null;
                    }
                } elseif ($c === "'" || $c === '"' || $c === '`') {
                    $inQuote = $c;
                } elseif ($c === '-' && substr($line, $i, 3) === '-- ') {
                    break;
                }
            }
            if ($inQuote === null && str_ends_with(rtrim($line), $delim)) {
                $stmt = trim($buf);
                $stmt = trim(substr($stmt, 0, -strlen($delim)));
                if ($stmt !== '') {
                    $out[] = $stmt;
                }
                $buf = '';
            }
        }
        if (trim($buf) !== '') {
            $out[] = trim($buf);
        }

        return $out;
    }
}
