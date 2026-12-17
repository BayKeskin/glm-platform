<?php

namespace App\Modules\Ops;

use App\Support\Clock;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Uygulama içi yedek (P9). Barındırmada mysqldump ve exec kapalı olabileceği için döküm PHP ile yapılır.
 *
 * Biçim: "QLMYEDEK1\n" + libsodium secretstream başlığı + parçalar ([4 bayt uzunluk][şifreli parça]). Açık metin
 * zlib ile sıkıştırılmış, satır başına bir JSON kaydıdır: meta, table (CREATE TABLE), rows (en çok 500 satır), view,
 * trigger, end (tablo başına satır sayısı). Son parça FINAL etiketlidir: kesik dosya açılmaz.
 *
 * Geri yükleme sırası: tablolar (yabancı anahtar denetimi kapalı), satırlar, görünümler, tetikleyiciler. Tetikleyiciler
 * en sonda kurulduğu için geçmiş kayıtlar yeniden yüklenirken değişmez kural tetikleyicileri çalışmaz; sonrasında
 * hepsi yerindedir. DEFINER ve kaynak veritabanı adı tanımlardan ayıklanır (barındırmada SUPER yetkisi yoktur).
 */
class Backup
{
    private const MAGIC = "QLMYEDEK1\n";

    private const SKIP = ['cache', 'cache_locks', 'qlm_trigger_probe'];

    private const BATCH = 500;

    private const CHUNK = 65536;

    public static function dir(): string
    {
        return storage_path('app/yedek');
    }

    public static function key(): string
    {
        $raw = base64_decode((string) config('qlm.backup_key'), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('YEDEK_ANAHTARI tanımlı değil ya da 32 baytlık base64 değil.');
        }

        return $raw;
    }

    /** @return list<array{name:string, size:int, at:\DateTimeImmutable}> en yeni önce */
    public static function files(): array
    {
        $out = [];
        foreach (glob(self::dir().'/qlm-*.yedek') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => (int) filesize($f), 'at' => (new \DateTimeImmutable('@'.filemtime($f)))];
        }
        usort($out, fn ($a, $b) => strcmp($b['name'], $a['name']));

        return $out;
    }

    public static function path(string $name): string
    {
        if (! preg_match('/^qlm-\d{8}-\d{6}\.yedek$/', $name) || ! is_file(self::dir().'/'.$name)) {
            throw new RuntimeException('Yedek dosyası bulunamadı.');
        }

        return self::dir().'/'.$name;
    }

    // ------------------------------------------------------------------ döküm
    /** @return array{file:string, tables:int, rows:int} */
    public function dump(?Connection $db = null): array
    {
        $db ??= DB::connection();
        $key = self::key();
        if (! is_dir(self::dir()) && ! mkdir(self::dir(), 0700, true) && ! is_dir(self::dir())) {
            throw new RuntimeException('Yedek klasörü oluşturulamadı: storage/app/yedek');
        }
        $name = 'qlm-'.Clock::now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd-His').'.yedek';
        $tmp = self::dir().'/.'.$name.'.yarim';
        $fh = fopen($tmp, 'wb');
        if (! $fh) {
            throw new RuntimeException('Yedek dosyası yazılamadı.');
        }
        chmod($tmp, 0600);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($fh, self::MAGIC.$header);
        $z = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 6]);
        $buf = '';
        $emit = function (array $rec, bool $last = false) use (&$buf, &$state, $z, $fh) {
            $buf .= deflate_add($z, json_encode($rec, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)."\n",
                $last ? ZLIB_FINISH : ZLIB_NO_FLUSH);
            while (strlen($buf) >= self::CHUNK || ($last && $buf !== '')) {
                $piece = substr($buf, 0, self::CHUNK);
                $buf = (string) substr($buf, strlen($piece));
                $final = $last && $buf === '';
                $c = sodium_crypto_secretstream_xchacha20poly1305_push($state, $piece, '',
                    $final ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
                fwrite($fh, pack('N', strlen($c)).$c);
            }
        };

        $own = $db->transactionLevel() === 0;
        try {
            if ($own) {
                // Tutarlı anlık görüntü: döküm sürerken yazılan kayıtlar yarım görünmez.
                $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $db->unprepared('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            }
            $schema = $db->getDatabaseName();
            $emit(['t' => 'meta', 'format' => 1, 'at' => Clock::now()->format(DATE_ATOM), 'server' => $db->selectOne('SELECT VERSION() v')->v,
                'migrations' => $db->table('schema_migrations')->orderBy('name')->pluck('name')->all()]);
            $counts = [];
            $objects = $db->select('SELECT TABLE_NAME n, TABLE_TYPE t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [$schema]);
            foreach ($objects as $o) {
                if ($o->t !== 'BASE TABLE' || in_array($o->n, self::SKIP, true)) {
                    continue;
                }
                $create = (array) $db->selectOne('SHOW CREATE TABLE `'.$o->n.'`');
                $emit(['t' => 'table', 'name' => $o->n, 'sql' => $create['Create Table']]);
                $cols = array_map(fn ($c) => $c->n, $db->select("SELECT COLUMN_NAME n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                    AND EXTRA NOT LIKE '%VIRTUAL%' AND EXTRA NOT LIKE '%STORED%' AND EXTRA NOT LIKE '%PERSISTENT%' ORDER BY ORDINAL_POSITION", [$schema, $o->n]));
                $pk = array_map(fn ($c) => $c->n, $db->select("SELECT COLUMN_NAME n FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                    AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION", [$schema, $o->n]));
                $q = fn ($c) => '`'.$c.'`';
                $sql = 'SELECT '.implode(',', array_map($q, $cols)).' FROM `'.$o->n.'`'.($pk ? ' ORDER BY '.implode(',', array_map($q, $pk)) : '');
                $n = 0;
                for ($off = 0; ; $off += self::BATCH) {
                    $rows = $db->select($sql.' LIMIT '.self::BATCH.' OFFSET '.$off);
                    if (! $rows) {
                        break;
                    }
                    $emit(['t' => 'rows', 'table' => $o->n, 'cols' => $cols, 'rows' => array_map(fn ($r) => array_values((array) $r), $rows)]);
                    $n += count($rows);
                    if (! $pk || count($rows) < self::BATCH) {
                        if (! $pk && count($rows) === self::BATCH) {
                            continue; // anahtarsız tablo: sıra garanti değil, yine de sonuna dek okunur
                        }
                        break;
                    }
                }
                $counts[$o->n] = $n;
            }
            foreach ($objects as $o) {
                if ($o->t === 'VIEW') {
                    $create = (array) $db->selectOne('SHOW CREATE VIEW `'.$o->n.'`');
                    $emit(['t' => 'view', 'name' => $o->n, 'sql' => self::portable($create['Create View'], $schema)]);
                }
            }
            foreach ($db->select('SELECT TRIGGER_NAME n FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY EVENT_OBJECT_TABLE, ACTION_ORDER', [$schema]) as $t) {
                $create = (array) $db->selectOne('SHOW CREATE TRIGGER `'.$t->n.'`');
                $emit(['t' => 'trigger', 'name' => $t->n, 'sql' => self::portable($create['SQL Original Statement'], $schema)]);
            }
            $emit(['t' => 'end', 'counts' => $counts], true);
        } finally {
            if ($own) {
                $db->unprepared('COMMIT');
            }
            fclose($fh);
        }
        rename($tmp, self::dir().'/'.$name);

        return ['file' => $name, 'tables' => count($counts), 'rows' => array_sum($counts)];
    }

    /** DEFINER ve kaynak veritabanı adı ayıklanır; görünüm çağıranın yetkisiyle çalışır. */
    public static function portable(string $sql, string $schema): string
    {
        $sql = preg_replace('/\sDEFINER\s*=\s*(`[^`]*`|\'[^\']*\'|\S+)@(`[^`]*`|\'[^\']*\'|\S+)/', ' ', $sql);
        $sql = preg_replace('/\sSQL SECURITY DEFINER\b/', ' SQL SECURITY INVOKER', $sql);

        return str_replace('`'.str_replace('`', '``', $schema).'`.', '', $sql);
    }

    // ------------------------------------------------------------------ okuma
    /** @return \Generator<int, array<string,mixed>> */
    public function read(string $file): \Generator
    {
        $fh = fopen($file, 'rb');
        if (! $fh) {
            throw new RuntimeException('Yedek dosyası açılamadı.');
        }
        try {
            if (fread($fh, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Bu bir Tefrika yedek dosyası değil.');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($fh, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), self::key());
            $z = inflate_init(ZLIB_ENCODING_DEFLATE);
            $text = '';
            $final = false;
            while (! $final) {
                $len = fread($fh, 4);
                if ($len === false || strlen($len) < 4) {
                    throw new RuntimeException('Yedek dosyası eksik (son parça yok).');
                }
                $c = fread($fh, unpack('N', $len)[1]);
                $res = sodium_crypto_secretstream_xchacha20poly1305_pull($state, (string) $c);
                if ($res === false) {
                    throw new RuntimeException('Yedek açılamadı: anahtar yanlış ya da dosya bozuk.');
                }
                [$plain, $tag] = $res;
                $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
                $text .= inflate_add($z, $plain, $final ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
                while (($i = strpos($text, "\n")) !== false) {
                    yield json_decode(substr($text, 0, $i), true, 512, JSON_THROW_ON_ERROR);
                    $text = substr($text, $i + 1);
                }
            }
        } finally {
            fclose($fh);
        }
    }

    // ------------------------------------------------------------------ geri yükleme
    /**
     * Hedef veritabanındaki bütün nesneleri silip yedeği kurar.
     *
     * @return array{tables:int, rows:int, views:int, triggers:int, counts:array<string,int>}
     */
    public function restore(string $file, Connection $db): array
    {
        $views = [];
        $triggers = [];
        $counts = [];
        $expected = null;
        $tables = 0;
        self::wipe($db);
        $db->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($this->read($file) as $rec) {
                switch ($rec['t']) {
                    case 'table':
                        $db->unprepared($rec['sql']);
                        $tables++;
                        $counts[$rec['name']] = 0;
                        break;
                    case 'rows':
                        $cols = '('.implode(',', array_map(fn ($c) => '`'.$c.'`', $rec['cols'])).')';
                        $row = '('.implode(',', array_fill(0, count($rec['cols']), '?')).')';
                        foreach (array_chunk($rec['rows'], 100) as $part) {
                            $db->insert('INSERT INTO `'.$rec['table'].'` '.$cols.' VALUES '.implode(',', array_fill(0, count($part), $row)), array_merge(...$part));
                        }
                        $counts[$rec['table']] += count($rec['rows']);
                        break;
                    case 'view':
                        $views[$rec['name']] = $rec['sql'];
                        break;
                    case 'trigger':
                        $triggers[] = $rec['sql'];
                        break;
                    case 'end':
                        $expected = $rec['counts'];
                        break;
                }
            }
        } finally {
            $db->statement('SET FOREIGN_KEY_CHECKS=1');
        }
        if ($expected === null || $expected != $counts) {
            throw new RuntimeException('Yedekteki satır sayıları geri yüklenenle tutmuyor.');
        }
        // Görünümler birbirine dayanabilir: kurulamayanlar sonraki turda yeniden denenir.
        $viewCount = count($views);
        $last = null;
        for ($round = 0; $views && $round < 10; $round++) {
            foreach ($views as $n => $sql) {
                try {
                    $db->unprepared($sql);
                    unset($views[$n]);
                } catch (\Throwable $e) {
                    $last = $e;
                }
            }
        }
        if ($views) {
            throw new RuntimeException('Görünümler kurulamadı: '.implode(', ', array_keys($views)).' ('.($last ?? null)?->getMessage().')');
        }
        foreach ($triggers as $sql) {
            $db->unprepared($sql);
        }

        return ['tables' => $tables, 'rows' => array_sum($counts), 'views' => $viewCount, 'triggers' => count($triggers), 'counts' => $counts];
    }

    /** Hedefteki tetikleyici, görünüm ve tabloları siler. */
    public static function wipe(Connection $db): void
    {
        $name = $db->getDatabaseName();
        if ($name === '') {
            throw new RuntimeException('Hedef veritabanı tanımlı değil.');
        }
        foreach ($db->select('SELECT TRIGGER_NAME n FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [$name]) as $t) {
            $db->unprepared('DROP TRIGGER IF EXISTS `'.$t->n.'`');
        }
        $db->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($db->select('SELECT TABLE_NAME n, TABLE_TYPE t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$name]) as $r) {
            $db->statement(($r->t === 'VIEW' ? 'DROP VIEW IF EXISTS `' : 'DROP TABLE IF EXISTS `').$r->n.'`');
        }
        $db->statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /** Eski yedekleri siler: günlükler backup_days, ayın ilk gününün yedeği backup_monthly_days gün kalır. */
    public function prune(): int
    {
        $now = Clock::now()->getTimestamp();
        $n = 0;
        foreach (self::files() as $f) {
            $age = ($now - $f['at']->getTimestamp()) / 86400;
            $monthly = substr($f['name'], 10, 2) === '01';
            $keep = $monthly ? (int) config('qlm.backup_monthly_days') : (int) config('qlm.backup_days');
            if ($age > $keep && @unlink(self::dir().'/'.$f['name'])) {
                $n++;
            }
        }

        return $n;
    }
}
