<?php

namespace App\Modules\Notify;

use App\Mail\Mailer;
use App\Modules\Reader\ReaderBase;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * O-13 bildirim merkezi ve D6 bildirim üretimi (notify.service.ts). Uygulama içi bildirim hemen görünür; anlık
 * bildirim ve e-posta kuyruğa yazılır, sessiz saatlere göre ertelenir, dispatchDue ile kademeli gönderilir.
 * Aynı olay için çift bildirim üretilmez (notifications_dedupe_idx).
 */
class NotifyService
{
    public function __construct(private readonly Mailer $mailer) {}

    /** Bildirimin gideceği ekran; bilinmeyen tür için null (bildirim yalnızca okundu olur). */
    public static function target(string $kind, array $p): ?string
    {
        $w = $p['workId'] ?? null;
        $n = $p['partNo'] ?? null;

        return match (true) {
            $kind === 'new_part' && $w && $n => href('O-06', ['workId' => $w, 'partNo' => $n]),
            $kind === 'list_entry' && $w, $kind === 'work_ended' && $w, $kind === 'critique' && $w => href('O-05', ['workId' => $w]),
            $kind === 'schedule_failed' && $w && $n => href('S-04', ['workId' => $w, 'partNo' => $n]),
            $kind === 'comment_reply' && $w && $n => href('O-06', ['workId' => $w, 'partNo' => $n]).'#yorumlar',
            in_array($kind, ['decision', 'changes_requested', 'appeal_result'], true) && $w && $n => href('S-06', ['workId' => $w, 'partNo' => $n]),
            in_array($kind, ['appeal_result', 'result'], true) && $w => href('S-13', ['workId' => $w]),
            $kind === 'judging' => ($p['to'] ?? null) === 'K-09' ? href('K-09') : href('J-02'),
            $kind === 'workshop' => href('O-17'),
            $kind === 'application' => ($p['to'] ?? null) === 'Y-13' ? href('Y-13') : href('S-12'),
            $kind === 'anthology' && isset($p['invitationId']) => href('S-14', ['invitationId' => $p['invitationId']]),
            $kind === 'little_pens' => href('V-05'),
            $kind === 'shift' => href('Y-11'),
            $kind === 'translation' && $w => href('S-16', ['workId' => $w]),
            // Ortak eser: sorumlu yazara giden haberler (kabul, ret, ayrılma) S-19'a, katkıcıya gidenler S-20'ye.
            $kind === 'co_work' && $w && in_array($p['event'] ?? '', ['accepted', 'declined', 'left'], true) => href('S-19', ['workId' => $w]),
            $kind === 'co_work' => href('S-20'),
            $kind === 'connection' => href('H-17'),
            $kind === 'guardian_request' => ($p['to'] ?? null) === 'V-03' ? href('V-03') : href('H-05'),
            $kind === 'announcement' => href('O-01'),
            // Bekleme listesindeki eser talebi: sihirbaz eski talebin seçimleriyle açılır (WorkStartWaitlist).
            $kind === 'work_start_open' && isset($p['requestId']) => href('S-02', [], ['talep' => $p['requestId']]),
            default => null,
        };
    }

    private static function strings(mixed $payload): array
    {
        $a = is_string($payload) ? (json_decode($payload, true) ?: []) : (array) $payload;

        return array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $a);
    }

    public function list(string $accountId): array
    {
        $items = DB::table('notifications')->where('account_id', $accountId)->where('channel', 'in_app')
            ->where('scheduled_for', '<=', Clock::db())->orderByDesc('scheduled_for')->limit(100)
            ->get(['id', 'kind', 'payload', 'scheduled_for', 'read_at'])
            ->map(function ($r) {
                $params = self::strings($r->payload);

                return ['id' => $r->id, 'kind' => $r->kind, 'params' => $params, 'createdAt' => Clock::parse($r->scheduled_for),
                    'read' => $r->read_at !== null, 'href' => self::target($r->kind, $params)];
            })->all();

        return ['items' => $items, 'unread' => count(array_filter($items, fn ($i) => ! $i['read']))];
    }

    public function unread(string $accountId): int
    {
        return DB::table('notifications')->where('account_id', $accountId)->where('channel', 'in_app')
            ->whereNull('read_at')->where('scheduled_for', '<=', Clock::db())->count();
    }

    /** Bildirimi okundu yapar ve gideceği ekranı döner. Başkasının bildirimi: null. */
    public function open(string $accountId, string $id): ?string
    {
        if (! Secrets::isUuid($id)) {
            return null;
        }
        $row = DB::table('notifications')->where('id', $id)->where('account_id', $accountId)->first(['kind', 'payload', 'read_at']);
        if (! $row) {
            return null;
        }
        if ($row->read_at === null) {
            DB::table('notifications')->where('id', $id)->whereNull('read_at')->update(['read_at' => Clock::db()]);
        }

        return self::target($row->kind, self::strings($row->payload));
    }

    public function readAll(string $accountId): void
    {
        DB::table('notifications')->where('account_id', $accountId)->where('channel', 'in_app')->whereNull('read_at')
            ->update(['read_at' => Clock::db()]);
    }

    /**
     * Yeni bölüm yayımlandığında takipçilere bildirim. Yayın hattı (P4) bölüm yayımlanınca çağırır. Tekrar çağrılsa
     * çift bildirim üretmez. Eserin düzeyi sonradan yükseldiyse yaşı yetmeyen takipçiye başlık gitmez.
     */
    public function notifyNewPart(string $partId): int
    {
        $part = DB::table('reader_parts')->where('part_id', $partId)->first(['work_id', 'part_no', 'work_title', 'pen_name', 'level_code']);
        if (! $part) {
            return 0;
        }
        $minAge = in_array($part->level_code, ['university', 'adult'], true) ? 18 : (int) DB::table('levels')->where('code', $part->level_code)->value('reader_min_age');
        $followers = DB::table('follows')->join('accounts', 'accounts.id', '=', 'follows.account_id')
            ->where('follows.work_id', $part->work_id)->where('follows.notify', true)->where('accounts.status', 'active')
            ->get(['follows.account_id', 'accounts.timezone', 'accounts.birth_date'])
            ->filter(fn ($f) => ReaderBase::age($f->birth_date) >= $minAge);
        if ($followers->isEmpty()) {
            return 0;
        }
        $ids = $followers->pluck('account_id');
        $prefs = DB::table('notification_preferences')->where('kind', 'new_part')->whereIn('account_id', $ids)->get()->keyBy('account_id');
        $sets = DB::table('notification_settings')->whereIn('account_id', $ids)->get()->keyBy('account_id');
        $payload = json_encode(['workId' => $part->work_id, 'partNo' => (int) $part->part_no, 'workTitle' => $part->work_title,
            'penName' => $part->pen_name], JSON_UNESCAPED_UNICODE);
        $now = Clock::now();
        $rows = [];
        foreach ($followers as $f) {
            $pref = $prefs[$f->account_id] ?? null;
            $set = $sets[$f->account_id] ?? null;
            $rows = [...$rows, ...$this->channelRows($f->account_id, 'new_part', $payload, 'part:'.$partId, $now,
                self::afterQuiet($now, $set?->quiet_from, $set?->quiet_to, $f->timezone), $pref, true)];
        }
        $n = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $n += DB::table('notifications')->insertOrIgnore($chunk);
        }

        return $n;
    }

    /**
     * Yazara ya da okura tek bildirim (karar, yanıt, sonuç…). Uygulama içi bildirim hemen görünür (kapatılamaz
     * türler için her zaman); anlık bildirim tercihe ve sessiz saate göre kuyruğa yazılır. $notBefore: ileri tarihli ilan.
     */
    public function notifyDecision(string $accountId, string $kind, array $payload, string $dedupeKey, ?DateTimeImmutable $notBefore = null): void
    {
        $acc = DB::table('accounts')->where('id', $accountId)->first(['timezone']);
        if (! $acc) {
            return;
        }
        $set = DB::table('notification_settings')->where('account_id', $accountId)->first();
        $pref = DB::table('notification_preferences')->where('account_id', $accountId)->where('kind', $kind)->first();
        $real = Clock::now();
        $now = $notBefore && $notBefore > $real ? $notBefore : $real;
        DB::table('notifications')->insertOrIgnore($this->channelRows($accountId, $kind, json_encode($payload, JSON_UNESCAPED_UNICODE),
            $dedupeKey, $now, self::afterQuiet($now, $set?->quiet_from, $set?->quiet_to, $acc->timezone), $pref, false));
    }

    private function channelRows(string $accountId, string $kind, string $payload, string $dedupe, DateTimeImmutable $now,
        DateTimeImmutable $later, ?object $pref, bool $inAppOptional): array
    {
        $base = ['account_id' => $accountId, 'kind' => $kind, 'payload' => $payload, 'dedupe_key' => $dedupe];
        $rows = [];
        if (! $inAppOptional || ($pref?->in_app ?? true)) {
            $rows[] = [...$base, 'id' => Secrets::uuid(), 'channel' => 'in_app', 'scheduled_for' => Clock::db($now), 'sent_at' => Clock::db($now)];
        }
        if ($pref?->push ?? true) {
            $rows[] = [...$base, 'id' => Secrets::uuid(), 'channel' => 'push', 'scheduled_for' => Clock::db($later), 'sent_at' => null];
        }
        if ($pref?->email ?? false) {
            $rows[] = [...$base, 'id' => Secrets::uuid(), 'channel' => 'email', 'scheduled_for' => Clock::db($later), 'sent_at' => null];
        }

        return $rows;
    }

    /**
     * Takip edilen eser tamamlandı, geri çekildi ya da kaldırıldı: tek bilgi bildirimi, takip kapanır.
     * $workTitle çağıran tarafından verilir (eser artık okur görünümünde olmayabilir).
     */
    public function closeFollows(string $workId, string $workTitle, string $reason): void
    {
        DB::transaction(function () use ($workId, $workTitle, $reason) {
            $f = DB::table('follows')->where('work_id', $workId)->pluck('account_id');
            if ($f->isEmpty()) {
                return;
            }
            $payload = json_encode(['workId' => $workId, 'workTitle' => $workTitle, 'reason' => $reason], JSON_UNESCAPED_UNICODE);
            DB::table('notifications')->insertOrIgnore($f->map(fn ($a) => ['id' => Secrets::uuid(), 'account_id' => $a,
                'kind' => 'work_ended', 'channel' => 'in_app', 'payload' => $payload, 'scheduled_for' => Clock::db(),
                'sent_at' => Clock::db(), 'dedupe_key' => "end:{$workId}:{$reason}"])->all());
            DB::table('follows')->where('work_id', $workId)->delete();
        });
    }

    /** Sessiz saat içindeyse bildirimin gönderileceği an (sessiz saatin bitişi); değilse şimdi. */
    public static function afterQuiet(DateTimeImmutable $now, ?string $from, ?string $to, ?string $tz): DateTimeImmutable
    {
        if (! $from || ! $to) {
            return $now;
        }
        $mins = fn (string $hhmm) => (int) substr($hhmm, 0, 2) * 60 + (int) substr($hhmm, 3, 2);
        $local = $now->setTimezone(new DateTimeZone($tz ?: 'Europe/Istanbul'));
        $m = (int) $local->format('G') * 60 + (int) $local->format('i');
        $f = $mins($from);
        $t = $mins($to);
        $quiet = $f <= $t ? ($m >= $f && $m < $t) : ($m >= $f || $m < $t);
        if (! $quiet) {
            return $now;
        }
        $wait = (($t - $m + 1440) % 1440) ?: 1440;
        $floor = intdiv($now->getTimestamp(), 60) * 60;

        return (new DateTimeImmutable('@'.($floor + $wait * 60)))->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * Kuyruktan vadesi gelen anlık bildirim ve e-postaları kademeli gönderir (her çağrıda en çok $limit). Çocuk hesabında
     * günlük sınır dolmuşsa kalan bildirimler ertesi güne bırakılır. Anlık bildirim sağlayıcısı yok: günlüğe yazılır.
     * E-posta P9'da SMTP ile gider; şimdilik Mailer (geliştirmede günlüğe yazar).
     */
    public function dispatchDue(int $limit = 200): int
    {
        $due = DB::table('notifications')->whereNull('sent_at')->whereIn('channel', ['push', 'email'])
            ->where('scheduled_for', '<=', Clock::db())->orderBy('scheduled_for')->limit($limit)
            ->get(['id', 'account_id', 'channel', 'kind', 'payload']);
        $sent = 0;
        $startOfDay = Clock::now()->setTime(0, 0);
        foreach ($due as $n) {
            if ($n->channel === 'push') {
                $cap = DB::table('notification_settings')->where('account_id', $n->account_id)->value('daily_push_limit');
                if ($cap !== null && DB::table('notifications')->where('account_id', $n->account_id)->where('channel', 'push')
                    ->where('sent_at', '>=', Clock::db($startOfDay))->count() >= (int) $cap) {
                    DB::table('notifications')->where('id', $n->id)->update(['scheduled_for' => Clock::db($startOfDay->modify('+1 day'))]);

                    continue;
                }
                Log::info("bildirim push → {$n->account_id} · {$n->kind}");
            } else {
                $to = DB::table('accounts')->where('id', $n->account_id)->value('email');
                if ($to && $n->kind === 'work_start_open') {
                    $p = self::strings($n->payload);
                    $this->mailer->send('email', $to, t('api.notify.workStartSubject', ['language' => $p['language'] ?? '']),
                        t('api.notify.workStartBody', ['language' => $p['language'] ?? '', 'title' => $p['title'] ?? '',
                            'link' => url((string) self::target($n->kind, $p))]));
                } elseif ($to) {
                    $this->mailer->send('email', $to, t('api.notify.emailSubject'), t('api.notify.emailBody', ['link' => url(href('O-13'))]));
                }
            }
            DB::table('notifications')->where('id', $n->id)->update(['sent_at' => Clock::db()]);
            $sent++;
        }

        return $sent;
    }
}
