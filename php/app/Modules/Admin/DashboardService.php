<?php

namespace App\Modules\Admin;

use App\Modules\Works\StudioRules as R;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/** K-01: yönetim ana sayfası (dashboard.service.ts). Görünüm göreve göre sınırlıdır; koruma vakasının yalnızca sayısı görünür. */
class DashboardService
{
    /** Denetim kaydında yönetim işlemi sayılan eylem önekleri. */
    private const ADMIN_PREFIXES = ['season.', 'theme.', 'category.', 'role.', 'legal.', 'scripture.', 'fraud.', 'list.', 'program.', 'vote.',
        'account.', 'user.', 'institution.', 'teacher.', 'ranking.'];

    public function __construct(private readonly AdminBase $base) {}

    public function get(string $me): array
    {
        $r = $this->base->need($me, 'coordinator', 'ustad', 'data_officer', 'safeguarding_officer', 'legal_officer');
        $has = $r['has'];
        $wide = $has('coordinator') || $has('ustad') || $has('data_officer');
        $season = $this->base->currentSeason();
        $tz = $this->base->program()->timezone;
        $now = Clock::now();
        $today = R::dayIn($tz, $now);
        $from = Clock::db(R::dayStart($today, $tz));
        $to = Clock::db(R::dayStart(R::addDays($today, 1), $tz));
        $alerts = [];
        $add = function (string $kind, int $count) use (&$alerts) {
            if ($count > 0) {
                $alerts[] = ['kind' => $kind, 'count' => $count];
            }
        };
        $sgOpen = DB::table('safeguarding_cases')->whereIn('status', ['open', 'in_progress'])->count();
        $add('safeguarding', $sgOpen);
        // Yükseltilmiş acil vaka (1 saat üstlenilmedi): koordinatör yalnızca sayıyı görür, ayrıntıyı görmez.
        $add('safeguarding_overdue', DB::table('safeguarding_cases')->where('status', 'open')->whereNull('assigned_to')->whereNotNull('escalated_at')->count());
        // Yasal süresi yaklaşan veri talebi: son tarihe 5 gün ya da daha az.
        if ($has('coordinator') || $has('ustad') || $has('legal_officer') || $has('data_officer')) {
            $add('data_deadline', DB::table('data_requests')->whereIn('status', ['open', 'in_progress'])
                ->where('due_at', '<', Clock::db($now->modify('+5 days')))->count());
        }
        $todayStats = null;
        $queue = null;
        if ($wide) {
            $todayStats = ['newAccounts' => DB::table('accounts')->where('created_at', '>=', $from)->where('created_at', '<', $to)->count(),
                'incomingParts' => DB::table('work_parts')->where('first_submitted_at', '>=', $from)->where('first_submitted_at', '<', $to)->count(),
                'publishedParts' => DB::table('work_parts')->where('published_at', '>=', $from)->where('published_at', '<', $to)->count(),
                'activeReaders' => DB::table('reader_daily_activity')->where('activity_date', $today)->count()];
            $q = DB::table('editor_queue')->whereIn('status', ['queued_review', 'in_review'])->get(['due_at']);
            $overdue = $q->filter(fn ($x) => $x->due_at && Clock::parse($x->due_at) < $now)->count();
            $queue = ['waiting' => $q->count(), 'overdue' => $overdue];
            $add('overdue', $overdue);
            if ($season) {
                $cats = DB::table('categories')->where('season_id', $season->id)->where('is_open', true)->get(['id', 'level_code', 'language_code']);
                $add('empty_category', count(array_filter(Experts::of($season->id, $cats), fn ($e) => $e['missing'])));
            }
            $add('fraud', DB::table('fraud_flags')->where('status', 'open')->count());
            $add('ai_budget', DB::table('audit_log')->where('action', 'ai.budget_exceeded')->where('created_at', '>', Clock::db($now->modify('-1 day')))->count());
            $add('list_failed', DB::table('list_runs')->where('status', 'failed')->where('started_at', '>', Clock::db($now->modify('-2 days')))->count());
        }
        $recent = $wide ? DB::table('audit_log as a')->leftJoin('profiles as p', 'p.account_id', '=', 'a.actor_account_id')
            ->where(function ($q) {
                foreach (self::ADMIN_PREFIXES as $x) {
                    $q->orWhere('a.action', 'like', $x.'%');
                }
            })->orderByDesc('a.id')->limit(10)->get(['a.created_at', 'a.action', 'a.reason', 'p.pen_name'])
            ->map(fn ($x) => ['at' => Clock::parse($x->created_at), 'actor' => $x->pen_name, 'action' => $x->action, 'reason' => $x->reason])->all() : [];
        $next = $season ? AdminBase::nextOf($season->status) : null;
        $col = $season ? (AdminBase::BOUNDARY[$season->status] ?? null) : null;

        return ['limited' => ! $wide, 'today' => $todayStats, 'queue' => $queue, 'safeguardingOpen' => $sgOpen, 'alerts' => $alerts, 'recent' => $recent,
            'season' => $season ? ['id' => $season->id, 'name' => AdminBase::tr($season->name_i18n), 'status' => $season->status, 'nextStatus' => $next,
                'nextAt' => $next && $col ? Clock::parse($season->{$col}) : null] : null];
    }
}
