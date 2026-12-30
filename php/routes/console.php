<?php

/*
 * Zamanlanmış görevler. Sunucuda TEK cron satırı yeterlidir (docs/php-kurulum.md):
 *   * * * * * /usr/local/lsws/lsphp83/bin/php /home/<alan>/qlm/artisan schedule:run
 * Her görev çakışmaya karşı kilitlenir (kilit veritabanında). Yeni işçi eklerken buraya bir satır eklenir.
 */

use App\Modules\Ops\FieldRekey;
use App\Modules\Setup\Bootstrapper;
use App\Modules\Setup\SuperadminSetup;
use App\Modules\Setup\TestAccounts;
use App\Support\ApiError;
use App\Tasks\TaskRunner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('qlm:heartbeat', function () {
    TaskRunner::run('heartbeat', fn () => null);
})->purpose('Cron nabzı: zamanlayıcının çalıştığını kaydeder');

Schedule::command('qlm:heartbeat')->everyMinute()->withoutOverlapping(5);

// Kuyruk (e-posta, bildirim, yapay zekâ çağrısı): her dakika boşalana dek, en çok 50 saniye.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5);

// Dilimlerin işçileri (P2-P8) tasks.php'de tanımlanır.
require __DIR__.'/tasks.php';

// P9: canlı başlangıç verisi ve ilk Üstad (SSH varsa; yoksa aynı iş /kurulum ekranından yapılır).
Artisan::command('qlm:baslangic {--eposta=} {--rumuz=} {--dogum=} {--ek-rol=*} {--gelistirme-verisiyle}', function () {
    $cfg = config('qlm.first_ustad');
    try {
        $log = app(Bootstrapper::class)->run([
            'email' => $this->option('eposta') ?: $cfg['email'], 'penName' => $this->option('rumuz') ?: $cfg['pen_name'],
            'birthDate' => $this->option('dogum') ?: $cfg['birth_date'], 'extraRoles' => $this->option('ek-rol'),
            'organizer' => $cfg['organizer'],
        ], (bool) $this->option('gelistirme-verisiyle'));
    } catch (ApiError $e) {
        $this->error($e->getMessage());

        return 1;
    }
    foreach ($log as $l) {
        $this->line('  '.$l);
    }
    Bootstrapper::sendPasswordLink($this->option('eposta') ?: $cfg['email'], fn ($m) => $this->warn($m));
    $this->info(t('boot.next'));

    return 0;
})->purpose('Canlı başlangıç verisini ve ilk Üstad hesabını yazar (tekrar çalıştırılabilir)');

Artisan::command('qlm:superadmin {--rumuz=} {--dogum=}', function () {
    try {
        $out = app(SuperadminSetup::class)->run($this->option('rumuz'), $this->option('dogum'));
    } catch (ApiError $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info($out['penName'].': '.$out['link']);

    return 0;
})->purpose('QLM_SUPERADMIN_EMAIL adresine süperadmin rolü verir ve tek kullanımlık şifre bağlantısı üretir');

Artisan::command('qlm:test-hesaplari {dosya?} {--sil}', function () {
    $file = (string) $this->argument('dosya');
    if (! $this->option('sil') && ! is_file($file)) {
        $this->error(t('setup.testNoLines'));

        return 1;
    }
    try {
        $log = $this->option('sil') ? app(TestAccounts::class)->delete() : app(TestAccounts::class)->run((string) file_get_contents($file));
    } catch (ApiError $e) {
        $this->error($e->getMessage());

        return 1;
    }
    foreach ($log as $l) {
        $this->line('  '.$l);
    }

    return 0;
})->purpose('Geçici test hesaplarını parola dosyasından açar ya da --sil ile siler');

Artisan::command('qlm:alan-anahtari', function () {
    foreach (FieldRekey::run() as $field => $n) {
        $this->line("  {$field}: {$n}");
    }
    $this->info('Şifreli alanlar geçerli anahtarla yazıldı. Eski anahtar artık FIELD_KEYS listesinden çıkarılabilir.');
})->purpose('Şifreli alanları (gerçek ad vb.) FIELD_KEYS listesinin ilk anahtarıyla yeniden şifreler');
