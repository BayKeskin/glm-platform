<?php

namespace App\Modules\Ops;

use Illuminate\Support\Facades\DB;

/**
 * Haftalık geri yükleme denemesi: son yedek, panelde açılmış ikinci (boş) veritabanına kurulur; satır sayıları
 * yedeğin kendi sayımıyla tutmalıdır. Deneme bitince deneme veritabanı boşaltılır (canlı verinin ikinci kopyası
 * orada kalmaz). Deneme veritabanı tanımlı değilse hiçbir şey yapmaz; kurulum ekranı bunu uyarı olarak gösterir.
 */
final class BackupDrill
{
    public static function configured(): bool
    {
        return (string) config('database.connections.yedek_deneme.database') !== '';
    }

    /** @return array{file:string, rows:int, tables:int}|null */
    public static function run(): ?array
    {
        if (! self::configured()) {
            return null;
        }
        $files = Backup::files();
        if (! $files) {
            throw new \RuntimeException('Denenecek yedek yok. Önce qlm:yedek çalışmalı.');
        }
        $target = DB::connection('yedek_deneme');
        if ($target->getDatabaseName() === DB::connection()->getDatabaseName()) {
            throw new \RuntimeException('Deneme veritabanı canlı veritabanıyla aynı olamaz.');
        }
        try {
            $r = app(Backup::class)->restore(Backup::path($files[0]['name']), $target);
        } finally {
            Backup::wipe($target);
            DB::purge('yedek_deneme');
        }

        return ['file' => $files[0]['name'], 'rows' => $r['rows'], 'tables' => $r['tables']];
    }
}
