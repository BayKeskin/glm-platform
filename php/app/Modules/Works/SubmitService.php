<?php

namespace App\Modules\Works;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DocText;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** S-05 gönderim özeti, gönder/zamanla/geri al, S-08 zamanlama ve zamanlı gönderim çalışanı (submit.service.ts). */
class SubmitService
{
    public const BLOCKERS = ['not_editable', 'empty', 'too_short', 'too_long', 'too_many_lines', 'phase_not_open',
        'phase_closed', 'out_of_program', 'suspended', 'banned', 'weekly_limit', 'previous_rejected', 'work_closed', 'final_required'];

    public function __construct(private WorksBase $base) {}

    /** Kilitli okumada hesap satırı önce kilitlenir: 14 yaş altı haftalık sınır hesap başınadır. */
    private function load(string $accountId, string $workId, int $partNo, bool $lock = false): array
    {
        if ($lock) {
            DB::table('accounts')->where('id', $accountId)->lockForUpdate()->value('id');
        }
        $wq = DB::table('works')->where('id', $workId)->where('author_account_id', $accountId);
        $w = ($lock ? $wq->lockForUpdate() : $wq)->first() ?? throw ApiError::notFound();
        $pq = DB::table('work_parts')->where('work_id', $workId)->where('part_no', $partNo);
        $part = ($lock ? $pq->lockForUpdate() : $pq)->first() ?? throw ApiError::notFound();
        $doc = $part->draft_body ? json_decode($part->draft_body, true) : ['type' => 'doc', 'content' => []];

        return ['me' => $this->base->author($accountId), 'w' => $w, 'part' => $part,
            'genre' => DraftService::genre($w->genre_code), 'season' => $this->base->seasonOf($w->season_id),
            'tz' => $this->base->timezone(), 'now' => Clock::now(), 'doc' => $doc];
    }

    private static function sentAt(object $p): ?string
    {
        return $p->first_submitted_at ?? ($p->status === 'scheduled' ? $p->scheduled_for : null);
    }

    private function weekCount(array $c, DateTimeImmutable $at): array
    {
        $day = StudioRules::dayIn($c['tz'], $at);
        $from = StudioRules::dayStart(StudioRules::weekStart($day), $c['tz'])->getTimestamp();
        $to = StudioRules::dayStart(StudioRules::addDays(StudioRules::weekStart($day), 7), $c['tz']);
        $used = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('w.author_account_id', $c['me']['id'])->where('p.id', '!=', $c['part']->id)
            ->get(['p.first_submitted_at', 'p.scheduled_for', 'p.status'])
            ->filter(function ($p) use ($from, $to) {
                $t = self::sentAt($p);

                return $t && Clock::parse($t)->getTimestamp() >= $from && Clock::parse($t)->getTimestamp() < $to->getTimestamp();
            })->count();

        return ['used' => $used, 'next' => $to];
    }

    /** Bir bölümün gönderilebilirliği. `at`: zamanlanan an (yoksa şimdi). Sınırlar seasons.rules'tan gelir. */
    private function evaluate(array $c, bool $isFinal, ?DateTimeImmutable $at = null): array
    {
        $words = DocText::words($c['doc']);
        $lines = DocText::lines($c['doc']);
        $out = ['blocker' => null, 'nextAvailableAt' => null, 'sentToday' => false, 'weekUsed' => 0, 'weekLimit' => null, 'words' => $words];
        $fail = function (string $b) use (&$out) {
            $out['blocker'] ??= $b;
        };
        $at ??= $c['now'];
        $w = $c['w'];
        $part = $c['part'];
        $g = $c['genre'];
        $resubmission = $part->first_submitted_at !== null;

        if (! in_array($w->status, ['draft', 'active'], true)) {
            return ['blocker' => 'work_closed'] + $out;
        }
        if (! in_array($part->status, [...DraftService::EDITABLE, 'scheduled'], true)) {
            return ['blocker' => 'not_editable'] + $out;
        }
        if ($block = $this->base->block($c['me']['id'], $c['me']['status'])) {
            return ['blocker' => $block] + $out;
        }
        if ($words === 0 || ($g->editor_mode === 'poetry' && $lines === 0)) {
            $fail('empty');
        } elseif (! $w->is_serial) {
            if ($g->min_words !== null && $words < $g->min_words) {
                $fail('too_short');
            }
            if ($g->max_words !== null && $words > $g->max_words) {
                $fail('too_long');
            }
        }
        if ($g->editor_mode === 'poetry' && $g->max_lines !== null && $lines > $g->max_lines) {
            $fail('too_many_lines');
        }

        if (! $c['season']) {
            $fail('out_of_program');
        } else {
            $ph = $this->base->phaseOf($c['season']['season'], $at);
            $final = $isFinal || ! $w->is_serial;
            if ($ph === 'not_open') {
                $fail('phase_not_open');
            } elseif ($ph === 'closed') {
                $fail('phase_closed');
            } elseif ($ph === 'completion' && ! $final) {
                $fail('final_required');
            }
        }

        if ($part->part_no > 1 && DB::table('work_parts')->where('work_id', $w->id)->where('part_no', $part->part_no - 1)
            ->value('status') === 'rejected') {
            $fail('previous_rejected');
        }

        // Bugünkü hak ve 14 yaş altı haftalık sınır; yeniden gönderim yeni bölüm sayılmaz.
        if (! $resubmission) {
            $day = StudioRules::dayIn($c['tz'], $at);
            $out['sentToday'] = DB::table('work_parts')->where('work_id', $w->id)->where('id', '!=', $part->id)
                ->get(['first_submitted_at', 'scheduled_for', 'status'])
                ->contains(fn ($p) => ($t = self::sentAt($p)) && StudioRules::dayIn($c['tz'], $t) === $day);
            $rules = $c['season']['rules'] ?? null;
            $limit = $rules && $c['me']['age'] < $rules['childUntilAge'] && $w->is_serial ? (int) $rules['childWeeklyParts'] : null;
            if ($limit !== null) {
                $wk = $this->weekCount($c, $at);
                $out['weekUsed'] = $wk['used'];
                $out['weekLimit'] = $limit;
                if ($wk['used'] >= $limit) {
                    $out['nextAvailableAt'] = $wk['next'];
                    $fail('weekly_limit');
                }
            }
        }

        return $out;
    }

    private static function throwBlocker(string $b): never
    {
        throw ApiError::make(in_array($b, ['suspended', 'banned'], true) ? 403 : 409, $b, t('api.submit.'.$b));
    }

    private static function seasonEnd(?array $season, bool $final): ?string
    {
        $s = $season['season'] ?? null;

        return $s ? ($final ? ($s->completion_ends_at ?? $s->writing_ends_at) : $s->writing_ends_at) : null;
    }

    // ------------------------------------------------------------ S-05 özet
    public function check(string $accountId, string $workId, int $partNo): array
    {
        $c = $this->load($accountId, $workId, $partNo);
        $w = $c['w'];
        $isFinal = (bool) $c['part']->is_final || ! $w->is_serial;
        $ev = $this->evaluate($c, $isFinal);
        $rules = $c['season']['rules'] ?? null;
        $ph = $c['season'] ? $this->base->phaseOf($c['season']['season'], $c['now']) : 'not_open';
        $latest = self::seasonEnd($c['season'], $isFinal);
        $min = $c['genre']->min_part_words;

        return [
            'work' => $w,
            'part' => $c['part'],
            'workId' => $workId,
            'workTitle' => $w->title,
            'partNo' => $partNo,
            'words' => $ev['words'],
            'countsToList' => $w->is_serial ? $ev['words'] >= (int) ($min ?? 0) : true,
            'listMinWords' => $w->is_serial ? $min : null,
            'serial' => (bool) $w->is_serial,
            'finalRequired' => ! $w->is_serial || $ph === 'completion',
            'isFinal' => $isFinal,
            'review' => ['targetHours' => $rules['reviewTargetHours'] ?? 6, 'dueHours' => $rules['reviewDueHours'] ?? 24],
            'typoFixHours' => $rules['typoFixHours'] ?? 24,
            'blocker' => $ev['blocker'],
            'nextAvailableAt' => $ev['nextAvailableAt'],
            'scheduleOnly' => $ev['sentToday'] && ! $c['part']->first_submitted_at,
            'sentToday' => $ev['sentToday'],
            'week' => ['used' => $ev['weekUsed'], 'limit' => $ev['weekLimit']],
            'earliest' => $c['now']->modify('+5 minutes'),
            'latest' => $latest ? Clock::parse($latest) : null,
            'timezone' => $c['tz'],
            'scheduledFor' => $c['part']->scheduled_for ? Clock::parse($c['part']->scheduled_for) : null,
        ];
    }

    // ------------------------------------------------------------ gönder / zamanla
    /** @param array{isFinal?:bool, confirmFinal?:bool, scheduledFor?:?DateTimeImmutable} $b */
    public function submit(string $accountId, string $workId, int $partNo, array $b): array
    {
        return DB::transaction(function () use ($accountId, $workId, $partNo, $b) {
            $c = $this->load($accountId, $workId, $partNo, true);
            $w = $c['w'];
            $this->base->assertTranslationOpen($w);
            $this->base->assertContributorsReady($w->id, $c['now']);
            $isFinal = (bool) ($b['isFinal'] ?? false);
            $final = ! $w->is_serial || $isFinal;
            if ($w->is_serial && $isFinal && ! ($b['confirmFinal'] ?? false)) {
                throw ApiError::make(422, 'confirm_final', t('api.submit.confirmFinal'), ['confirmFinal' => t('api.submit.confirmField')]);
            }
            $at = $b['scheduledFor'] ?? null;
            if ($c['part']->status === 'scheduled' && ! $at) {
                throw ApiError::make(409, 'not_editable', t('api.submit.isScheduled'));
            }
            if ($at) {
                $this->checkScheduleTime($c, $at, $final);
            }
            $ev = $this->evaluate($c, $final, $at);
            if ($ev['blocker']) {
                self::throwBlocker($ev['blocker']);
            }
            if (! $at && $ev['sentToday'] && ! $c['part']->first_submitted_at) {
                throw ApiError::make(409, 'today_sent', t('api.submit.todaySent'));
            }
            if ($at && $ev['sentToday']) {
                throw ApiError::make(409, 'day_taken', t('api.submit.dayTaken'), ['scheduledFor' => t('api.submit.dayTakenField')]);
            }
            if ($at) {
                DB::table('work_parts')->where('id', $c['part']->id)->update(['status' => 'scheduled',
                    'scheduled_for' => Clock::db($at), 'is_final' => $final, 'schedule_failed_reason' => null]);

                return ['status' => 'scheduled', 'scheduledFor' => $at];
            }
            $this->insertSubmission($c, $final, $c['now']);

            return ['status' => 'submitted', 'scheduledFor' => null];
        });
    }

    private function checkScheduleTime(array $c, DateTimeImmutable $at, bool $final): void
    {
        if ($c['part']->first_submitted_at) {
            throw ApiError::make(409, 'not_schedulable', t('api.submit.notSchedulable'));
        }
        if ($at->getTimestamp() < $c['now']->getTimestamp() + 300) {
            throw ApiError::make(422, 'validation', t('api.submit.tooSoon'), ['scheduledFor' => t('api.submit.tooSoonField')]);
        }
        $end = self::seasonEnd($c['season'], $final);
        if ($end && $at->getTimestamp() > Clock::parse($end)->getTimestamp()) {
            throw ApiError::make(422, 'validation', t('api.submit.afterEnd'), ['scheduledFor' => t('api.submit.afterEndField')]);
        }
    }

    /** Değiştirilemez sürümü yazar, denetim kaydını açar, bölümü "gönderildi" yapar. */
    private function insertSubmission(array $c, bool $final, DateTimeImmutable $at): void
    {
        $w = $c['w'];
        $part = $c['part'];
        $doc = $c['doc'];
        $this->base->assertTranslationOpen($w);
        $this->base->assertContributorsReady($w->id, $at);
        $decided = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
            ->where('s.part_id', $part->id)->exists();
        $last = (int) DB::table('part_revisions')->where('part_id', $part->id)->max('revision_no');
        $hash = DocText::hash($doc);
        // B4: düzeltmeden aynı metni göndermek kabul edilmez (içerik özeti aynıysa).
        if ($decided && $last && DB::table('part_revisions')->where('part_id', $part->id)->where('revision_no', $last)
            ->value('content_hash') === $hash) {
            throw ApiError::make(409, 'same_content', t('api.submit.sameContent'));
        }
        $revId = Secrets::uuid();
        $poetry = $c['genre']->editor_mode === 'poetry';
        DB::table('part_revisions')->insert(['id' => $revId, 'part_id' => $part->id, 'revision_no' => $last + 1,
            'kind' => $decided ? 'resubmission' : 'original', 'body' => json_encode($doc, JSON_UNESCAPED_UNICODE),
            'body_text' => DocText::plain($doc), 'word_count' => DocText::words($doc),
            'line_count' => $poetry ? DocText::lines($doc) : null, 'content_hash' => $hash, 'created_by' => $c['me']['id'],
            'created_at' => Clock::db()]);
        $cites = array_values(array_filter($doc['content'] ?? [], fn ($b) => ($b['type'] ?? '') === 'scripture'));
        foreach ($cites as $i => $b) {
            DB::table('scripture_citations')->insert(['id' => Secrets::uuid(), 'revision_id' => $revId,
                'source_id' => $b['sourceId'] ?? null, 'quoted_text' => $b['meaning'] ?? '', 'cited_ref' => ($b['ref'] ?? '') ?: null,
                'origin' => 'author_block', 'match_status' => ($b['sourceId'] ?? null) ? 'matched' : 'unverified', 'position_no' => $i + 1]);
        }
        // G2: taslak aşamasında bölüme eklenen medya, gönderilen sürümün `part_media` satırlarına kopyalanır.
        DB::insert('INSERT INTO part_media (revision_id, media_id, sort_order, caption)
            SELECT ?, media_id, sort_order, caption FROM work_part_media WHERE part_id = ?', [$revId, $part->id]);
        DB::table('translation_claims')->where('translation_work_id', $w->id)->where('status', 'active')
            ->update(['last_part_at' => Clock::db($at)]);
        $rules = $c['season']['rules'] ?? null;
        $plus = fn ($h) => Clock::db($at->modify('+'.(int) round($h * 3600).' seconds'));
        DB::table('submissions')->insert(['id' => Secrets::uuid(), 'part_id' => $part->id, 'revision_id' => $revId,
            'kind' => $decided ? 'resubmission' : 'new', 'language_code' => $w->language_code,
            'required_specialty' => $cites ? 'theology' : (in_array($w->level_code, ['primary', 'middle'], true) ? 'pedagogy' : null),
            'submitted_at' => Clock::db($at), 'target_at' => $plus($rules['reviewTargetHours'] ?? 6),
            'due_at' => $plus($rules['reviewDueHours'] ?? 24)]);
        DB::table('work_parts')->where('id', $part->id)->update(['status' => 'submitted', 'is_final' => $final,
            'first_submitted_at' => $part->first_submitted_at ?? Clock::db($at), 'scheduled_for' => null, 'schedule_failed_reason' => null]);

        // C5: itiraz sürerken yazar düzeltip yeniden gönderdiyse itiraz kendiliğinden kapanır.
        $decisionIds = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
            ->where('s.part_id', $part->id)->pluck('d.id');
        $open = $decisionIds->isEmpty() ? collect() : DB::table('appeals')->where('subject_type', 'review_decision')
            ->whereIn('status', ['submitted', 'under_review'])->whereIn('subject_id', $decisionIds)->lockForUpdate()->pluck('id');
        if ($open->isNotEmpty()) {
            DB::table('appeals')->whereIn('id', $open)->update(['status' => 'withdrawn', 'decided_at' => Clock::db($at),
                'decision_note' => t('api.submit.appealClosedNote')]);
            DB::table('board_cases')->where('subject_type', 'appeal')->whereIn('subject_id', $open)->where('status', 'open')
                ->update(['status' => 'decided', 'decided_at' => Clock::db($at), 'outcome_note' => t('api.submit.boardClosedNote')]);
        }
    }

    // ------------------------------------------------------------ geri al
    public function withdraw(string $accountId, string $workId, int $partNo): void
    {
        DB::transaction(function () use ($accountId, $workId, $partNo) {
            $c = $this->load($accountId, $workId, $partNo, true);
            $sub = DB::table('submissions')->where('part_id', $c['part']->id)->orderByDesc('submitted_at')->limit(1)
                ->lockForUpdate()->first(['id', 'status', 'kind']);
            if (! $sub || ! in_array($sub->status, ['queued_screening', 'screening', 'queued_review'], true)
                || ! in_array($c['part']->status, ['submitted', 'screening', 'in_review'], true)) {
                throw ApiError::make(409, 'not_withdrawable', t('api.submit.notWithdrawable'));
            }
            DB::table('submissions')->where('id', $sub->id)->update(['status' => 'cancelled']);
            // İlk gönderim geri alınınca gönderim saati sıfırlanır; düzeltme gönderimi ilk saati korur.
            DB::table('work_parts')->where('id', $c['part']->id)->update([
                'status' => $sub->kind === 'new' ? 'draft' : 'changes_requested',
                'first_submitted_at' => $sub->kind === 'new' ? null : $c['part']->first_submitted_at]);
        });
    }

    // ------------------------------------------------------------ S-08 zamanlama
    public function reschedule(string $accountId, string $workId, int $partNo, DateTimeImmutable $at): array
    {
        return DB::transaction(function () use ($accountId, $workId, $partNo, $at) {
            $c = $this->load($accountId, $workId, $partNo, true);
            if ($c['part']->status !== 'scheduled') {
                throw ApiError::make(409, 'not_scheduled', t('api.submit.notScheduled'));
            }
            $final = (bool) $c['part']->is_final;
            $this->checkScheduleTime($c, $at, $final);
            $ev = $this->evaluate($c, $final, $at);
            if ($ev['blocker']) {
                self::throwBlocker($ev['blocker']);
            }
            if ($ev['sentToday']) {
                throw ApiError::make(409, 'day_taken', t('api.submit.dayTaken'), ['scheduledFor' => t('api.submit.dayTakenField')]);
            }
            DB::table('work_parts')->where('id', $c['part']->id)->update(['scheduled_for' => Clock::db($at)]);

            return ['status' => 'scheduled', 'scheduledFor' => $at];
        });
    }

    public function cancelSchedule(string $accountId, string $workId, int $partNo): void
    {
        DB::transaction(function () use ($accountId, $workId, $partNo) {
            $c = $this->load($accountId, $workId, $partNo, true);
            if ($c['part']->status !== 'scheduled') {
                throw ApiError::make(409, 'not_scheduled', t('api.submit.notScheduled'));
            }
            DB::table('work_parts')->where('id', $c['part']->id)->update(['status' => 'draft', 'scheduled_for' => null]);
        });
    }

    // ------------------------------------------------------------ zamanlı gönderim çalışanı
    /** Saati gelen zamanlanmış bölümleri gönderir. Gönderim saati zamanlanan saattir (B2). */
    public function runDue(int $limit = 50): int
    {
        $due = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('p.status', 'scheduled')->where('p.scheduled_for', '<=', Clock::db())
            ->orderBy('p.scheduled_for')->limit($limit)->get(['p.work_id', 'p.part_no', 'w.author_account_id']);
        $sent = 0;
        foreach ($due as $d) {
            try {
                $sent += $this->runOne($d->author_account_id, $d->work_id, (int) $d->part_no) ? 1 : 0;
            } catch (\Throwable $e) {
                Log::error("Zamanlı gönderim başarısız ({$d->work_id}/{$d->part_no}): {$e->getMessage()}");
            }
        }

        return $sent;
    }

    private function runOne(string $accountId, string $workId, int $partNo): bool
    {
        return DB::transaction(function () use ($accountId, $workId, $partNo) {
            $c = $this->load($accountId, $workId, $partNo, true);
            if ($c['part']->status !== 'scheduled' || ! $c['part']->scheduled_for) {
                return false;
            }
            $at = Clock::parse($c['part']->scheduled_for);
            // Gönderim anında koşullar yeniden bakılır: dönem kapalı ya da hesap askıdaysa taslağa döner.
            $ev = $this->evaluate($c, (bool) $c['part']->is_final);
            $blocker = in_array($ev['blocker'], [null, 'weekly_limit'], true) ? null : $ev['blocker'];
            if ($blocker) {
                DB::table('work_parts')->where('id', $c['part']->id)->update(['status' => 'draft', 'scheduled_for' => null,
                    'schedule_failed_reason' => $blocker]);
                DB::table('notifications')->insert(['id' => Secrets::uuid(), 'account_id' => $accountId, 'kind' => 'schedule_failed',
                    'channel' => 'in_app', 'scheduled_for' => Clock::db(), 'sent_at' => Clock::db(), 'payload' => json_encode(['workId' => $workId,
                        'workTitle' => $c['w']->title, 'partNo' => $partNo, 'reason' => $blocker], JSON_UNESCAPED_UNICODE)]);

                return false;
            }
            $this->insertSubmission($c, (bool) $c['part']->is_final, $at);

            return true;
        });
    }
}
