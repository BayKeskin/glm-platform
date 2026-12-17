<?php

namespace Tests\Feature\Judging;

use App\Modules\Judging\AwardsService;
use App\Modules\Judging\DeclarationService;
use App\Modules\Judging\JudgeService;
use App\Modules\Judging\ResultsService;
use App\Modules\Judging\RoundsService;
use App\Modules\Reader\ResultsService as ReaderResults;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminCase;

/**
 * Hakemlik sınamalarının ortak kurulumu (judging.test.ts / security.test.ts): tohumdaki 2026 sezonunda (değerlendirme)
 * sınamaya özgü bir kategori, görevliler, hakemler ve yayımlanmış tek bölümlük eserler. İşlem sonunda geri alınır.
 */
abstract class JudgingCase extends AdminCase
{
    protected RoundsService $rounds;

    protected JudgeService $judge;

    protected DeclarationService $decl;

    protected ResultsService $results;

    protected AwardsService $awards;

    protected ReaderResults $reader;

    protected string $season;

    protected string $category;

    protected string $coord;

    protected string $dataOff;

    protected string $theologian;

    protected string $editor;

    /** @var list<string> */
    protected array $judges = [];

    /** @var list<string> */
    protected array $authors = [];

    /** @var list<string> */
    protected array $works = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Okur görünümleri (reader_*) veritabanı saatiyle karşılaştırır; ilan anı da gerçek saatle yazılmalı
        Clock::real(true);
        $this->rounds = app(RoundsService::class);
        $this->judge = app(JudgeService::class);
        $this->decl = app(DeclarationService::class);
        $this->results = app(ResultsService::class);
        $this->awards = app(AwardsService::class);
        $this->reader = app(ReaderResults::class);
        $this->season = (string) DB::table('seasons')->where('season_year', 2026)->value('id');
    }

    /** Kategori, görevliler, $judgeCount hakem, $workCount yazar ve eser. */
    protected function build(string $genre, string $section, int $judgeCount, int $workCount): void
    {
        $this->category = Secrets::uuid();
        DB::table('categories')->insert(['id' => $this->category, 'season_id' => $this->season, 'genre_code' => $genre, 'level_code' => 'adult',
            'section' => $section, 'language_code' => 'tr', 'is_open' => true, 'judge_weight' => 0.6, 'reader_weight' => 0.4, 'min_votes' => 3]);
        $this->coord = $this->account('hk-koord');
        $this->dataOff = $this->account('hk-veri');
        $this->theologian = $this->account('hk-ilmi');
        $this->editor = $this->account('hk-editor');
        $this->give($this->coord, 'coordinator');
        $this->give($this->dataOff, 'data_officer');
        $this->give($this->theologian, 'board_member', ['theology']);
        for ($i = 0; $i < $judgeCount; $i++) {
            $j = $this->account("hk-hakem{$i}");
            $this->give($j, 'judge', [], ['season_id' => $this->season]);
            $this->judges[] = $j;
        }
        for ($i = 0; $i < $workCount; $i++) {
            $a = $this->account("hk-yazar{$i}");
            $this->authors[] = $a;
            $this->works[] = $this->publishedWork($a, "Sınama Eseri {$i}", $genre, $section);
        }
    }

    /** Tamamlanmış, yayımlanmış tek bölümlük eser; tamamlandıktan sonra ilk üç hakemden geçerli oy. */
    protected function publishedWork(string $author, string $title, string $genre, string $section): string
    {
        $w = Secrets::uuid();
        DB::table('works')->insert(['id' => $w, 'author_account_id' => $author, 'season_id' => $this->season, 'category_id' => $this->category,
            'genre_code' => $genre, 'level_code' => 'adult', 'section' => $section, 'language_code' => 'tr', 'is_serial' => false,
            'title' => $title, 'status' => 'completed', 'completed_at' => '2026-04-01 00:00:00']);
        $part = Secrets::uuid();
        DB::table('work_parts')->insert(['id' => $part, 'work_id' => $w, 'part_no' => 1, 'status' => 'draft', 'is_final' => true]);
        $text = "{$title}: sevgili kardeşim, bu mektubu yolun yarısında yazıyorum.";
        $rev = Secrets::uuid();
        DB::table('part_revisions')->insert(['id' => $rev, 'part_id' => $part, 'revision_no' => 1, 'kind' => 'original',
            'body' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]], JSON_UNESCAPED_UNICODE),
            'body_text' => $text, 'word_count' => 400, 'content_hash' => "h-{$part}", 'created_by' => $author]);
        $sub = Secrets::uuid();
        $now = Clock::db();
        DB::table('submissions')->insert(['id' => $sub, 'part_id' => $part, 'revision_id' => $rev, 'kind' => 'new', 'status' => 'decided',
            'language_code' => 'tr', 'target_at' => $now, 'due_at' => $now, 'decided_at' => $now]);
        DB::table('review_decisions')->insert(['id' => Secrets::uuid(), 'submission_id' => $sub, 'decided_by' => $this->editor,
            'decider_kind' => 'editor', 'outcome' => 'publish', 'read_seconds' => 100]);
        DB::table('work_parts')->where('id', $part)->update(['status' => 'published', 'published_revision_id' => $rev, 'published_at' => '2026-03-01 00:00:00']);
        foreach (array_slice($this->judges, 0, 3) as $r) {
            DB::table('votes')->insert(['id' => Secrets::uuid(), 'account_id' => $r, 'part_id' => $part, 'work_id' => $w, 'kind' => 'three_question',
                'q_theme' => 4, 'q_thought' => 4, 'q_recommend' => 4, 'created_at' => '2026-05-01 00:00:00']);
        }

        return $w;
    }

    /** $total 0–100 ölçeğinde verilir; hakem formu 1–5 aldığı için ×1/20 çevrilir. */
    protected function scoreBody(float $total, array $o = []): array
    {
        $total = max(1, $total / 20);

        return ['themeFit' => $total, 'accuracy' => $total, 'literaryValue' => $total, 'originality' => $total, 'readerImpact' => $total, 'depth' => $total, 'plot' => $total,
            'seriousAccuracyError' => false, 'accuracyErrorNote' => null,
            'rationale' => 'Mektubun sesi tutarlı; yolun ortasından yazılmış olması anlatıya gerilim katıyor.', 'shareWithAuthor' => true,
            'committeeNote' => null, ...$o];
    }

    protected function sign(string $j, array $conflicts = []): void
    {
        $this->decl->sign($j, ['conflicts' => $conflicts, 'noOtherConflict' => true, 'confidentiality' => true]);
    }

    protected function saveRound(string $stage, int $perWork, float $threshold, int $shortlist, string $opens, string $closes): void
    {
        $this->rounds->save($this->coord, ['categoryId' => $this->category, 'stage' => $stage, 'judgesPerWork' => $perWork,
            'threshold' => $threshold, 'shortlistSize' => $shortlist, 'opensAt' => Clock::parse($opens), 'closesAt' => Clock::parse($closes)]);
    }

    protected function roundId(string $stage): string
    {
        return (string) DB::table('judging_rounds')->where('category_id', $this->category)->where('stage', $stage)->value('id');
    }

    /** @return list<object> id, judge_account_id, blind_code, work_id */
    protected function assigned(string $roundId): array
    {
        return DB::table('judge_assignments as a')->join('blind_codes as b', 'b.blind_code', '=', 'a.blind_code')
            ->where('a.round_id', $roundId)->get(['a.id', 'a.judge_account_id', 'a.blind_code', 'b.work_id'])->all();
    }

    /** Okura görünen ödüller: [tür, eser]. */
    protected function publicAwards(): array
    {
        $c = collect($this->reader->page(2026, $this->category)['categories'])->firstWhere('categoryId', $this->category);

        return array_map(fn ($a) => [$a['kind'], $a['workId']], $c['awards'] ?? []);
    }

    protected function boardCase(string $workId): string
    {
        $id = Secrets::uuid();
        DB::table('board_cases')->insert(['id' => $id, 'subject_type' => 'work', 'subject_id' => $workId, 'reason' => 'other',
            'opened_by' => $this->coord, 'status' => 'decided', 'outcome' => 'remove', 'decided_at' => Clock::db()]);

        return $id;
    }
}
