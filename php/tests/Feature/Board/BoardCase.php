<?php

namespace Tests\Feature\Board;

use App\Modules\Ai\AiProvider;
use App\Modules\Ai\NoProvider;
use App\Modules\Review\AppealReviewService;
use App\Modules\Review\BoardService;
use App\Modules\Review\CommentModerationService;
use App\Modules\Review\ReportQueueService;
use App\Modules\Review\ReportService;
use App\Modules\Works\AppealService;
use App\Modules\Works\AuthorCommentsService;
use App\Modules\Works\RetireService;
use App\Modules\Works\StatsService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kurul sınamalarının ortak kurulumu ve veri yardımcıları (BoardTest, BoardScreensTest).
 * Kurul çoğunluğu sınamada kendi üyeleriyle denenir: tohumdaki kurul üyelikleri işlem içinde geçici olarak kapatılır.
 */
abstract class BoardCase extends TestCase
{
    protected const PASSWORD = 'uzun-bir-sifre-123';

    protected BoardService $board;

    protected AppealReviewService $appealsReview;

    protected CommentModerationService $comments;

    protected ReportQueueService $reports;

    protected AppealService $authorAppeals;

    protected AuthorCommentsService $authorComments;

    protected RetireService $retire;

    protected StatsService $stats;

    protected ReportService $readerReports;

    protected string $seasonId;

    protected string $categoryId;

    protected static int $counter = 0;

    protected static ?string $hash = null;

    protected function setUp(): void
    {
        parent::setUp();
        Clock::freeze(new DateTimeImmutable('2027-03-12T10:00:00+03:00'));
        $this->app->instance(AiProvider::class, new NoProvider);
        $this->board = app(BoardService::class);
        $this->appealsReview = app(AppealReviewService::class);
        $this->comments = app(CommentModerationService::class);
        $this->reports = app(ReportQueueService::class);
        $this->authorAppeals = app(AppealService::class);
        $this->authorComments = app(AuthorCommentsService::class);
        $this->retire = app(RetireService::class);
        $this->stats = app(StatsService::class);
        $this->readerReports = app(ReportService::class);
        self::$hash ??= Secrets::hashPassword(self::PASSWORD);
        // Yazım dönemindeki sezon (geri çekme sonuç döneminde yalnızca talep olur).
        $this->seasonId = (string) DB::table('seasons')->where('status', 'writing')->orderByDesc('season_year')->value('id');
        $this->categoryId = (string) DB::table('categories')->where('season_id', $this->seasonId)->where('genre_code', 'story')
            ->where('level_code', 'high')->value('id');
        $this->resetBoard();
    }

    /** Önceki kurul üyeleri çoğunluğu bozmasın (işlem sonunda geri alınır). */
    protected function resetBoard(): void
    {
        DB::table('staff_roles')->where('role', 'board_member')->whereNull('revoked_at')->update(['revoked_at' => Clock::db()]);
    }

    protected function account(string $pen, string $birth = '1990-04-01'): string
    {
        $id = Secrets::uuid();
        $n = ++self::$counter;
        DB::table('accounts')->insert(['id' => $id, 'email' => "{$pen}-{$n}@ornek.qlm", 'status' => 'active', 'birth_date' => $birth,
            'region_code' => 'TR', 'ui_language' => 'tr', 'timezone' => 'Europe/Istanbul', 'password_hash' => self::$hash]);
        DB::table('profiles')->insert(['account_id' => $id, 'pen_name' => "{$pen}-{$n}", 'content_languages' => '["tr"]']);

        return $id;
    }

    protected function role(string $a, string $r, array $specialties = []): void
    {
        DB::table('staff_roles')->insert(['id' => Secrets::uuid(), 'account_id' => $a, 'role' => $r, 'specialties' => json_encode($specialties)]);
    }

    protected function code(\Closure $f): string
    {
        try {
            $f();
        } catch (ApiError $e) {
            return $e->status === 404 ? 'not_found' : ($e->status === 403 && $e->errorCode === 'forbidden' ? 'forbidden' : $e->errorCode);
        }

        return 'ok';
    }

    protected static function doc(string $t): string
    {
        return json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $t]]]]],
            JSON_UNESCAPED_UNICODE);
    }

    /** Yazar, eser, bölüm ve gönderim; durumlar çağıranın isteğine göre. */
    protected function submission(string $authorId, array $o = []): array
    {
        $workId = $o['workId'] ?? null;
        if (! $workId) {
            $workId = Secrets::uuid();
            DB::table('works')->insert(['id' => $workId, 'author_account_id' => $authorId, 'season_id' => $this->seasonId,
                'category_id' => $this->categoryId, 'genre_code' => 'story', 'level_code' => 'high', 'section' => 'everyone',
                'language_code' => 'tr', 'is_serial' => false, 'is_noncompeting' => true, 'title' => $o['title'] ?? 'Kurul Sınaması',
                'synopsis' => 'Sınama.', 'status' => 'draft']);
        }
        $text = 'kurul sınama metni '.(++self::$counter).' '.mt_rand().' sonu.';
        $partId = Secrets::uuid();
        DB::table('work_parts')->insert(['id' => $partId, 'work_id' => $workId, 'part_no' => $o['partNo'] ?? 1,
            'status' => $o['partStatus'] ?? 'at_board', 'is_final' => true, 'first_submitted_at' => Clock::db()]);
        $revId = Secrets::uuid();
        DB::table('part_revisions')->insert(['id' => $revId, 'part_id' => $partId, 'revision_no' => 1, 'kind' => 'original',
            'body' => self::doc($text), 'body_text' => $text, 'word_count' => 6, 'content_hash' => "h-{$partId}", 'created_by' => $authorId,
            'created_at' => Clock::db()]);
        $id = Secrets::uuid();
        $now = Clock::now();
        DB::table('submissions')->insert(['id' => $id, 'part_id' => $partId, 'revision_id' => $revId, 'kind' => 'new',
            'status' => $o['status'] ?? 'at_board', 'language_code' => 'tr', 'submitted_at' => Clock::db($now),
            'target_at' => Clock::db($now->modify('+6 hours')), 'due_at' => Clock::db($now->modify('+24 hours'))]);

        return ['workId' => $workId, 'partId' => $partId, 'revisionId' => $revId, 'id' => $id];
    }

    protected function openCase(string $subId, string $opener, string $reason = 'borderline', bool $urgent = false): string
    {
        $id = Secrets::uuid();
        DB::table('board_cases')->insert(['id' => $id, 'submission_id' => $subId, 'subject_type' => 'submission', 'subject_id' => $subId,
            'reason' => $reason, 'is_urgent' => $urgent, 'opened_by' => $opener, 'opened_at' => Clock::db()]);

        return $id;
    }

    /** Reddedilmiş bir bölüm: karar yazılmış, yazar itiraz edebilir. */
    protected function rejected(string $authorId, string $decider): array
    {
        $s = $this->submission($authorId, ['status' => 'decided', 'partStatus' => 'rejected']);
        $d = Secrets::uuid();
        DB::table('review_decisions')->insert(['id' => $d, 'submission_id' => $s['id'], 'decided_by' => $decider, 'decider_kind' => 'editor',
            'outcome' => 'reject', 'reason_code' => 'R1', 'note_to_author' => 'Düzey uygun değil.', 'created_at' => Clock::db()]);

        return [...$s, 'decisionId' => $d];
    }

    protected function vote(string $m, string $caseId, string $vote, string $opinion, bool $guide = false, ?string $guideText = null): void
    {
        $this->board->vote($m, $caseId, ['vote' => $vote, 'opinion' => $opinion, 'guideExample' => $guide, 'guideText' => $guideText]);
    }

    protected function grounds(string $c = 'g'): string
    {
        return str_repeat($c, 60);
    }

    protected function commentOn(string $partId, string $by, string $status = 'pending', ?array $reply = null): string
    {
        $id = Secrets::uuid();
        DB::table('comments')->insert(['id' => $id, 'part_id' => $partId, 'author_account_id' => $by, 'parent_comment_id' => $reply['parent'] ?? null,
            'liked_aspect' => $reply ? null : 'Anlatım akıcı.', 'reply_body' => $reply['body'] ?? null, 'status' => $status, 'premoderated' => true,
            'screening_flag' => 'yellow', 'created_at' => Clock::db()]);

        return $id;
    }

    protected function publishedPart(string $authorId, array $o = []): array
    {
        $s = $this->submission($authorId, ['status' => 'decided', 'partStatus' => 'draft', ...$o]);
        DB::table('review_decisions')->insert(['id' => Secrets::uuid(), 'submission_id' => $s['id'], 'decided_by' => $authorId,
            'decider_kind' => 'editor', 'outcome' => 'publish', 'created_at' => Clock::db()]);
        DB::table('work_parts')->where('id', $s['partId'])->update(['status' => 'published', 'published_revision_id' => $s['revisionId'],
            'published_at' => Clock::db()]);
        DB::table('works')->where('id', $s['workId'])->update(['status' => 'active', 'first_published_at' => Clock::db()]);

        return $s;
    }

    protected function report(string $who, string $type, string $id, string $reason, ?string $detail = 'Ayrıntı.'): void
    {
        DB::table('reports')->insert(['id' => Secrets::uuid(), 'reporter_account_id' => $who, 'subject_type' => $type, 'subject_id' => $id,
            'reason' => $reason, 'detail' => $detail, 'created_at' => Clock::db()]);
    }

    protected function ackGuide(string $editor): void
    {
        $v = (int) DB::table('publishing_guide_entries')->where('language_code', 'tr')->where('effective_from', '<=', Clock::db())->max('version');
        if ($v > 0) {
            DB::table('guide_acknowledgements')->insertOrIgnore(['account_id' => $editor, 'language_code' => 'tr', 'version' => $v]);
        }
    }

    protected function appealOf(string $decisionId): string
    {
        return (string) DB::table('appeals')->where('subject_id', $decisionId)->value('id');
    }
}
