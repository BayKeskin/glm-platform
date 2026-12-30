<?php

namespace App\Http\Controllers\System;

use App\Db\Migrator;
use App\Http\Controllers\Controller;
use App\Mail\Mailer;
use App\Mail\MailLog;
use App\Mail\SmtpMailer;
use App\Modules\Ops\Backup;
use App\Modules\Ops\BackupDrill;
use App\Modules\Ops\FieldRekey;
use App\Modules\Setup\Bootstrapper;
use App\Modules\Setup\SuperadminSetup;
use App\Modules\Setup\TestAccounts;
use App\Support\ApiError;
use App\Support\ClientIp;
use App\Support\Clock;
use App\Support\Fmt;
use App\Support\Secrets;
use App\Tasks\TaskRunner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * /kurulum: sunucunun hazır olup olmadığını denetler ve göçleri uygular (SSH gerekmez).
 * KURULUM_ANAHTARI boşsa ekran yoktur (404). Anahtar her istekte formla gelir; oturumda saklanmaz.
 * Yanlış anahtar denemeleri IP başına dakikada 5 ile sınırlıdır.
 */
class SetupController extends Controller
{
    public function show(Request $r)
    {
        abort_if((string) config('qlm.setup_key') === '', 404);

        return response()->view('system.setup', ['authorized' => false, 'title' => t('setup.title')]);
    }

    public function check(Request $r)
    {
        abort_if((string) config('qlm.setup_key') === '', 404);
        $this->authorizeKey($r);
        $notice = null;
        $error = null;
        $bootLog = null;
        $handover = null;
        $testLog = null;
        $action = (string) $r->input('action');
        try {
            if ($action === 'migrate') {
                $done = (new Migrator)->run();
                Bootstrapper::refreshLegalDrafts();
                $notice = t('setup.migrated', ['count' => count($done)]);
            } elseif ($action === 'bootstrap') {
                $bootLog = app(Bootstrapper::class)->run(['email' => (string) $r->input('email'), 'penName' => (string) $r->input('penName'),
                    'birthDate' => (string) $r->input('birthDate'), 'organizer' => config('qlm.first_ustad.organizer'),
                    'extraRoles' => array_values(array_intersect((array) $r->input('extraRoles', []), Bootstrapper::EXTRA_ROLES))]);
                $sent = Bootstrapper::sendPasswordLink((string) $r->input('email'), function ($m) use (&$error) {
                    $error = $m;
                });
                $notice = t($sent ? 'setup.bootDone' : 'setup.bootDoneNoMail');
            } elseif ($action === 'superadmin') {
                $handover = app(SuperadminSetup::class)->run($r->input('superPen'), $r->input('superBirth'));
                $notice = t('setup.superDone', ['pen' => $handover['penName'], 'until' => Fmt::dateTime($handover['expiresAt'], 'd MMMM y HH:mm')]);
            } elseif ($action === 'testaccounts') {
                $testLog = app(TestAccounts::class)->run((string) $r->input('testList'));
                $notice = t('setup.testDone');
            } elseif ($action === 'testdelete') {
                if (trim((string) $r->input('testConfirm')) !== t('setup.testPhrase')) {
                    $error = t('setup.restoreConfirmWrong', ['phrase' => t('setup.testPhrase')]);
                } else {
                    $testLog = app(TestAccounts::class)->delete();
                    $notice = t('setup.testDeleteDone');
                }
            } elseif ($action === 'testmail') {
                $to = trim((string) $r->input('to'));
                if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    $error = t('setup.testMailBad');
                } elseif ((string) config('mail.default') === 'log') {
                    $error = t('setup.testMailLog');
                } else {
                    try {
                        app(Mailer::class)->send('email', $to, t('setup.testMailSubject'), t('setup.testMailBody', ['at' => Fmt::dateTime(Clock::now(), 'd MMMM y HH:mm')]));
                        $notice = t('setup.testMailSent', ['to' => $to, 'from' => (string) config('mail.from.address'),
                            'reply' => SmtpMailer::$lastReply ?? '-']);
                    } catch (Throwable $e) {
                        $error = t('setup.testMailFailed', ['message' => mb_substr($e->getMessage(), 0, 400)]);
                    }
                }
            } elseif ($action === 'backup') {
                @set_time_limit(0);
                $b = app(Backup::class)->dump();
                $notice = t('setup.backupDone', ['file' => $b['file'], 'rows' => $b['rows']]);
            } elseif ($action === 'rekey') {
                @set_time_limit(0);
                $notice = t('setup.rekeyDone', ['count' => array_sum(FieldRekey::run())]);
            } elseif ($action === 'restore') {
                if (trim((string) $r->input('confirm')) !== t('setup.restorePhrase')) {
                    $error = t('setup.restoreConfirmWrong', ['phrase' => t('setup.restorePhrase')]);
                } else {
                    @set_time_limit(0);
                    $file = Backup::path((string) $r->input('file'));
                    // Önce bugünkü durumun yedeği: yanlış dosya seçildiyse geri dönülebilir.
                    $before = app(Backup::class)->dump();
                    $res = app(Backup::class)->restore($file, DB::connection());
                    $notice = t('setup.restoreDone', ['file' => basename($file), 'rows' => $res['rows'], 'before' => $before['file']]);
                }
            }
        } catch (ApiError $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            $error = t('setup.actionFailed', ['message' => mb_substr($e->getMessage(), 0, 600)]);
        }

        return response()->view('system.setup', [
            'authorized' => true,
            'title' => t('setup.title'),
            'key' => (string) $r->input('key'),
            'checks' => self::checks(),
            'pending' => self::pending(),
            'booted' => Bootstrapper::done(),
            'bootLog' => $bootLog,
            'super' => self::pending() === [] && Bootstrapper::done() ? SuperadminSetup::status() : null,
            'superLink' => $handover['link'] ?? null,
            'testLog' => $testLog,
            'testCount' => self::pending() === [] && Bootstrapper::done() ? TestAccounts::count() : null,
            'loginCode' => (bool) config('qlm.login_code', true),
            'bootDefaults' => config('qlm.first_ustad'),
            'extraRoles' => Bootstrapper::EXTRA_ROLES,
            'backups' => Backup::files(),
            'mailLog' => MailLog::recent(),
            'suggest' => [
                'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
                'FIELD_KEYS' => '1:'.base64_encode(random_bytes(32)),
                'OIDC_PAIRWISE_SALT' => Secrets::newToken(),
                'YEDEK_ANAHTARI' => base64_encode(random_bytes(32)),
                'KURULUM_ANAHTARI' => Secrets::newToken(),
            ],
            'notice' => $notice,
            'error' => $error,
        ]);
    }

    private function authorizeKey(Request $r): void
    {
        $key = 'kurulum:'.(ClientIp::of($r) ?? 'x');
        if (RateLimiter::tooManyAttempts($key, 5)) {
            abort(429);
        }
        if (! hash_equals((string) config('qlm.setup_key'), (string) $r->input('key'))) {
            RateLimiter::hit($key, 60);
            abort(response()->view('system.setup', ['authorized' => false, 'title' => t('setup.title'), 'wrong' => true], 403));
        }
    }

    /** @return list<array{label:string, state:string, note?:string}> */
    public static function checks(): array
    {
        $c = [];
        $c[] = ['label' => t('setup.checkPhp', ['version' => PHP_VERSION]), 'state' => PHP_VERSION_ID >= 80300 ? 'ok' : 'missing'];
        foreach (['pdo_mysql', 'zlib', 'mbstring', 'openssl', 'intl', 'sodium', 'curl', 'fileinfo', 'ctype', 'tokenizer', 'xml', 'json'] as $ext) {
            $c[] = ['label' => t('setup.checkExt', ['name' => $ext]), 'state' => extension_loaded($ext) ? 'ok' : 'missing'];
        }
        foreach (['storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache'] as $p) {
            $c[] = ['label' => t('setup.checkWritable', ['path' => $p]), 'state' => is_writable(base_path($p)) ? 'ok' : 'missing'];
        }
        $c[] = ['label' => t('setup.checkAppKey'), 'state' => config('app.key') ? 'ok' : 'missing'];
        $c[] = ['label' => t('setup.checkFieldKeys'), 'state' => config('qlm.field_keys') ? 'ok' : (config('qlm.production') ? 'missing' : 'warn')];
        try {
            $v = DB::selectOne('SELECT VERSION() AS v')->v;
            $c[] = ['label' => t('setup.checkDb', ['version' => $v]), 'state' => 'ok'];
            $col = (new Migrator)->collation();
            $c[] = ['label' => t('setup.checkCollation', ['name' => $col]), 'state' => $col === 'utf8mb4_unicode_ci' ? 'warn' : 'ok',
                'note' => $col === 'utf8mb4_unicode_ci' ? t('setup.checkCollationWeak') : null];
            $c[] = ['label' => t('setup.checkTrigger'), 'state' => self::canCreateTrigger() ? 'ok' : 'missing', 'note' => self::canCreateTrigger() ? null : t('setup.checkTriggerFail')];
        } catch (Throwable) {
            $c[] = ['label' => t('setup.checkDbFail'), 'state' => 'missing'];
        }
        $prod = (bool) config('qlm.production');
        $c[] = ['label' => t('setup.checkUrl', ['url' => (string) config('app.url')]),
            'state' => str_starts_with((string) config('app.url'), 'https://') ? 'ok' : ($prod ? 'missing' : 'warn'), 'note' => t('setup.checkUrlNote')];
        $c[] = ['label' => t('setup.checkDebug'), 'state' => config('app.debug') ? ($prod ? 'missing' : 'warn') : 'ok'];
        $c[] = ['label' => t('setup.checkOidc'), 'state' => config('qlm.oidc_pairwise_salt') ? 'ok' : ($prod ? 'missing' : 'warn'), 'note' => t('setup.checkOidcNote')];
        $c[] = ['label' => t('setup.checkBackupKey'), 'state' => self::backupKeyOk() ? 'ok' : ($prod ? 'missing' : 'warn'), 'note' => t('setup.checkBackupKeyNote')];
        $c[] = ['label' => t(config('qlm.registration') === 'open' ? 'setup.checkRegOpen' : 'setup.checkRegInvite'), 'state' => 'ok'];
        $mailer = (string) config('mail.default');
        $c[] = ['label' => t('setup.checkMail', ['mailer' => $mailer]), 'state' => $mailer === 'log' ? (config('qlm.production') ? 'missing' : 'warn') : 'ok',
            'note' => $mailer === 'log' ? t('setup.checkMailLog') : null];
        if ($mailer !== 'log') {
            $c[] = self::mailFromCheck();
        }
        $c[] = self::taskCheck('yedek', 26 * 3600, 'setup.checkBackup', 'setup.checkBackupNever');
        $c[] = BackupDrill::configured() ? self::taskCheck('yedek-deneme', 8 * 86400, 'setup.checkDrill', 'setup.checkDrillNever')
            : ['label' => t('setup.checkDrillOff'), 'state' => 'warn', 'note' => t('setup.checkDrillOffNote')];
        $hb = TaskRunner::lastHeartbeat();
        if ($hb) {
            $ago = Clock::now()->getTimestamp() - $hb->getTimestamp();
            $c[] = ['label' => t('setup.checkCron', ['ago' => gmdate('H:i', $hb->getTimestamp()).' UTC']), 'state' => $ago < 300 ? 'ok' : 'warn'];
        } else {
            $c[] = ['label' => t('setup.checkCronNever'), 'state' => 'warn'];
        }

        return $c;
    }

    /**
     * Gönderen adresi: varsayılan (example.com) kalmışsa ya da SMTP kullanıcısının alanından farklıysa alıcı sunucular
     * (özellikle Yahoo, Outlook) iletiyi SPF/DKIM/DMARC uyuşmazlığıyla reddedebilir ya da gereksiz klasörüne atar.
     * Parola gösterilmez; yalnızca sunucu, kapı ve adresler.
     *
     * @return array{label:string, state:string, note:?string}
     */
    private static function mailFromCheck(): array
    {
        $from = strtolower((string) config('mail.from.address'));
        $user = strtolower((string) config('mail.mailers.smtp.username'));
        $fromDomain = str_contains($from, '@') ? substr($from, strrpos($from, '@') + 1) : '';
        $userDomain = str_contains($user, '@') ? substr($user, strrpos($user, '@') + 1) : '';
        $label = t('setup.checkMailFrom', ['from' => $from ?: '-', 'host' => (string) config('mail.mailers.smtp.host'),
            'port' => (string) config('mail.mailers.smtp.port')]);
        if ($fromDomain === '' || $fromDomain === 'example.com') {
            return ['label' => $label, 'state' => 'missing', 'note' => t('setup.checkMailFromDefault')];
        }
        if ($userDomain !== '' && $userDomain !== $fromDomain) {
            return ['label' => $label, 'state' => 'warn', 'note' => t('setup.checkMailFromMismatch', ['user' => $userDomain, 'from' => $fromDomain])];
        }

        return ['label' => $label, 'state' => 'ok', 'note' => t('setup.checkMailFromNote', ['domain' => $fromDomain])];
    }

    private static function backupKeyOk(): bool
    {
        try {
            Backup::key();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Arka plan işinin son başarılı çalışması; hata varsa notta. */
    private static function taskCheck(string $name, int $maxAge, string $label, string $never): array
    {
        try {
            $t = DB::table('task_runs')->where('name', $name)->first(['last_ok_at', 'last_error']);
        } catch (Throwable) {
            $t = null;
        }
        $ok = $t?->last_ok_at ? Clock::parse($t->last_ok_at) : null;
        if (! $ok) {
            return ['label' => t($never), 'state' => 'warn', 'note' => $t?->last_error ? mb_substr($t->last_error, 0, 300) : null];
        }
        $fresh = Clock::now()->getTimestamp() - $ok->getTimestamp() < $maxAge;

        return ['label' => t($label, ['at' => Fmt::dateTime($ok, 'd MMMM y HH:mm')]), 'state' => $fresh && ! $t->last_error ? 'ok' : 'warn',
            'note' => $t->last_error ? mb_substr($t->last_error, 0, 300) : null];
    }

    /** Tetikleyici oluşturma yetkisini geçici bir tabloyla dener. */
    public static function canCreateTrigger(): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        // Ayrı bağlantı: DDL örtük COMMIT yapar; açık bir işlem (sınamalar) varsa onu bitirmesin.
        config(['database.connections.qlm_probe' => config('database.connections.'.config('database.default'))]);
        $db = DB::connection('qlm_probe');
        try {
            $db->statement('CREATE TABLE IF NOT EXISTS qlm_trigger_probe (id INT PRIMARY KEY) ENGINE=InnoDB');
            $db->unprepared('DROP TRIGGER IF EXISTS qlm_trigger_probe_t');
            $db->unprepared("CREATE TRIGGER qlm_trigger_probe_t BEFORE UPDATE ON qlm_trigger_probe FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'probe'");
            $db->unprepared('DROP TRIGGER qlm_trigger_probe_t');
            $ok = true;
        } catch (Throwable) {
            $ok = false;
        } finally {
            try {
                $db->statement('DROP TABLE IF EXISTS qlm_trigger_probe');
            } catch (Throwable) {
            }
            DB::purge('qlm_probe');
        }

        return $ok;
    }

    /** @return list<string>|null */
    private static function pending(): ?array
    {
        try {
            return (new Migrator)->pending();
        } catch (Throwable) {
            return null;
        }
    }
}
