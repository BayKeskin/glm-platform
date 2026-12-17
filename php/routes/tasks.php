<?php

/*
 * İşçiler (eski NestJS setInterval döngüleri). Her biri bir artisan komutudur ve TaskRunner ile kaydedilir.
 * Biçim:
 *   Artisan::command('qlm:gorev:ad', fn () => TaskRunner::run('ad', fn () => app(Servis::class)->tick()));
 *   Schedule::command('qlm:gorev:ad')->everyMinute()->withoutOverlapping(10);
 */

use App\Modules\Admin\SeasonService;
use App\Modules\Identity\GuardianService;
use App\Modules\Identity\Oidc\OidcService;
use App\Modules\Notify\NotifyService;
use App\Modules\Ops\Backup;
use App\Modules\Ops\BackupDrill;
use App\Modules\Protection\SafeguardingService;
use App\Modules\Protection\SanctionsService;
use App\Modules\Ranking\ListService;
use App\Modules\Review\RankReviewService;
use App\Modules\Review\ReviewBase;
use App\Modules\Review\ScreeningService;
use App\Modules\Review\SecondReviewService;
use App\Modules\Review\ShiftsService;
use App\Modules\Works\SubmitService;
use App\Modules\Works\TranslationService;
use App\Modules\Works\WorkStartWaitlist;
use App\Tasks\TaskRunner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// P3: zamanlanmış bölümlerin gönderimi (B2) ve bekleyen bildirimlerin iletimi (sessiz saatten sonra).
Artisan::command('qlm:gorev:zamanli-gonderim', fn () => TaskRunner::run('zamanli-gonderim', fn () => app(SubmitService::class)->runDue()))
    ->purpose('Saati gelen zamanlanmış bölümleri gönderir');
Schedule::command('qlm:gorev:zamanli-gonderim')->everyMinute()->withoutOverlapping(10);

Artisan::command('qlm:gorev:bildirim', fn () => TaskRunner::run('bildirim', fn () => app(NotifyService::class)->dispatchDue()))
    ->purpose('Zamanı gelen bildirimleri iletir');
Schedule::command('qlm:gorev:bildirim')->everyMinute()->withoutOverlapping(10);

// P4: yapay zekâ ön taraması (C1) ve süresi dolan editör kilitlerinin düşmesi (C2).
Artisan::command('qlm:gorev:on-tarama', fn () => TaskRunner::run('on-tarama', fn () => app(ScreeningService::class)->runDue()))
    ->purpose('Kuyruktaki gönderimleri ön taramadan geçirip editör kuyruğuna düşürür');
Schedule::command('qlm:gorev:on-tarama')->everyMinute()->withoutOverlapping(15);

Artisan::command('qlm:gorev:kilit', fn () => TaskRunner::run('kilit', fn () => app(ReviewBase::class)->releaseStale()))
    ->purpose('İşlem yapılmayan editör kilitlerini düşürür');
Schedule::command('qlm:gorev:kilit')->everyMinute()->withoutOverlapping(5);

// P4: veli davetlerinin hatırlatması, süresi dolan davetler ve onay talepleri.
Artisan::command('qlm:gorev:veli', fn () => TaskRunner::run('veli', fn () => app(GuardianService::class)->tick()))
    ->purpose('Veli davetlerini hatırlatır, süresi dolan davet ve talepleri kapatır');
Schedule::command('qlm:gorev:veli')->everyFiveMinutes()->withoutOverlapping(10);

// Eser başlatma bekleme listesi (göç 0007): dilde editör sayısı yeniden yetince bekleyen yazarları davet eder.
// Tekrar çalıştırılabilir; elle de çalıştırılabilir (php artisan qlm:gorev:eser-daveti).
Artisan::command('qlm:gorev:eser-daveti', fn () => TaskRunner::run('eser-daveti', fn () => app(WorkStartWaitlist::class)->inviteOpen()))
    ->purpose('Editör sayısı yeten dillerde bekleme listesindeki yazarları eser başlatmaya davet eder');
Schedule::command('qlm:gorev:eser-daveti')->everyTenMinutes()->withoutOverlapping(10);

// P5: sezon aşamalarının kendiliğinden geçişi (B7), günlük liste üretimi, koruma vakası yükseltmesi ve süresi dolan yaptırımlar.
Artisan::command('qlm:gorev:sezon', fn () => TaskRunner::run('sezon', fn () => app(SeasonService::class)->advanceDue()))
    ->purpose('Tarihi gelen sezon aşamalarını geçirir');
Schedule::command('qlm:gorev:sezon')->everyFiveMinutes()->withoutOverlapping(10);

Artisan::command('qlm:gorev:liste', fn () => TaskRunner::run('liste', fn () => app(ListService::class)->tick()))
    ->purpose('Günün listesini üretir ve yayımlar');
Schedule::command('qlm:gorev:liste')->everyTenMinutes()->withoutOverlapping(30);

Artisan::command('qlm:gorev:koruma', fn () => TaskRunner::run('koruma', fn () => app(SafeguardingService::class)->escalateDue() + app(SanctionsService::class)->expireDue()))
    ->purpose('Süresinde üstlenilmeyen koruma vakalarını yükseltir, süresi dolan yaptırımları kaldırır');
Schedule::command('qlm:gorev:koruma')->everyMinute()->withoutOverlapping(5);

Artisan::command('qlm:gorev:kademe', fn () => TaskRunner::run('kademe', fn () => array_sum(app(RankReviewService::class)->run())))
    ->purpose('Yıllık kademe değerlendirmesini yürütür: dinlenme, düşüş, otomatik usta');
Schedule::command('qlm:gorev:kademe')->dailyAt('04:00')->withoutOverlapping(30);

// P7: haftalık ikinci inceleme örneklemi (C8) ve vardiyaya gelmeyen editör bildirimi (F3).
Artisan::command('qlm:gorev:ikinci-inceleme', fn () => TaskRunner::run('ikinci-inceleme', fn () => app(SecondReviewService::class)->sampleIfDue()))
    ->purpose('Bu haftanın editör kararlarından ikinci inceleme örneklemini alır');
Schedule::command('qlm:gorev:ikinci-inceleme')->hourly()->withoutOverlapping(30);

Artisan::command('qlm:gorev:vardiya', fn () => TaskRunner::run('vardiya', fn () => app(ShiftsService::class)->noShowTick()))
    ->purpose('Vardiyası başlayıp işlem yapmayan editörü koordinatöre bildirir');
Schedule::command('qlm:gorev:vardiya')->everyFiveMinutes()->withoutOverlapping(10);

// P8: bölüm gelmeyen çeviri üstlenmesinin düşmesi (G1) ve süresi dolmuş kimlik kayıtlarının temizliği (G5).
Artisan::command('qlm:gorev:ceviri', fn () => TaskRunner::run('ceviri', fn () => app(TranslationService::class)->lapseDue()))
    ->purpose('Süresi içinde bölüm gelmeyen çeviri üstlenmelerini düşürür');
Schedule::command('qlm:gorev:ceviri')->hourly()->withoutOverlapping(30);

Artisan::command('qlm:gorev:kimlik-temizlik', fn () => TaskRunner::run('kimlik-temizlik', fn () => OidcService::sweep()))
    ->purpose('Süresi dolmuş giriş kodu, jeton ve etkileşim kayıtlarını siler');
Schedule::command('qlm:gorev:kimlik-temizlik')->daily()->withoutOverlapping(30);

// P9: şifreli yedek (her gece) ve yedeğin boş bir veritabanına geri yüklenmesi denemesi (haftalık).
Artisan::command('qlm:yedek', function () {
    TaskRunner::run('yedek', function () {
        $r = app(Backup::class)->dump();
        app(Backup::class)->prune();
        $this->info("yedek: {$r['file']} ({$r['tables']} tablo, {$r['rows']} satır)");
    });
})->purpose('Veritabanının şifreli yedeğini storage/app/yedek klasörüne yazar, eski yedekleri siler');
Schedule::command('qlm:yedek')->dailyAt('03:30')->timezone('Europe/Istanbul')->withoutOverlapping(120);

Artisan::command('qlm:yedek-deneme', function () {
    TaskRunner::run('yedek-deneme', function () {
        $r = BackupDrill::run();
        $this->info($r ? "geri yükleme denemesi: {$r['file']} ({$r['rows']} satır)" : 'deneme veritabanı tanımlı değil');
    });
})->purpose('Son yedeği deneme veritabanına geri yükler ve satır sayılarını karşılaştırır');
Schedule::command('qlm:yedek-deneme')->weeklyOn(0, '05:00')->timezone('Europe/Istanbul')->withoutOverlapping(120);
