<?php

namespace App\Modules\Judging;

use App\Modules\Admin\AdminBase;
use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Hakemlik modülünün ortak işleri (judging-base.ts): hakem uygunluğu, beyan, sezon seçimi ve bildirim. Hakemin metne
 * erişimi yalnızca kimliksiz görünümle olur (JudgeService); burada metin okunmaz.
 */
class JudgingBase
{
    /** Etkin atama: çekilmiş ya da başkasına aktarılmış olmayan. */
    public const ACTIVE = ['assigned', 'in_progress', 'submitted'];

    public function __construct(public readonly AdminBase $admin, public readonly NotifyService $notify) {}

    /** Hakem görevi yoksa 403. */
    public function judge(string $me): void
    {
        if (! $this->admin->roles($me)->contains('role', 'judge')) {
            throw ApiError::forbidden();
        }
    }

    /**
     * Hakemliğin sezonu: okuma, değerlendirme ya da sonuç dönemindeki en yeni sezon; yoksa programın bugünkü sezonu.
     * Yazım dönemi süren bir sonraki sezon hakemliği etkilemez.
     */
    public function judgingSeason(): ?object
    {
        $p = $this->admin->program();

        return DB::table('seasons')->where('program_id', $p->id)->whereIn('status', ['reading', 'judging', 'results'])
            ->orderByDesc('season_year')->first() ?? $this->admin->currentSeason();
    }

    /** Sezonda hakem görevi olan (süresi dolmamış, kaldırılmamış, etkin hesap) kişiler; hesap başına bir satır. */
    public function judgesOf(string $seasonId, ?string $language = null): array
    {
        $q = DB::table('staff_roles as r')->join('profiles as p', 'p.account_id', '=', 'r.account_id')
            ->join('accounts as a', 'a.id', '=', 'r.account_id')
            ->where('r.role', 'judge')->whereNull('r.revoked_at')->where('a.status', 'active')
            ->where(fn ($q) => $q->whereNull('r.valid_until')->orWhere('r.valid_until', '>', Clock::db()))
            ->where(fn ($q) => $q->whereNull('r.season_id')->orWhere('r.season_id', $seasonId));
        if ($language) {
            $q->where(fn ($q) => $q->whereNull('r.language_code')->orWhere('r.language_code', $language));
        }
        $seen = [];
        foreach ($q->get(['r.account_id', 'p.pen_name', 'r.specialties']) as $r) {
            $r->specialties = AdminBase::json($r->specialties);
            $seen[$r->account_id] ??= $r;
        }

        return array_values($seen);
    }

    /** Beyan imzası: sezonda "başka çatışmam yok" satırı. */
    public function signedAt(string $accountId, string $seasonId): ?string
    {
        return DB::table('conflict_declarations')->where('declarer_account_id', $accountId)->where('season_id', $seasonId)
            ->where('reason', 'none')->whereNull('subject_account_id')->orderByDesc('declared_at')->value('declared_at');
    }

    public function signedSet(string $seasonId): array
    {
        return array_flip(DB::table('conflict_declarations')->where('season_id', $seasonId)->where('reason', 'none')
            ->whereNull('subject_account_id')->pluck('declarer_account_id')->all());
    }

    /** Hakemin sezondaki etkin atama sayısı (iş yükü). */
    public function loads(string $seasonId): array
    {
        return DB::table('judge_assignments as a')->join('judging_rounds as r', 'r.id', '=', 'a.round_id')
            ->where('r.season_id', $seasonId)->whereIn('a.status', self::ACTIVE)->groupBy('a.judge_account_id')
            ->selectRaw('a.judge_account_id, COUNT(*) AS n')->pluck('n', 'judge_account_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Eserin yazarları: yazar ve kabul etmiş ortak yazarlar (hakem olamaz, çatışma beyanı hepsi için bakılır). */
    public function authorsOf(string $workId): array
    {
        return [DB::table('works')->where('id', $workId)->value('author_account_id'),
            ...DB::table('work_contributors')->where('work_id', $workId)->where('status', 'accepted')->pluck('account_id')->all()];
    }

    /**
     * Bir eseri değerlendirebilecek hakemler, iş yükü azdan çoğa (eşitlikte tür uzmanlığı önce): beyanı imzalamış,
     * eserin yazarı olmayan, yazarla çatışma beyan etmemiş ve bu eserde zaten ataması olmayan.
     */
    public function candidates(string $roundId, string $seasonId, string $blindCode, string $language, string $genre): array
    {
        $workId = DB::table('blind_codes')->where('blind_code', $blindCode)->value('work_id') ?? throw ApiError::notFound();
        $authors = $this->authorsOf($workId);
        $signed = $this->signedSet($seasonId);
        $loads = $this->loads($seasonId);
        $conflicted = array_flip(DB::table('conflict_declarations')->whereIn('subject_account_id', $authors)
            ->where(fn ($q) => $q->whereNull('season_id')->orWhere('season_id', $seasonId))->pluck('declarer_account_id')->all());
        $already = array_flip(DB::table('judge_assignments')->where('round_id', $roundId)->where('blind_code', $blindCode)
            ->pluck('judge_account_id')->all());
        $out = array_values(array_filter($this->judgesOf($seasonId, $language), fn ($j) => isset($signed[$j->account_id])
            && ! in_array($j->account_id, $authors, true) && ! isset($conflicted[$j->account_id]) && ! isset($already[$j->account_id])));
        $coll = new \Collator('tr_TR');
        usort($out, fn ($a, $b) => (($loads[$a->account_id] ?? 0) <=> ($loads[$b->account_id] ?? 0))
            ?: ((int) in_array("genre:{$genre}", $b->specialties, true) <=> (int) in_array("genre:{$genre}", $a->specialties, true))
            ?: $coll->compare($a->pen_name, $b->pen_name));

        return $out;
    }

    /** Koordinatörlere uygulama içi bildirim (çekilme, eksik hakem). */
    public function tellCoordinators(array $payload, string $key): void
    {
        $ids = DB::table('staff_roles')->where('role', 'coordinator')->whereNull('revoked_at')->distinct()->pluck('account_id');
        foreach ($ids as $id) {
            $this->notify->notifyDecision($id, 'judging', [...$payload, 'to' => 'K-09'], "{$key}:{$id}");
        }
    }

    /** Pedagog ya da öğretmen: herhangi bir görevinde `pedagogy` uzmanlığı olan. */
    public function pedagogues(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return array_flip(DB::table('staff_roles')->whereIn('account_id', $ids)->whereNull('revoked_at')
            ->whereRaw("JSON_CONTAINS(specialties, '\"pedagogy\"')")->pluck('account_id')->all());
    }

    /** Kategorinin ödül yazmalarını işlem sonuna dek sıraya sokar (kategori satırı kilidi). */
    public static function lockCategory(string $categoryId): void
    {
        DB::table('categories')->where('id', $categoryId)->lockForUpdate()->value('id');
    }
}
