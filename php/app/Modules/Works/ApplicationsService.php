<?php

namespace App\Modules\Works;

use App\Modules\Community\Phase2Rules;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DocText;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * S-12 Yazarlar Bölümü ve terfi başvurusu (B10, B11; applications.service.ts). 18 yaş altı başvuramaz. Açık başvuru
 * varken ikincisi olmaz (veritabanı dizini); bir sezonda ret sonrası bir kez daha başvurulur. Yazarlar Bölümü statüsü
 * sezon sonuna kadardır; süresi dolan ve son bir yılda yaptırım almamış yazara tek adımlı yenileme sunulur. Usta
 * terfisinin ölçütleri bir öneridir ve sezon kurallarındadır; Üstad başvuruyla olunmaz.
 */
class ApplicationsService
{
    public const OPEN = ['submitted', 'under_review'];

    public const RESUME_MAX_WORDS = 300;

    public function __construct(private readonly WorksBase $base) {}

    /** Hesabın bir daldaki kayıtları: tamamlanmış eser, ödül ya da kısa liste, kaldırılmamış yaptırım. */
    public static function craftRecord(string $accountId, string $craft, ?string $since = null): array
    {
        $r = DB::selectOne(<<<'SQL'
            SELECT
              (SELECT COUNT(*) FROM works w JOIN genres g ON g.code = w.genre_code
                 WHERE w.author_account_id = ? AND g.craft_code = ? AND w.status = 'completed' AND (? IS NULL OR w.created_at >= ?)) AS completed,
              (SELECT COUNT(*) FROM works w JOIN genres g ON g.code = w.genre_code
                 WHERE w.author_account_id = ? AND g.craft_code = ? AND w.status <> 'draft' AND (? IS NULL OR w.created_at >= ?)) AS works,
              (SELECT COUNT(DISTINCT w.id) FROM works w JOIN genres g ON g.code = w.genre_code
                 LEFT JOIN awards a ON a.work_id = w.id AND a.revoked_at IS NULL AND a.announced_at IS NOT NULL
                 LEFT JOIN work_results r ON r.work_id = w.id AND r.shortlisted = 1 AND r.published_at IS NOT NULL
                 WHERE w.author_account_id = ? AND g.craft_code = ? AND (a.id IS NOT NULL OR r.work_id IS NOT NULL)) AS awards,
              (SELECT COUNT(*) FROM sanctions s WHERE s.account_id = ? AND s.lifted_at IS NULL AND (? IS NULL OR s.starts_at >= ?)) AS sanctions
            SQL, [$accountId, $craft, $since, $since, $accountId, $craft, $since, $since, $accountId, $craft, $accountId, $since, $since]);

        return ['completed' => (int) $r->completed, 'works' => (int) $r->works, 'awards' => (int) $r->awards, 'sanctions' => (int) $r->sanctions];
    }

    private function state(string $me): array
    {
        $author = $this->base->author($me);
        $season = $this->base->currentSeason();
        $rules = Phase2Rules::of($season['season']->rules ?? null);
        $held = DB::table('account_crafts')->where('account_id', $me)->get()->keyBy('craft_code');
        $now = Clock::now();
        $out = [];
        foreach (DB::table('crafts')->where('is_open', true)->orderBy('code')->get() as $c) {
            $h = $held->get($c->code);
            $valid = $h && (! $h->valid_until || Clock::parse($h->valid_until) > $now) ? $h : null;
            $rank = $valid?->rank;
            $target = $rank === 'master' ? null : ($rank === 'producer' ? 'master' : 'producer');
            $rec = self::craftRecord($me, $c->code);
            $criteria = $target === 'master' ? [
                ['key' => 'completed_works', 'met' => $rec['completed'] >= $rules['promotionMinCompleted'], 'value' => $rec['completed'], 'required' => (int) $rules['promotionMinCompleted']],
                ['key' => 'award_or_shortlist', 'met' => $rec['awards'] >= $rules['promotionMinAwards'], 'value' => $rec['awards'], 'required' => (int) $rules['promotionMinAwards']],
                ['key' => 'clean_record', 'met' => $rec['sanctions'] === 0, 'value' => $rec['sanctions'], 'required' => 0],
            ] : [];
            // Yenileme: Yazarlar Bölümü statüsü sona ermiş ve son bir yılda yaptırım yok
            $expired = $h && $h->rank === 'producer' && ! $valid;
            $renewal = $expired && self::craftRecord($me, $c->code, Clock::db($now->modify('-365 days')))['sanctions'] === 0;
            $titles = (json_decode((string) $c->rank_titles_i18n, true) ?: [])['tr'] ?? [];
            $out[] = ['code' => $c->code, 'name' => ReaderBase::i18n($c->name_i18n), 'rank' => $rank, 'rankTitle' => $rank ? ($titles[$rank] ?? null) : null,
                'validUntil' => Clock::parse($valid?->valid_until), 'target' => $target, 'criteria' => $criteria, 'renewalOffered' => $renewal];
        }

        return ['author' => $author, 'season' => $season, 'rules' => $rules, 'crafts' => $out];
    }

    public function page(string $me): array
    {
        $st = $this->state($me);
        $rows = DB::table('rank_applications as r')->join('crafts as c', 'c.code', '=', 'r.craft_code')->where('r.account_id', $me)
            ->orderByDesc('r.created_at')
            ->select(['r.id', 'r.target_rank', 'r.is_renewal', 'r.status', 'r.created_at', 'r.decided_at', 'r.decision_note', 'r.season_id', 'c.name_i18n'])
            // Kurul görüş yazdıktan sonra geri çekilen başvuru sezon sınırına sayılır (Hocam'ın kararı)
            ->selectRaw('EXISTS (SELECT 1 FROM rank_application_reviews v WHERE v.application_id = r.id AND v.verdict IS NOT NULL) AS reviewed')
            ->get();
        $open = $rows->first(fn ($r) => in_array($r->status, self::OPEN, true));
        $sid = $st['season']['season']->id ?? null;
        $inSeason = $sid ? $rows->filter(fn ($r) => $r->season_id === $sid && ($r->status !== 'withdrawn' || $r->reviewed))->count() : 0;

        return ['adult' => $st['author']['age'] >= 18, 'openApplicationId' => $open?->id, 'seasonLimitReached' => $inSeason >= $st['rules']['applicationsPerSeason'],
            'crafts' => $st['crafts'], 'history' => $rows->map(fn ($r) => ['id' => $r->id, 'craftName' => ReaderBase::i18n($r->name_i18n),
                'targetRank' => $r->target_rank, 'renewal' => (bool) $r->is_renewal, 'status' => $r->status, 'createdAt' => Clock::parse($r->created_at),
                'decidedAt' => Clock::parse($r->decided_at), 'note' => $r->status === 'rejected' ? $r->decision_note : null])->all()];
    }

    /**
     * Satır başına bir yayın: önce ad, sonra herhangi bir sırada yer, yayınevi, yıl. Parçalar noktalı virgülle,
     * satırda hiç yoksa virgülle ayrılır. Tek başına yazılan dört haneli ilk parça yıldır, kalanlar "place"te birleşir.
     */
    public static function publications(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/', $raw) as $l) {
            $l = trim($l);
            if ($l !== '') {
                $p = array_map('trim', explode(str_contains($l, ';') ? ';' : ',', $l));
                $name = array_shift($p);
                $year = null;
                $rest = [];
                foreach ($p as $x) {
                    if ($year === null && preg_match('/^\d{4}$/', $x)) {
                        $year = (int) $x;
                    } elseif ($x !== '') {
                        $rest[] = $x;
                    }
                }
                $out[] = ['name' => $name, 'place' => implode(', ', $rest), 'year' => $year];
            }
        }

        return $out;
    }

    /** Addan sonra yer, yayınevi ya da yıldan en az biri yeter; hata yoksa null. */
    private static function publicationsError(array $pubs): ?string
    {
        if (! $pubs) {
            return t('api.apply.publicationsMin');
        }
        if (count($pubs) > 10) {
            return t('api.apply.publicationsMax');
        }
        foreach ($pubs as $p) {
            $place = (string) ($p['place'] ?? '');
            $year = $p['year'] ?? null;
            if (mb_strlen($p['name']) < 2 || ($year === null && ! preg_match('/\p{L}{2}/u', $place))) {
                return t('api.apply.publicationsFormat');
            }
            if (mb_strlen($p['name']) > 200 || mb_strlen($place) > 500) {
                return t('api.apply.publicationsLong');
            }
            if ($year !== null && ($year < 1950 || $year > 2100)) {
                return t('api.apply.publicationsYear');
            }
        }

        return null;
    }

    /** Gövde: craft, target, renewal, resume, publications (dizi), sample, truth. */
    public function apply(string $me, array $b): string
    {
        $renewal = (bool) ($b['renewal'] ?? false);
        $resume = trim((string) ($b['resume'] ?? ''));
        $sample = trim((string) ($b['sample'] ?? ''));
        $pubs = (array) ($b['publications'] ?? []);
        $f = [];
        if (($b['truth'] ?? false) !== true) {
            $f['truth'] = t('api.apply.truthField');
        }
        if (! $renewal) {
            $rw = DocText::countWords($resume);
            if ($rw < 20) {
                $f['resume'] = t('api.apply.resumeMin');
            } elseif ($rw > self::RESUME_MAX_WORDS || mb_strlen($resume) > 4000) {
                $f['resume'] = t('api.apply.resumeMax', ['max' => self::RESUME_MAX_WORDS]);
            }
            if ($pubError = self::publicationsError($pubs)) {
                $f['publications'] = $pubError;
            }
            if (DocText::countWords($sample) < 100 || mb_strlen($sample) > 60000) {
                $f['sample'] = t('api.apply.sampleMin');
            }
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), $f);
        }
        $st = $this->state($me);
        if ($st['author']['status'] !== 'active') {
            throw ApiError::make(403, 'account_inactive', t('api.apply.inactive'));
        }
        if ($st['author']['age'] < 18) {
            throw ApiError::make(403, 'minor', t('api.apply.minor'));
        }
        $target = (string) ($b['target'] ?? '');
        $c = collect($st['crafts'])->firstWhere('code', (string) ($b['craft'] ?? ''))
            ?? throw ApiError::make(422, 'validation', t('api.apply.craft'), ['craftTarget' => t('api.admin.fieldChoice')]);
        if ($renewal) {
            if (! $c['renewalOffered'] || $target !== 'producer') {
                throw ApiError::make(409, 'renewal_unavailable', t('api.apply.renewalUnavailable'));
            }
        } elseif ($c['target'] !== $target) {
            throw ApiError::make(409, 'wrong_target', t($c['target'] === null ? 'api.apply.topRank' : 'api.apply.wrongTarget'));
        } elseif ($target === 'master' && collect($c['criteria'])->contains(fn ($x) => ! $x['met'])) {
            throw ApiError::make(409, 'criteria_unmet', t('api.apply.criteriaUnmet'));
        }
        $page = $this->page($me);
        if ($page['openApplicationId']) {
            throw ApiError::make(409, 'open_application', t('api.apply.open'));
        }
        if ($page['seasonLimitReached']) {
            throw ApiError::make(409, 'season_limit', t('api.apply.limit'));
        }
        $id = Secrets::uuid();
        try {
            DB::table('rank_applications')->insert(['id' => $id, 'account_id' => $me, 'craft_code' => $c['code'], 'target_rank' => $target,
                'season_id' => $st['season']['season']->id ?? null, 'resume_text' => $renewal ? '' : $resume, 'sample_text' => $renewal ? null : $sample,
                'publications' => json_encode($renewal ? [] : array_values($pubs), JSON_UNESCAPED_UNICODE), 'is_renewal' => $renewal,
                'truth_declared_at' => Clock::db(), 'created_at' => Clock::db()]);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ApiError::make(409, 'open_application', t('api.apply.open'));
            }
            throw $e;
        }

        return $id;
    }

    public function withdraw(string $me, string $id): void
    {
        $n = Secrets::isUuid($id) ? DB::table('rank_applications')->where('id', $id)->where('account_id', $me)->whereIn('status', self::OPEN)
            ->update(['status' => 'withdrawn', 'withdrawn_at' => Clock::db()]) : 0;
        if (! $n) {
            throw ApiError::notFound();
        }
    }
}
