<?php

namespace Database\Seeders;

use App\Db\Migrator;
use App\Support\Secrets;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Geliştirme verisi: dev.sql (TypeScript tohumundan üretildi). Bütün örnek hesaplar "qlm-deneme-2027" ile girer.
 * Yalnızca boş veritabanında ve canlı dışında çalışır.
 */
class DevSeeder extends Seeder
{
    public const DEV_PASSWORD = 'qlm-deneme-2027';

    public function run(): void
    {
        if (config('qlm.production')) {
            throw new RuntimeException('Geliştirme verisi canlıda yüklenmez.');
        }
        if (DB::table('programs')->exists()) {
            $this->command?->warn('Veritabanında zaten veri var; tohumlama atlandı.');

            return;
        }
        $sql = str_replace('{{DEV_HASH}}', Secrets::hashPassword(self::DEV_PASSWORD), (string) file_get_contents(__DIR__.'/dev.sql'));
        DB::transaction(function () use ($sql) {
            foreach (Migrator::split($sql) as $stmt) {
                DB::unprepared($stmt);
            }
        });
        $this->command?->info('Tohumlama tamam. Üstad: serpil (geliştirme parolası: '.self::DEV_PASSWORD.')');
    }
}
