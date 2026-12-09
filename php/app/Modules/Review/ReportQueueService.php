<?php

namespace App\Modules\Review;

use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Y-08 şikâyet kuyruğu (report-queue.service.ts, C6). Aynı içeriğe gelen açık şikâyetler tek dosyada birleşir; eşik
 * aşılırsa öncelik yükselir ama içerik kendiliğinden kaldırılmaz (toplu şikâyet kampanyasına karşı). Çocuk güvenliği
 * şikâyetleri en üsttedir ve koruma sorumlusuna da gider (şikâyet anında). Şikâyet edenin kimliği ekranda yoktur;
 * yalnızca kötüye kullanım ipucu (reddedilmiş şikâyet sayısı) görünür. Sonuç birleşik dosyadaki bütün açık şikâyetlere uygulanır.
 */
class ReportQueueService
{
    public const SUBJECTS = ['part', 'comment', 'work', 'profile', 'critique'];

    public const OUTCOMES = ['dismissed', 'removed', 'changes_requested', 'board', 'legal'];

    private const PRIORITY = ['child_safety' => 0, 'high' => 1, 'normal' => 2];

    public function __construct(private readonly ReviewBase $base, private readonly ContentActions $actions, private readonly NotifyService $notify) {}

    public function queue(string $me): array
    {
        $this->base->need($me, 'editor', 'coordinator');
        $rules = $this->base->season()['rules'];
        $rows = DB::table('reports')->whereIn('status', ['open', 'reviewing'])->whereNull('outcome')->orderBy('created_at')->limit(1000)
            ->get(['subject_type', 'subject_id', 'reason', 'detail', 'created_at', 'reporter_account_id']);
        $reporters = $rows->pluck('reporter_account_id')->filter()->unique()->values()->all();
        $dm = $reporters ? DB::table('reports')->whereIn('reporter_account_id', $reporters)->where('status', 'dismissed')
            ->groupBy('reporter_account_id')->selectRaw('reporter_account_id, COUNT(*) AS n')->pluck('n', 'reporter_account_id') : collect();
        $items = [];
        foreach ($rows->groupBy(fn ($r) => "{$r->subject_type}:{$r->subject_id}") as $g) {
            $first = $g->first();
            if ($this->conflicted($me, $this->ownerOf($first->subject_type, $first->subject_id))) {
                continue;
            }
            $child = $g->contains('reason', 'child_safety');
            $top = $g->countBy('reason')->sortDesc()->keys()->first() ?? $first->reason;
            $flagged = $g->pluck('reporter_account_id')->filter()->unique()->map(fn ($id) => (int) ($dm[$id] ?? 0))
                ->filter(fn ($n) => $n >= $rules['reportAbuseDismissed'])->values();
            $info = $this->describe($first->subject_type, $first->subject_id);
            $items[] = ['subjectType' => $first->subject_type, 'subjectId' => $first->subject_id, 'reason' => $child ? 'child_safety' : $top,
                'count' => $g->count(), 'firstAt' => Clock::parse($first->created_at),
                'priority' => $child ? 'child_safety' : ($g->count() >= $rules['reportPriorityCount'] ? 'high' : 'normal'),
                ...$info, 'details' => $g->pluck('detail')->filter()->values()->all(),
                'abuseHint' => $flagged->isNotEmpty() ? ['reporters' => $flagged->count(), 'dismissed' => $flagged->max()] : null];
        }
        usort($items, fn ($a, $b) => self::PRIORITY[$a['priority']] <=> self::PRIORITY[$b['priority']] ?: $a['firstAt'] <=> $b['firstAt']);

        return ['items' => $items];
    }

    /** Dosyanın başlığı, kısa alıntısı ve (bölümse) Y-02'de açılacak gönderim. */
    private function describe(string $type, string $id): array
    {
        $clip = fn (?string $t) => $t ? (mb_strlen($t) > 240 ? mb_substr($t, 0, 240).'…' : $t) : null;
        if ($type === 'part') {
            $p = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->leftJoin('part_revisions as r', 'r.id', '=', 'p.published_revision_id')
                ->where('p.id', $id)->first(['w.title', 'p.part_no', 'p.published_revision_id', 'r.body_text']);
            $sub = $p?->published_revision_id ? DB::table('submissions')->where('revision_id', $p->published_revision_id)->value('id') : null;

            return ['subject' => $p ? "{$p->title} · {$p->part_no}" : '', 'excerpt' => $clip($p?->body_text), 'submissionId' => $sub];
        }
        if ($type === 'comment') {
            $c = DB::table('comments as c')->join('work_parts as p', 'p.id', '=', 'c.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                ->where('c.id', $id)->first(['w.title', 'p.part_no', 'c.liked_aspect', 'c.improvable_aspect', 'c.reply_body']);

            return ['subject' => $c ? "{$c->title} · {$c->part_no}" : '',
                'excerpt' => $c ? $clip(implode(' / ', array_filter([$c->liked_aspect, $c->improvable_aspect, $c->reply_body]))) : null,
                'submissionId' => null];
        }
        if ($type === 'work') {
            return ['subject' => (string) DB::table('works')->where('id', $id)->value('title'), 'excerpt' => null, 'submissionId' => null];
        }

        return ['subject' => (string) DB::table('profiles')->where('account_id', $id)->value('pen_name'), 'excerpt' => null, 'submissionId' => null];
    }

    /** Şikâyet edilen içeriğin sahibi (bölüm, eser, yorum yazarı ya da profil). */
    private function ownerOf(string $type, string $id): ?string
    {
        return match ($type) {
            'part' => DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->where('p.id', $id)->value('w.author_account_id'),
            'work' => DB::table('works')->where('id', $id)->value('author_account_id'),
            'comment' => DB::table('comments')->where('id', $id)->value('author_account_id'),
            'profile' => $id,
            default => null,
        };
    }

    /** Görevli kendi içeriği ya da çıkar çatışması beyan ettiği kişinin içeriği hakkındaki şikâyeti sonuçlandıramaz. */
    private function conflicted(string $me, ?string $owner): bool
    {
        return $owner !== null && ($owner === $me || DB::table('conflict_declarations')->where('declarer_account_id', $me)
            ->where('reason', '!=', 'none')->where('subject_account_id', $owner)->exists());
    }

    /** @param array{subjectType?:string, subjectId?:string, outcome?:string, reason?:string, replyToReporter?:?string} $b */
    public function resolve(string $me, array $b): void
    {
        $this->base->need($me, 'editor', 'coordinator');
        $type = (string) ($b['subjectType'] ?? '');
        $id = (string) ($b['subjectId'] ?? '');
        $outcome = (string) ($b['outcome'] ?? '');
        $reason = trim((string) ($b['reason'] ?? ''));
        $reply = trim((string) ($b['replyToReporter'] ?? ''));
        if (! in_array($type, self::SUBJECTS, true) || ! Secrets::isUuid($id)) {
            throw ApiError::notFound();
        }
        $f = [];
        if (! in_array($outcome, self::OUTCOMES, true)) {
            $f['outcome'] = t('api.reports.outcomeField');
        }
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 2000) {
            $f['reason'] = t('api.reports.reasonField');
        }
        if (mb_strlen($reply) > 500) {
            $f['replyToReporter'] = t('api.reports.replyField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.reports.invalid'), $f);
        }
        $reply = $reply === '' ? null : $reply;
        if ($this->conflicted($me, $this->ownerOf($type, $id))) {
            throw ApiError::make(403, 'conflict_of_interest', t('api.reports.conflict'));
        }
        $now = Clock::now();
        $after = [];
        DB::transaction(function () use ($me, $type, $id, $outcome, $reason, $reply, $now, &$after) {
            $open = DB::table('reports')->where('subject_type', $type)->where('subject_id', $id)->whereIn('status', ['open', 'reviewing'])
                ->lockForUpdate()->get(['id', 'reporter_account_id', 'reason']);
            if ($open->isEmpty()) {
                throw ApiError::make(409, 'already_resolved', t('api.reports.alreadyResolved'));
            }
            $status = match ($outcome) {
                'dismissed' => 'dismissed', 'board', 'legal' => 'reviewing', default => 'actioned'
            };
            if ($outcome === 'removed' || $outcome === 'changes_requested') {
                if ($outcome === 'changes_requested' && $type !== 'part') {
                    throw ApiError::make(422, 'unsupported', t('api.reports.changesOnlyPart'));
                }
                if ($type === 'part') {
                    $r = $this->actions->unpublishPart($id, $reason, $me, $outcome === 'changes_requested' ? 'changes_requested' : 'unpublished');
                    $after[] = fn () => $this->actions->notifyRemoval($r, $outcome === 'changes_requested' ? 'changes_requested' : 'decision',
                        "report:{$id}:".$now->format('Uv'));
                } elseif ($type === 'comment') {
                    $this->actions->removeComment($id, $reason, $me);
                } elseif ($type === 'work') {
                    $this->actions->removeWork($id, $reason, $me);
                } else {
                    throw ApiError::make(422, 'unsupported', t('api.reports.cannotRemove'));
                }
            }
            if ($outcome === 'board') {
                try {
                    DB::table('board_cases')->insert(['id' => Secrets::uuid(), 'subject_type' => $type, 'subject_id' => $id, 'reason' => 'other',
                        'is_urgent' => $open->contains('reason', 'child_safety'), 'opened_by' => $me, 'opened_at' => Clock::db($now),
                        'outcome_note' => $reason]);
                } catch (UniqueConstraintViolationException) {
                    throw ApiError::make(409, 'already_escalated', t('api.reports.alreadyEscalated'));
                }
            }
            DB::table('reports')->whereIn('id', $open->pluck('id')->all())->update(['status' => $status, 'outcome' => $outcome, 'handled_by' => $me,
                'handled_at' => Clock::db($now), 'resolution_note' => $reason, 'reply_to_reporter' => $reply]);
            ContentActions::audit($me, "report.{$outcome}", $type, $id, $reason);
            // Şikâyet edene sonuç gider (nihai sonuçlarda; kurul ve hukuk yönlendirmesinde karar sonradan bildirilir)
            if ($outcome !== 'board' && $outcome !== 'legal') {
                foreach ($open as $r) {
                    if ($r->reporter_account_id) {
                        $after[] = fn () => $this->notify->notifyDecision($r->reporter_account_id, 'report_result',
                            ['outcome' => $outcome, 'reply' => $reply ?? ''], "report:{$r->id}");
                    }
                }
            }
        });
        foreach ($after as $f) {
            $f();
        }
    }
}
