<?php

namespace App\Modules\Waiting;

use App\Auth\Viewer;
use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Experts;
use App\Modules\Admin\ThemeService;
use App\Modules\Identity\GuardianService;
use App\Modules\Judging\JudgeService;
use App\Modules\Judging\JudgingBase;
use App\Modules\Review\AppealReviewService;
use App\Modules\Review\ApplicationsBoardService;
use App\Modules\Review\BoardService;
use App\Modules\Review\CommentModerationService;
use App\Modules\Review\CritiqueReviewService;
use App\Modules\Review\ReportQueueService;
use App\Modules\Review\ReviewService;
use App\Modules\Review\SecondReviewService;
use App\Modules\Works\StudioRules;
use App\Modules\Works\StudioService;
use App\Modules\Works\WorksBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Taxonomy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O-01 "Seni bekleyenler" (Hocam, 2026-12-30): gün ana girişten başlar. Oturum sahibinin karar, onay, düzeltme ya da
 * yanıt vermesi gereken işler; her satır işin yapıldığı ekrana götürür.
 *
 * Kural: yalnızca kişinin gerçekten yapabileceği iş yazılır, başkasının yapacağı iş yazılmaz. Kuyruklar kendi
 * servislerinden okunur; görev, çıkar çatışması ve "kendi kaydına bakamaz" kuralları böylece orada bir kez durur.
 * Koruma vakasının yalnızca sayısı görünür. Hakem satırı kör kodu ve eser adını taşımaz.
 */
class WaitingService
{
    /** Satırın düğmesindeki eylem (home.waiting.do_*). */
    private const ACTIONS = [
        'changes_requested' => 'fix', 'little_pens' => 'fix', 'critique_fix' => 'fix',
        'comments_reply' => 'reply', 'co_work' => 'reply', 'anthology' => 'reply', 'guardian' => 'reply',
        'work_start' => 'start', 'judge_sign' => 'sign', 'judge_score' => 'score', 'final_score' => 'score',
        'theme' => 'approve', 'season_extension' => 'approve', 'results_coordinator' => 'approve', 'results_data' => 'approve',
        'final_minutes' => 'approve', 'guide' => 'read', 'legal_draft' => 'publish', 'results_announce' => 'announce',
        'board_vote' => 'vote', 'board_finalize' => 'finalize', 'low_editors' => 'invite', 'empty_category' => 'assign', 'shift_handover' => 'assign',
        'shift_today' => 'open', 'notifications' => 'open', 'applications_watch' => 'open', 'list_failed' => 'open', 'queue_overdue' => 'open',
    ];

    /** @var list<array{kind:string, count:int, href:string, action:string, urgent:bool, role:?string, params:array}> */
    private array $rows = [];

    /** @return list<array{kind:string, count:int, href:string, action:string, urgent:bool, role:?string, params:array}> acil olanlar önce */
    public function of(Viewer $v): array
    {
        $this->rows = [];
        $me = $v->accountId;
        // Üst çubuktaki görevler süresi dolanı ve askıdaki hesabı ayırmaz; yetki için geçerli görevler okunur.
        $rows = app(AdminBase::class)->roles($me);
        $held = $rows->pluck('role')->unique()->values()->all();
        $all = Taxonomy::effectiveRoles($held);
        $can = fn (string ...$r) => (bool) array_intersect($r, $all);
        // Satırın hangi görevle geldiği: kişide o görev yoksa iş ona süperadmin kapsamıyla düşmüştür.
        $as = fn (string ...$r) => array_values(array_intersect($r, $held))[0] ?? 'superadmin';

        if ($can('safeguarding_officer')) {
            $this->from(fn () => $this->safeguarding($me, $as('safeguarding_officer')));
        }
        if ($can('editor')) {
            $this->from(fn () => $this->editorQueue($me));
            $this->from(fn () => $this->shiftToday($me));
            $this->from(fn () => $this->add('second_review', count(app(SecondReviewService::class)->page($me)['items']), href('Y-09'), 'editor'));
        }
        if ($can('editor', 'comment_moderator')) {
            $this->from(fn () => $this->add('comments_queue', app(CommentModerationService::class)->queue($me)['size'], href('Y-07'), $as('comment_moderator', 'editor')));
        }
        if ($can('editor', 'coordinator')) {
            $this->from(fn () => $this->reports($me, $as('editor', 'coordinator')));
            $this->from(fn () => $this->appeals($me, $as('editor', 'coordinator')));
            $this->from(fn () => $this->add('critiques', count(app(CritiqueReviewService::class)->queue($me)['items']), href('Y-14'), $as('editor', 'coordinator')));
        }
        if ($can('board_member')) {
            $this->from(fn () => $this->boardCases($me));
            if ($rows->contains(fn ($r) => $r->role === 'board_member' && in_array('theology', $r->specialties, true))) {
                $this->from(fn () => $this->theology($me));
            }
        }
        if ($can('board_member', 'superadmin')) {
            $this->from(fn () => $this->themes($me, $as('board_member')));
        }
        if ($can('applications_board', 'ustad')) {
            $this->from(fn () => $this->applications($me, $as('applications_board', 'ustad')));
        }
        if ($can('judge')) {
            $this->from(fn () => $this->judge($me));
        }
        if ($can('legal_officer', 'coordinator', 'ustad')) {
            $this->from(fn () => $this->dataRequests($as('legal_officer', 'coordinator', 'ustad')));
        }
        if ($can('legal_officer')) {
            $this->from(fn () => $this->add('legal_draft', DB::table('legal_drafts')->count(), href('K-17'), $as('legal_officer')));
        }
        if ($can('data_officer')) {
            $this->from(fn () => $this->dataOfficer($as('data_officer')));
        }
        if ($can('coordinator', 'data_officer')) {
            $this->from(fn () => $this->results($me, $can, $as));
        }
        if ($can('coordinator', 'ustad')) {
            $this->from(fn () => $this->management($me, $as('coordinator', 'ustad')));
        }
        if ($can('coordinator')) {
            $this->from(fn () => $this->coordinator($as('coordinator')));
        }
        if ($can('critic')) {
            $this->from(fn () => $this->add('critique_fix', DB::table('critiques')->where('critic_account_id', $me)->where('status', 'rejected')->count(), href('S-18'), 'critic'));
        }

        // Herkesin kendi işleri: yazar, ortak yazar, veli, öğretmen.
        $this->from(fn () => $this->author($v));
        if ($v->isGuardian) {
            $this->from(fn () => $this->guardian($me));
        }
        $this->from(fn () => $this->add('notifications', $v->unreadNotifications, href('O-13'), null));

        // Acil olanlar öne; kendi içinde yukarıdaki sıra korunur (sıralama kararlıdır).
        return collect($this->rows)->sortBy(fn ($r) => $r['urgent'] ? 0 : 1)->values()->all();
    }

    /** Tek bir kaynağın hatası ana sayfayı düşürmez: yetki reddi satır üretmez, beklenmeyen hata kayda geçer. */
    private function from(\Closure $source): void
    {
        try {
            $source();
        } catch (ApiError) {
            // Görev bu arada sona ermiş ya da koşul (ör. açık sezon) yok: bekleyen iş de yok.
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function add(string $kind, int $count, string $href, ?string $role, bool $urgent = false, array $params = []): void
    {
        if ($count > 0) {
            $this->rows[] = ['kind' => $kind, 'count' => $count, 'href' => $href, 'action' => self::ACTIONS[$kind] ?? 'review', 'urgent' => $urgent,
                'role' => $role, 'params' => $params];
        }
    }

    private static function soon(mixed $at, string $within): bool
    {
        $t = $at instanceof \DateTimeInterface ? $at : ($at ? Clock::parse($at) : null);

        return $t !== null && $t <= Clock::now()->modify($within);
    }

    // ------------------------------------------------------------ yayın denetimi
    private function editorQueue(string $me): void
    {
        $q = app(ReviewService::class)->queue($me);
        if ($q['guideLocked']) {
            $this->add('guide', 1, href('Y-10'), 'editor', true);

            return;
        }
        $mine = array_values(array_filter($q['items'], fn ($i) => $i['mine']));
        $rest = array_values(array_filter($q['items'], fn ($i) => ! $i['mine']));
        $near = fn ($items) => count(array_filter($items, fn ($i) => $i['nearDue']));
        $this->add('review_mine', count($mine), count($mine) === 1 ? href('Y-02', ['submissionId' => $mine[0]['submissionId']]) : href('Y-01'), 'editor', $near($mine) > 0);
        $this->add('review_queue', count($rest), href('Y-01'), 'editor', $near($rest) > 0, ['near' => $near($rest)]);
    }

    private function shiftToday(string $me): void
    {
        $today = StudioRules::dayIn(app(WorksBase::class)->timezone(), Clock::now());
        $this->add('shift_today', DB::table('editor_shifts')->where('account_id', $me)->where('shift_date', $today)->whereNull('cancelled_at')
            ->whereNull('handover_reason')->where('ends_at', '>', Clock::db())->count(), href('Y-11'), 'editor');
    }

    private function reports(string $me, string $role): void
    {
        $items = app(ReportQueueService::class)->queue($me)['items'];
        $child = count(array_filter($items, fn ($i) => $i['priority'] === 'child_safety'));
        $this->add('reports', count($items), href('Y-08'), $role, $child > 0, ['child' => $child]);
    }

    /** İtiraz listesi yalnızca kurul sayfasında (Y-04) durur; editör oraya giremez, bu yüzden en eski itiraz açılır. */
    private function appeals(string $me, string $role): void
    {
        $items = app(AppealReviewService::class)->list($me)['items'];
        // Çatışma beyan edilen kişinin itirazı listede görünse de açılamaz.
        $conflicted = DB::table('conflict_declarations as d')->join('appeals as a', 'a.appellant_account_id', '=', 'd.subject_account_id')
            ->where('d.declarer_account_id', $me)->where('d.reason', '!=', 'none')->pluck('a.id')->all();
        $items = array_values(array_filter($items, fn ($i) => ! in_array($i['appealId'], $conflicted, true)));
        if ($items) {
            $this->add('appeals', count($items), href('Y-06', ['appealId' => $items[0]['appealId']]), $role);
        }
    }

    private function boardCases(string $me): void
    {
        $open = app(BoardService::class)->list($me, ['status' => 'open'])['open'];
        $link = fn (array $c) => count($c) === 1 ? href('Y-05', ['caseId' => $c[0]['caseId']]) : href('Y-04');
        $vote = array_values(array_filter($open, fn ($c) => ! $c['mineVoted']));
        $final = array_values(array_filter($open, fn ($c) => $c['mineVoted'] && $c['decidable']));
        $urgent = fn (array $c) => (bool) array_filter($c, fn ($x) => $x['urgent']);
        $this->add('board_vote', count($vote), $link($vote), 'board_member', $urgent($vote));
        $this->add('board_finalize', count($final), $link($final), 'board_member', $urgent($final));
    }

    /** İlahiyat uzmanı kurul üyesi: ayet-hadis kaynağı önerileri ve hakemlerin işaretlediği doğruluk hataları. */
    private function theology(string $me): void
    {
        $this->add('scripture', DB::table('scripture_suggestions')->where('status', 'open')->count(), href('K-19'), 'board_member');
        $flags = DB::table('judge_scores as s')->join('judge_assignments as a', 'a.id', '=', 's.assignment_id')->join('judging_rounds as r', 'r.id', '=', 'a.round_id')
            ->where('s.serious_accuracy_error', true)->whereNotNull('s.locked_at')->whereNull('s.accuracy_verdict')->where('a.status', 'submitted')
            ->where('r.status', '!=', 'locked')->where('a.judge_account_id', '!=', $me)->pluck('r.season_id');
        $this->bySeason('accuracy', $flags, 'K-09', 'board_member');
    }

    private function themes(string $me, string $role): void
    {
        $svc = app(ThemeService::class);
        $s = app(AdminBase::class)->currentSeason();
        if ($s && $svc->canApprove($me)) {
            $page = $svc->page($me, $s->id);
            $this->add('theme', count(array_filter($page['themes'], fn ($t) => $t['canApprove'])), href('K-03', [], ['sezon' => $s->id]), $role);
        }
    }

    private function applications(string $me, string $role): void
    {
        $items = collect(app(ApplicationsBoardService::class)->list($me)['items']);
        $this->add('applications', $items->filter(fn ($i) => $i['votable'] && ! $i['mineDone'])->count(), href('Y-13'), $role);
        // Süperadmin kurul başvurusuna görüş yazamaz ama hepsini izler (Hocam, 2026-12-30).
        $this->add('applications_watch', $items->where('votable', false)->count(), href('Y-13'), 'superadmin');
    }

    // ------------------------------------------------------------ hakemlik
    private function judge(string $me): void
    {
        $base = app(JudgingBase::class);
        $s = $base->judgingSeason();
        if (! $s || in_array($s->status, ['draft', 'archived'], true)) {
            return;
        }
        if ($base->signedAt($me, $s->id) === null) {
            $this->add('judge_sign', 1, href('J-01'), 'judge');

            return;
        }
        $svc = app(JudgeService::class);
        $rounds = array_filter($svc->home($me)['rounds'], fn ($r) => ! $r['readOnly']);
        $left = array_sum(array_map(fn ($r) => $r['total'] - $r['submitted'], $rounds));
        $soon = (bool) array_filter($rounds, fn ($r) => $r['total'] > $r['submitted'] && self::soon($r['closesAt'], '+2 days'));
        $this->add('judge_score', $left, href('J-02'), 'judge', $soon);
        $score = 0;
        $minutes = 0;
        foreach ($svc->final($me) as $r) {
            if ($r['status'] !== 'open' || $r['readOnly']) {
                continue;
            }
            $missing = count(array_filter($r['items'], fn ($i) => $i['mine'] === null));
            $score += $missing;
            $minutes += $missing === 0 && ! $r['approvedByMe'] ? 1 : 0;
        }
        $this->add('final_score', $score, href('J-05'), 'judge');
        $this->add('final_minutes', $minutes, href('J-05'), 'judge');
    }

    // ------------------------------------------------------------ koruma, veri, hukuk
    /** Üstlenilmemiş vakalar ile kişinin kendi üstlendikleri; başka sorumlunun vakası sayılmaz. */
    private function safeguarding(string $me, string $role): void
    {
        $c = DB::table('safeguarding_cases')->where('status', '!=', 'closed')
            ->where(fn ($q) => $q->whereNull('assigned_to')->orWhere('assigned_to', $me))->get(['severity', 'assigned_to']);
        $free = $c->whereNull('assigned_to');
        $this->add('safeguarding_new', $free->count(), href('K-12'), $role, $free->contains(fn ($x) => in_array($x->severity, ['high', 'urgent'], true)));
        $this->add('safeguarding_mine', $c->count() - $free->count(), href('K-12'), $role);
    }

    private function dataRequests(string $role): void
    {
        $due = DB::table('data_requests')->whereIn('status', ['open', 'in_progress'])->pluck('due_at');
        $this->add('data_request', $due->count(), href('K-13'), $role, $due->contains(fn ($d) => self::soon($d, '+5 days')));
        $this->add('copyright', DB::table('copyright_claims')->whereNotIn('status', ['upheld', 'rejected'])->count(), href('K-13'), $role);
    }

    private function dataOfficer(string $role): void
    {
        $this->add('fraud', DB::table('fraud_flags')->where('status', 'open')->count(), href('K-08'), $role);
        $this->add('list_failed', DB::table('list_runs')->where('status', 'failed')
            ->where('started_at', '>', Clock::db(Clock::now()->modify('-2 days')))->count(), href('K-08'), $role, true);
    }

    /** Sonuç onayı iki ayrı kişiden gelir: diğer onayı veren kişiye ikinci onay satırı çıkmaz. */
    private function results(string $me, \Closure $can, \Closure $as): void
    {
        $rows = DB::table('category_results as r')->join('seasons as s', 's.id', '=', 'r.season_id')->where('s.status', '!=', 'archived')
            ->whereNull('r.announce_at')->get(['r.season_id', 'r.coordinator_approved_by', 'r.data_approved_by']);
        if ($can('coordinator')) {
            $this->bySeason('results_coordinator', $rows->filter(fn ($r) => ! $r->coordinator_approved_by && $r->data_approved_by !== $me)->pluck('season_id'),
                'K-10', $as('coordinator'));
            $this->bySeason('results_announce', $rows->filter(fn ($r) => $r->coordinator_approved_by && $r->data_approved_by)->pluck('season_id'),
                'K-10', $as('coordinator'));
        }
        // Süperadmin iki görevi de kapsar ama tek onay verebilir: aynı sonuç iki satırda sayılmaz.
        if ($can('data_officer')) {
            $this->bySeason('results_data', $rows->filter(fn ($r) => ! $r->data_approved_by && $r->coordinator_approved_by !== $me
                && ($r->coordinator_approved_by || ! $can('coordinator')))->pluck('season_id'), 'K-10', $as('data_officer'));
        }
    }

    // ------------------------------------------------------------ yönetim
    private function management(string $me, string $role): void
    {
        $this->bySeason('season_extension', DB::table('season_extensions')->where('status', 'pending')->where('proposed_by', '!=', $me)->pluck('season_id'), 'K-02', $role);
        $this->add('teachers', DB::table('institution_members')->where('member_role', 'teacher')->whereNull('approved_at')->whereNull('rejected_at')
            ->whereNull('ended_at')->where('account_id', '!=', $me)->count(), href('K-06'), $role);
        // Editör yetmediği için bekleyen eser talepleri: dilde editör tamamlanınca davet kendiliğinden gider.
        $waiting = DB::table('work_start_requests')->where('status', 'waiting')->pluck('language_code')
            ->countBy()->filter(fn ($n, $lang) => StudioService::languageEditorCount((string) $lang) < StudioService::MIN_LANGUAGE_EDITORS)->sum();
        $this->add('low_editors', (int) $waiting, href('K-21'), $role);
    }

    private function coordinator(string $role): void
    {
        $now = Clock::now();
        $this->add('queue_overdue', DB::table('editor_queue')->whereIn('status', ['queued_review', 'in_review'])->where('due_at', '<', Clock::db($now))->count(),
            href('Y-12'), $role, true);
        $hand = DB::table('editor_shifts')->whereNotNull('handover_reason')->whereNull('backup_called_at')->whereNull('cancelled_at')
            ->where('ends_at', '>', Clock::db($now))->orderBy('starts_at')->pluck('shift_date');
        if ($hand->isNotEmpty()) {
            $this->add('shift_handover', $hand->count(), href('Y-11', [], ['hafta' => substr((string) $hand[0], 0, 10)]), $role, true);
        }
        $this->bySeason('recusal', DB::table('judge_assignments as a')->join('judging_rounds as r', 'r.id', '=', 'a.round_id')
            ->whereNotNull('a.recusal_requested_at')->where('r.status', '!=', 'locked')->pluck('r.season_id'), 'K-09', $role);
        $this->bySeason('result_appeal', DB::table('appeals as a')->join('works as w', 'w.id', '=', 'a.subject_id')->where('a.subject_type', 'work_result')
            ->whereIn('a.status', AppealReviewService::OPEN)->pluck('w.season_id'), 'K-10', $role);
        if ($s = app(AdminBase::class)->currentSeason()) {
            $cats = DB::table('categories')->where('season_id', $s->id)->where('is_open', true)->get(['id', 'level_code', 'language_code']);
            $this->add('empty_category', count(array_filter(Experts::of($s->id, $cats), fn ($e) => $e['missing'])), href('K-04', [], ['sezon' => $s->id]), $role);
        }
    }

    /** Sezon seçimli ekranlar tek sezonu gösterir: satır, işin bulunduğu sezonu açar ve yalnızca onu sayar. */
    private function bySeason(string $kind, Collection $seasonIds, string $screen, string $role): void
    {
        foreach ($seasonIds->countBy() as $id => $n) {
            $this->add($kind, $n, href($screen, [], ['sezon' => $id]), $role);
        }
    }

    // ------------------------------------------------------------ yazar, veli, öğretmen
    private function author(Viewer $v): void
    {
        $me = $v->accountId;
        $fix = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->where('w.author_account_id', $me)
            ->where('w.section', '!=', 'little_pens')->whereIn('w.status', StudioService::OPEN_STATUSES)->where('p.status', 'changes_requested')
            ->orderBy('w.created_at')->orderBy('p.part_no')->get(['w.id', 'w.title', 'p.part_no']);
        foreach ($fix as $p) {
            $this->add('changes_requested', 1, href('S-06', ['workId' => $p->id, 'partNo' => (int) $p->part_no]), null, false,
                ['title' => $p->title, 'part' => (int) $p->part_no]);
        }
        $this->add('co_work', DB::table('work_contributors')->where('account_id', $me)->where('status', 'invited')->count(), href('S-20'), null);
        // 18 yaş altında antoloji yanıtını veli verir (V-03).
        if (! $v->isMinor) {
            $inv = DB::table('anthology_items as i')->join('anthologies as a', 'a.id', '=', 'i.anthology_id')->join('works as w', 'w.id', '=', 'i.work_id')
                ->where('w.author_account_id', $me)->where('i.status', 'invited')->whereNotNull('i.invited_at')->where('a.status', '!=', 'printed')
                ->where(fn ($q) => $q->whereNull('a.respond_by')->orWhere('a.respond_by', '>', Clock::db()))->orderBy('a.respond_by')->get(['i.id', 'w.title', 'a.respond_by']);
            foreach ($inv as $i) {
                $this->add('anthology', 1, href('S-14', ['invitationId' => $i->id]), null, self::soon($i->respond_by, '+3 days'), ['title' => $i->title]);
            }
        }
        foreach (DB::table('work_start_requests')->where('account_id', $me)->where('status', 'invited')->orderBy('invited_at')->get(['id', 'payload']) as $r) {
            $this->add('work_start', 1, href('S-02', [], ['talep' => $r->id]), null, false, ['title' => (string) (AdminBase::json($r->payload)['title'] ?? '')]);
        }
        // S-10 tek eseri gösterir: her eser kendi satırında.
        $comments = DB::table('comments as c')->join('work_parts as p', 'p.id', '=', 'c.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('w.author_account_id', $me)->whereIn('w.status', ['active', 'completed', 'incomplete'])->whereNull('c.parent_comment_id')->where('c.status', 'published')
            ->whereNotExists(fn ($q) => $q->from('comments as r')->whereColumn('r.parent_comment_id', 'c.id')->where('r.author_account_id', $me))
            ->whereNotExists(fn ($q) => $q->from('author_hidden_commenters as h')->whereColumn('h.commenter_account_id', 'c.author_account_id')->where('h.author_account_id', $me))
            ->groupBy('w.id', 'w.title')->orderBy('w.title')->selectRaw('w.id, w.title, COUNT(*) AS n')->get();
        foreach ($comments as $c) {
            $this->add('comments_reply', (int) $c->n, href('S-10', [], ['workId' => $c->id]), null, false, ['title' => $c->title]);
        }
        $this->add('little_pens', DB::table('little_pen_entries as e')->join('work_parts as p', 'p.work_id', '=', 'e.work_id')->where('e.submitted_by', $me)
            ->whereNull('e.withdrawn_at')->where('e.guardian_status', 'approved')->where('p.status', 'changes_requested')->count(), href('V-05'), null);
    }

    private function guardian(string $me): void
    {
        $req = app(GuardianService::class)->approvals($me)['requests'];
        $this->add('guardian', count($req), href('V-03'), 'guardian', (bool) array_filter($req, fn ($r) => self::soon($r['dueAt'], '+3 days')));
    }
}
