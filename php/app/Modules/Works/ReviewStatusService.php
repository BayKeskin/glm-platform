<?php

namespace App\Modules\Works;

use App\Modules\Review\ReviewRules;
use App\Support\ApiError;
use App\Support\AppealWindow;
use App\Support\Clock;
use App\Support\Diff;
use App\Support\DocText;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Yazarın denetim görünümü (S-06) ve yayımlanmış bölümde yazım düzeltmesi (S-07, B5) (review-status.service.ts).
 * Editörün kimliği, iç notu ve yapay zekâ raporunun ham hâli yazara hiçbir yanıtta dönmez.
 */
class ReviewStatusService
{
    public function __construct(private WorksBase $base) {}

    private function ctx(string $accountId, string $workId, int $partNo): array
    {
        $w = $this->base->ownWork($accountId, $workId);
        $part = DB::table('work_parts')->where('work_id', $workId)->where('part_no', $partNo)->first() ?? throw ApiError::notFound();
        $season = $this->base->seasonOf($w->season_id);

        return ['w' => $w, 'part' => $part, 'rules' => ReviewRules::from($season['season']->rules ?? null), 'studio' => $season['rules'] ?? null];
    }

    // ------------------------------------------------------------ S-06
    public function status(string $accountId, string $workId, int $partNo): array
    {
        ['w' => $w, 'part' => $part] = $this->ctx($accountId, $workId, $partNo);
        $sub = DB::table('submissions')->where('part_id', $part->id)->where('kind', '!=', 'typo_fix')
            ->where('status', '!=', 'cancelled')->orderByDesc('submitted_at')->first() ?? throw ApiError::notFound();
        $d = DB::table('review_decisions')->where('submission_id', $sub->id)->orderByDesc('created_at')
            ->first(['id', 'outcome', 'created_at', 'note_to_author', 'reason_code', 'new_level_code']);
        $guide = $d?->reason_code ? DB::table('publishing_guide_entries')->where('code', $d->reason_code)
            ->orderByDesc('version')->first(['code', 'title']) : null;
        $now = Clock::now();
        $stage = match ($sub->status) {
            'queued_screening' => 'sent', 'screening' => 'screening', 'decided' => 'decided', default => 'review',
        };
        $atBoard = $sub->status === 'at_board';
        $showNote = $d && in_array($d->outcome, ['request_changes', 'reject'], true);
        $passages = $showNote ? DB::table('submission_passages')->where('submission_id', $sub->id)->orderBy('start_pos')
            ->get(['excerpt', 'note'])->map(fn ($p) => ['excerpt' => $p->excerpt, 'note' => $p->note])->all() : [];
        $appealable = $d && in_array($d->outcome, ['request_changes', 'reject', 'change_level'], true);
        $withdrawable = in_array($sub->status, ['queued_screening', 'screening', 'queued_review'], true);

        return [
            'workId' => $workId,
            'workTitle' => $w->title,
            'partNo' => $partNo,
            'partTitle' => $part->title,
            'partStatus' => $part->status,
            'kind' => $sub->kind,
            'stage' => $atBoard ? 'review' : $stage,
            'submittedAt' => Clock::parse($sub->submitted_at),
            'estimatedAt' => $atBoard || $stage === 'decided' ? null : Clock::parse($sub->target_at),
            'overdue' => $stage !== 'decided' && ! $atBoard && Clock::parse($sub->due_at) < $now,
            'atBoard' => $atBoard,
            'decision' => $d ? [
                'decisionId' => $d->id,
                'outcome' => $d->outcome,
                'decidedAt' => Clock::parse($d->created_at),
                'note' => $d->outcome === 'escalate' ? null : $d->note_to_author,
                'guide' => $guide ? ['code' => $guide->code, 'title' => $guide->title] : null,
                'newLevel' => $d->new_level_code,
                'levelReason' => $d->outcome === 'change_level' ? $d->note_to_author : null,
                'publishedAt' => in_array($d->outcome, ['publish', 'change_level'], true) ? Clock::parse($part->published_at) : null,
            ] : null,
            'passages' => $passages,
            'appealUntil' => $appealable ? AppealWindow::of($w->season_id, Clock::parse($d->created_at))['until'] : null,
            'typoFixUntil' => $part->status === 'published' ? Clock::parse($part->typo_fix_until) : null,
            'canWithdraw' => $withdrawable && in_array($part->status, ['submitted', 'screening', 'in_review'], true),
            'canResubmit' => $part->status === 'changes_requested',
        ];
    }

    // ------------------------------------------------------------ S-07
    private function typoState(string $accountId, string $workId, int $partNo): array
    {
        $c = $this->ctx($accountId, $workId, $partNo);
        $me = $this->base->author($accountId);
        $subs = DB::table('submissions as s')->leftJoin('review_decisions as d', 'd.submission_id', '=', 's.id')
            ->where('s.part_id', $c['part']->id)->where('s.kind', 'typo_fix')->where('s.status', '!=', 'cancelled')
            ->orderByDesc('s.submitted_at')->get(['s.id', 's.status', 'd.outcome', 'd.note_to_author']);
        $published = $c['part']->status === 'published' && $c['part']->published_revision_id
            ? DB::table('part_revisions')->where('id', $c['part']->published_revision_id)->value('body') : null;
        $until = Clock::parse($c['part']->typo_fix_until);
        $blocker = match (true) {
            $published === null => 'not_published',
            $me['status'] === 'suspended' => 'suspended',
            $subs->contains(fn ($s) => $s->status !== 'decided' && $s->status !== 'at_board') => 'pending',
            $subs->isNotEmpty() => 'already_used',
            ! $until || $until <= Clock::now() => 'expired',
            default => null,
        };

        return ['c' => $c, 'published' => $published === null ? null : json_decode($published, true), 'until' => $until,
            'blocker' => $blocker, 'rejectedNote' => $subs->firstWhere('outcome', 'reject')?->note_to_author];
    }

    public function typoFix(string $accountId, string $workId, int $partNo): array
    {
        $st = $this->typoState($accountId, $workId, $partNo);

        return [
            'workId' => $workId,
            'workTitle' => $st['c']['w']->title,
            'partNo' => $partNo,
            'publishedText' => $st['published'] ? DocText::toText($st['published']) : '',
            'until' => $st['until'],
            'maxChangePct' => $st['c']['rules']['typoFixMaxChangePct'],
            'blocker' => $st['blocker'],
            'rejectedNote' => $st['rejectedNote'],
        ];
    }

    /** S-07 betiksiz önizleme: yayımlanmış metinle yazarın metni arasındaki fark ve değişiklik oranı. */
    public function previewTypo(string $accountId, string $workId, int $partNo, string $text): array
    {
        $st = $this->typoState($accountId, $workId, $partNo);
        $w = $st['c']['w'];
        $before = $st['published'] ? DocText::toText($st['published']) : '';
        $after = DocText::toText(DocText::toDoc(mb_substr($text, 0, 200_000), DraftService::mode(DraftService::genre($w->genre_code))));
        $ops = Diff::words($before, $after);
        $s = Diff::stats($ops);

        return ['ops' => $ops, 'changed' => $s['changed'], 'pct' => round($s['ratio'] * 1000) / 10,
            'any' => (bool) array_filter($ops, fn ($o) => $o['t'] !== 'same')];
    }

    public function submitTypoFix(string $accountId, string $workId, int $partNo, string $text): void
    {
        if (trim($text) === '' || mb_strlen($text) > 200_000) {
            throw ApiError::make(422, 'validation', t('api.studio.formInvalid'), ['text' => t('api.typo.textField')]);
        }
        // Aynı bölüme iki düzeltme yarışmasın: bölüm satırı kilitlenir, durum kilit altında yeniden okunur.
        DB::transaction(function () use ($accountId, $workId, $partNo, $text) {
            DB::table('work_parts')->where('work_id', $workId)->where('part_no', $partNo)->lockForUpdate()->first();
            $st = $this->typoState($accountId, $workId, $partNo);
            if ($st['blocker'] || ! $st['published']) {
                $b = $st['blocker'] ?? 'not_published';
                throw ApiError::make(409, $b, t(match ($b) {
                    'expired' => 'api.typo.expired', 'pending' => 'api.typo.pending', default => 'api.typo.notAllowed',
                }));
            }
            $w = $st['c']['w'];
            $part = $st['c']['part'];
            $genre = DraftService::genre($w->genre_code);
            $mode = DraftService::mode($genre);
            $before = DocText::toText($st['published']);
            // Kaynak alıntısı yalnızca doğrulanmış kayıttan gelir (DraftService::toDoc).
            $doc = DraftService::toDoc($text, $mode, $w->language_code);
            $after = DocText::toText($doc);
            $stats = Diff::stats(Diff::words($before, $after));
            if ($stats['changed'] === 0 && $before === $after) {
                throw ApiError::make(422, 'no_change', t('api.typo.noChange'));
            }
            $max = $st['c']['rules']['typoFixMaxChangePct'];
            if ($max < $stats['ratio'] * 100) {
                throw ApiError::make(422, 'typo_fix_too_big', t('api.typo.tooBig', ['max' => $max]));
            }
            $at = Clock::now();
            $last = (int) DB::table('part_revisions')->where('part_id', $part->id)->max('revision_no');
            $revId = Secrets::uuid();
            DB::table('part_revisions')->insert(['id' => $revId, 'part_id' => $part->id, 'revision_no' => $last + 1,
                'kind' => 'typo_fix', 'body' => json_encode($doc, JSON_UNESCAPED_UNICODE), 'body_text' => DocText::plain($doc),
                'word_count' => DocText::words($doc), 'line_count' => $genre->editor_mode === 'poetry' ? DocText::lines($doc) : null,
                'content_hash' => DocText::hash($doc), 'created_by' => $accountId, 'created_at' => Clock::db($at)]);
            $cites = array_values(array_filter($doc['content'] ?? [], fn ($x) => ($x['type'] ?? '') === 'scripture'));
            foreach ($cites as $i => $x) {
                DB::table('scripture_citations')->insert(['id' => Secrets::uuid(), 'revision_id' => $revId,
                    'source_id' => $x['sourceId'] ?? null, 'quoted_text' => $x['meaning'] ?? '', 'cited_ref' => ($x['ref'] ?? '') ?: null,
                    'origin' => 'author_block', 'match_status' => ($x['sourceId'] ?? null) ? 'matched' : 'unverified', 'position_no' => $i + 1]);
            }
            $studio = $st['c']['studio'];
            $plus = fn ($h) => Clock::db($at->modify('+'.(int) round($h * 3600).' seconds'));
            DB::table('submissions')->insert(['id' => Secrets::uuid(), 'part_id' => $part->id, 'revision_id' => $revId,
                'kind' => 'typo_fix', 'language_code' => $w->language_code, 'required_specialty' => $cites ? 'theology' : null,
                'submitted_at' => Clock::db($at), 'target_at' => $plus($studio['reviewTargetHours'] ?? 6),
                'due_at' => $plus($studio['reviewDueHours'] ?? 24)]);
        });
    }
}
