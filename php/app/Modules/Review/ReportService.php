<?php

namespace App\Modules\Review;

use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use App\View\Prose;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * D5 şikâyet, O-09 (report.service.ts). Şikâyet edilen içeriğin alıntısı yalnızca okur görünümlerinden gelir;
 * yayımlanmamış içerik şikâyet edilemez. Şikâyeti kimin yaptığı içerik sahibine söylenmez.
 */
class ReportService
{
    public const SUBJECTS = ['part', 'comment', 'work', 'profile'];

    public const REASONS = ['harmful_content', 'plagiarism', 'wrong_level', 'scripture_error', 'personal_data',
        'harassment', 'vote_fraud', 'child_safety', 'other'];

    public function __construct(private readonly ReaderBase $base) {}

    private static function clip(string $s, int $n = 180): string
    {
        return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1).'…' : $s;
    }

    /**
     * Şikâyet ekranı içeriğin başlığını ve alıntısını gösterir; okurun yaşına kapalı düzeydeki içerik (yetişkin eseri,
     * o esere yazılmış yorum) burada da 404'tür; yoksa 18 yaş altı okur alıntıyı bu yoldan görebilirdi.
     *
     * @return array{title:string, excerpt:string, returnHref:string}
     */
    private function subject(string $type, string $id, string $viewerId): array
    {
        if (! in_array($type, self::SUBJECTS, true) || ! Secrets::isUuid($id)) {
            throw ApiError::notFound();
        }
        $level = fn ($l) => $this->base->requireLevel((string) $l, $viewerId);
        switch ($type) {
            case 'part':
                $r = DB::table('reader_parts')->where('part_id', $id)->first(['work_id', 'work_title', 'part_no', 'body', 'level_code'])
                    ?? throw ApiError::notFound();
                $level($r->level_code);

                return ['title' => t('report.subjectPart', ['work' => $r->work_title, 'no' => $r->part_no]),
                    'excerpt' => self::clip(Prose::firstParagraph(json_decode($r->body, true))),
                    'returnHref' => href('O-06', ['workId' => $r->work_id, 'partNo' => $r->part_no])];
            case 'work':
                $r = DB::table('reader_parts')->where('work_id', $id)->first(['work_id', 'work_title', 'synopsis', 'level_code'])
                    ?? throw ApiError::notFound();
                $level($r->level_code);

                return ['title' => $r->work_title, 'excerpt' => self::clip($r->synopsis ?? ''), 'returnHref' => href('O-05', ['workId' => $r->work_id])];
            case 'comment':
                $r = DB::table('comments as c')->join('reader_parts as p', 'p.part_id', '=', 'c.part_id')
                    ->where('c.id', $id)->where('c.status', 'published')
                    ->first(['c.liked_aspect', 'c.improvable_aspect', 'p.work_id', 'p.work_title', 'p.part_no', 'p.level_code'])
                    ?? throw ApiError::notFound();
                $level($r->level_code);

                return ['title' => t('report.subjectComment', ['work' => $r->work_title, 'no' => $r->part_no]),
                    'excerpt' => self::clip($r->liked_aspect ?? $r->improvable_aspect ?? ''),
                    'returnHref' => href('O-06', ['workId' => $r->work_id, 'partNo' => $r->part_no]).'#yorumlar'];
            default:
                $r = DB::table('reader_profiles')->where('account_id', $id)->first(['pen_name', 'bio']) ?? throw ApiError::notFound();

                return ['title' => $r->pen_name, 'excerpt' => self::clip($r->bio ?? ''), 'returnHref' => href('O-12', ['penName' => $r->pen_name])];
        }
    }

    private function previous(string $viewerId, string $type, string $id): ?array
    {
        $r = DB::table('reports')->where('reporter_account_id', $viewerId)->where('subject_type', $type)->where('subject_id', $id)
            ->first(['status', 'created_at']);

        return $r ? ['status' => $r->status, 'createdAt' => ReaderBase::toDate($r->created_at)] : null;
    }

    public function context(string $type, string $id, string $viewerId): array
    {
        return [...$this->subject($type, $id, $viewerId), 'previous' => $this->previous($viewerId, $type, $id)];
    }

    public function create(string $type, string $id, string $reason, ?string $detail, string $viewerId): void
    {
        $this->subject($type, $id, $viewerId); // yayımlanmamış, olmayan ya da okura kapalı içerik: 404
        $detail = trim((string) $detail);
        $detail = $detail === '' ? null : $detail;
        if (! in_array($reason, self::REASONS, true)) {
            throw ApiError::make(400, 'validation', t('api.report.reasonRequired'), ['reason' => t('api.report.reasonField')]);
        }
        if ($detail !== null && mb_strlen($detail) > 2000) {
            throw ApiError::make(400, 'validation', t('api.report.tooLong'), ['detail' => t('api.report.tooLongField')]);
        }
        if ($reason === 'plagiarism' && $detail === null) {
            throw ApiError::make(400, 'validation', t('api.report.sourceRequired'), ['detail' => t('report.sourceRequired')]);
        }
        // Hız sınırı: bir hesap saatte en çok reports_per_hour şikâyet açar (toplu şikâyet, koruma kuyruğunu doldurma).
        $perHour = $this->base->rules()['reportsPerHour'];
        $recent = DB::table('reports')->where('reporter_account_id', $viewerId)
            ->where('created_at', '>', Clock::db(Clock::now()->modify('-1 hour')))->count();
        if ($recent >= $perHour) {
            throw ApiError::make(429, 'too_many_reports', t('api.report.tooMany'));
        }
        $dup = fn () => ApiError::make(409, 'already_reported', t('api.report.already'));
        if ($this->previous($viewerId, $type, $id)) {
            throw $dup();
        }
        try {
            DB::table('reports')->insert(['id' => Secrets::uuid(), 'reporter_account_id' => $viewerId, 'subject_type' => $type,
                'subject_id' => $id, 'reason' => $reason, 'detail' => $detail, 'created_at' => Clock::db()]);
        } catch (UniqueConstraintViolationException) {
            throw $dup(); // eşzamanlı ikinci gönderim: benzersiz dizin yakalar
        }
        // C6: çocuk güvenliği şikâyeti koruma sorumlusuna da gider (F6).
        if ($reason === 'child_safety') {
            $this->copyToSafeguarding($type, $id);
        }
    }

    private function copyToSafeguarding(string $type, string $id): void
    {
        $owner = match ($type) {
            'part' => DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->where('p.id', $id)->value('w.author_account_id'),
            'work' => DB::table('works')->where('id', $id)->value('author_account_id'),
            'comment' => DB::table('comments')->where('id', $id)->value('author_account_id'),
            default => $id,
        };
        if (! $owner) {
            return;
        }
        DB::table('safeguarding_cases')->insert(['id' => Secrets::uuid(), 'subject_account_id' => $owner, 'source' => 'report',
            'source_ref_type' => $type, 'source_ref_id' => $id, 'concern' => 'other', 'severity' => 'high', 'notes' => null,
            'opened_at' => Clock::db()]);
    }
}
