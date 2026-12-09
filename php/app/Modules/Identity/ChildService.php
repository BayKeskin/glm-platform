<?php

namespace App\Modules\Identity;

use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * V-02 çocuk etkinliği (child.service.ts). Veli yalnızca gönderilmiş metinleri görür, taslağı görmez. Ayarlar: günlük
 * okuma süresi, sessiz saatler, yorum yazma izni. Veli hesabı dondurabilir (askı; okuma açık, yazma kapalı) ve
 * dondurmayı kaldırabilir; yaptırımla askıya alınmış hesap veli eliyle açılmaz. Dondurma bağ başınadır: öbür veli de
 * dondurduysa hesap askıda kalır.
 */
class ChildService
{
    public function __construct(private readonly GuardianService $guardian) {}

    private static function short(?string $s, int $n = 280): string
    {
        return $s !== null && mb_strlen($s) > $n ? mb_substr($s, 0, $n).'…' : (string) $s;
    }

    private static function ageGroup(string $birth): string
    {
        $a = ReaderBase::age($birth);

        return $a < 14 ? '10-13' : ($a < 18 ? '14-17' : '18+');
    }

    public function page(string $me, string $linkId): array
    {
        $l = $this->guardian->ownedLink($me, $linkId);
        $child = $l->child_account_id;
        $acc = DB::table('accounts')->join('regions', 'regions.code', '=', 'accounts.region_code')->where('accounts.id', $child)
            ->first(['accounts.status', 'accounts.birth_date', 'regions.child_daily_read_minutes']);
        $frozen = DB::table('guardian_links')->where('id', $l->id)->value('frozen_at');
        // Taslak ve zamanlanmış (henüz gönderilmemiş) bölümler veliye görünmez
        $works = DB::table('works as w')->join('work_parts as p', 'p.work_id', '=', 'w.id')->where('w.author_account_id', $child)
            ->whereNotIn('p.status', ['draft', 'scheduled'])->orderByDesc('w.created_at')->orderBy('p.part_no')
            ->select(['w.id', 'w.title', 'p.part_no', 'p.status'])
            ->selectRaw('(SELECT d.note_to_author FROM review_decisions d JOIN submissions s ON s.id = d.submission_id WHERE s.part_id = p.id ORDER BY d.created_at DESC LIMIT 1) AS note')
            ->get();
        $comments = fn () => DB::table('comments as c')->join('work_parts as p', 'p.id', '=', 'c.part_id')->join('works as w', 'w.id', '=', 'p.work_id');
        $received = $comments()->where('w.author_account_id', $child)->where('c.status', 'published')->orderByDesc('c.created_at')->limit(20)
            ->get(['w.title', 'c.liked_aspect', 'c.improvable_aspect', 'c.created_at']);
        $written = $comments()->where('c.author_account_id', $child)->orderByDesc('c.created_at')->limit(20)
            ->get(['w.title', 'c.liked_aspect', 'c.improvable_aspect', 'c.status', 'c.created_at']);
        $today = Clock::istanbul();
        $d7 = $today->modify('-6 days')->format('Y-m-d');
        $d30 = $today->modify('-29 days')->format('Y-m-d');
        $reading = DB::table('reader_daily_activity')->where('account_id', $child)
            ->selectRaw('COALESCE(SUM(CASE WHEN activity_date >= ? THEN active_seconds ELSE 0 END), 0) AS s7', [$d7])
            ->selectRaw('COALESCE(SUM(CASE WHEN activity_date >= ? THEN active_seconds ELSE 0 END), 0) AS s30', [$d30])
            ->selectRaw('COALESCE(SUM(CASE WHEN activity_date >= ? AND active_seconds > 0 THEN 1 ELSE 0 END), 0) AS d30', [$d30])->first();
        $workshops = DB::table('workshop_registrations as r')->join('workshops as w', 'w.id', '=', 'r.workshop_id')->where('r.account_id', $child)
            ->where('r.status', '!=', 'cancelled')->orderByDesc('w.starts_at')->limit(20)->get(['w.title', 'w.starts_at', 'w.status', 'r.status as reg']);
        $sanctions = DB::table('sanctions')->where('account_id', $child)->whereNull('lifted_at')->orderByDesc('starts_at')
            ->get(['kind', 'note_to_account', 'starts_at', 'ends_at']);
        $settings = DB::table('notification_settings')->where('account_id', $child)->first();
        $byWork = [];
        foreach ($works as $r) {
            $byWork[$r->id] ??= ['workId' => $r->id, 'title' => $r->title, 'parts' => []];
            $byWork[$r->id]['parts'][] = ['partNo' => (int) $r->part_no, 'status' => $r->status, 'editorNote' => $r->note];
        }
        $text = fn ($c) => self::short(implode(' · ', array_filter([$c->liked_aspect, $c->improvable_aspect])));

        return ['linkId' => $l->id, 'penName' => $l->pen_name, 'ageGroup' => self::ageGroup($acc->birth_date),
            'status' => $acc->status === 'active' ? 'active' : ($acc->status === 'suspended' ? 'suspended' : 'setting_up'),
            'frozen' => (bool) $frozen, 'works' => array_values($byWork),
            'commentsReceived' => $received->map(fn ($c) => ['workTitle' => $c->title, 'body' => $text($c), 'createdAt' => Clock::parse($c->created_at)])->all(),
            'commentsWritten' => $written->map(fn ($c) => ['workTitle' => $c->title, 'body' => $text($c), 'status' => $c->status,
                'createdAt' => Clock::parse($c->created_at)])->all(),
            'reading' => ['minutesLast7Days' => (int) round($reading->s7 / 60), 'minutesLast30Days' => (int) round($reading->s30 / 60),
                'daysLast30' => (int) $reading->d30],
            'workshops' => $workshops->map(fn ($w) => ['title' => $w->title, 'startsAt' => Clock::parse($w->starts_at),
                'status' => $w->status === 'scheduled' ? $w->reg : $w->status])->all(),
            'sanctions' => $sanctions->map(fn ($s) => ['kind' => $s->kind, 'note' => $s->note_to_account, 'startsAt' => Clock::parse($s->starts_at),
                'endsAt' => Clock::parse($s->ends_at)])->all(),
            'settings' => ['dailyMinutes' => $settings?->daily_read_minutes === null ? null : (int) $settings->daily_read_minutes,
                'regionDailyMinutes' => $acc->child_daily_read_minutes === null ? null : (int) $acc->child_daily_read_minutes,
                'quietFrom' => $settings?->quiet_from ? substr($settings->quiet_from, 0, 5) : null,
                'quietTo' => $settings?->quiet_to ? substr($settings->quiet_to, 0, 5) : null,
                'commentsAllowed' => $settings ? (bool) $settings->comments_allowed : true]];
    }

    /** Gövde: dailyMinutes (10–600 ya da boş), quietFrom, quietTo (SS:DD, ikisi birlikte), commentsAllowed. */
    public function saveSettings(string $me, string $linkId, array $b): void
    {
        $l = $this->guardian->ownedLink($me, $linkId);
        $f = [];
        $min = $b['dailyMinutes'] ?? null;
        $min = $min === null || $min === '' ? null : (ctype_digit((string) $min) && (int) $min >= 10 && (int) $min <= 600 ? (int) $min : ($f['dailyMinutes'] = t('api.child.minutesField')));
        $time = fn ($v) => $v === null || $v === '' ? null : (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v) ? (string) $v : false);
        $from = $time($b['quietFrom'] ?? null);
        $to = $time($b['quietTo'] ?? null);
        if ($from === false) {
            $f['quietFrom'] = t('api.child.timeField');
        }
        if ($to === false) {
            $f['quietTo'] = t('api.child.timeField');
        }
        if (! $f && ($from === null) !== ($to === null)) {
            $f['quietTo'] = t('api.child.quietBoth');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), $f);
        }
        $vals = ['daily_read_minutes' => $min, 'quiet_from' => $from, 'quiet_to' => $to, 'comments_allowed' => (bool) ($b['commentsAllowed'] ?? false)];
        DB::table('notification_settings')->upsert([['account_id' => $l->child_account_id, ...$vals]], ['account_id'], array_keys($vals));
    }

    public function freeze(string $me, string $linkId, bool $frozen): void
    {
        $l = $this->guardian->ownedLink($me, $linkId);
        DB::transaction(function () use ($l, $frozen) {
            // Aynı çocuğun bütün veli bağları kilitlenir: iki velinin eşzamanlı işlemi sırayla işlenir
            $links = DB::table('guardian_links')->where('child_account_id', $l->child_account_id)->orderBy('id')->lockForUpdate()
                ->get(['id', 'frozen_at', 'status']);
            $mine = $links->firstWhere('id', $l->id);
            if (! $frozen && ! $mine?->frozen_at) {
                return;
            }
            DB::table('guardian_links')->where('id', $l->id)->update(['frozen_at' => $frozen ? Clock::db() : null]);
            if ($frozen) {
                DB::table('accounts')->where('id', $l->child_account_id)->where('status', 'active')->update(['status' => 'suspended']);

                return;
            }
            // Öbür veli de dondurduysa hesap askıda kalır
            if ($links->contains(fn ($x) => $x->id !== $l->id && $x->status === 'approved' && $x->frozen_at)) {
                return;
            }
            // Yaptırımla askıya alınmış hesap veli eliyle açılmaz
            $now = Clock::db();
            $sanctioned = DB::table('sanctions')->where('account_id', $l->child_account_id)->where('kind', 'suspension')->whereNull('lifted_at')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))->exists();
            if ($sanctioned) {
                throw ApiError::make(409, 'sanctioned', t('api.child.sanctioned'));
            }
            DB::table('accounts')->where('id', $l->child_account_id)->where('status', 'suspended')->update(['status' => 'active']);
        });
    }
}
