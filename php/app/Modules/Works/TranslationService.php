<?php

namespace App\Modules\Works;

use App\Modules\Community\Phase2Rules;
use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * S-16 çeviri yönetimi (G1; translation.service.ts). Asıl yazar izin verir ve hedef dilleri seçer; çevirmen dalında
 * basamağı olan kullanıcı üstlenir; çeviri asıl esere bağlı ayrı bir `works` satırıdır ve bölüm bölüm normal yayın
 * hattından geçer. Çeviri yarışmaya ve listelere girmez (`is_noncompeting`, `listed = false`).
 */
class TranslationService
{
    /** Okura açık eser durumları: çeviri bunlardan birindeki eser için üstlenilir. */
    private const PUBLIC = ['active', 'completed', 'incomplete'];

    public function __construct(private readonly WorksBase $base, private readonly NotifyService $notify) {}

    public function lapseDays(): int
    {
        $s = $this->base->currentSeason();

        return (int) Phase2Rules::of($s['season']->rules ?? null)['translationLapseDays'];
    }

    private function langName(string $code): string
    {
        return DB::table('languages')->where('code', $code)->value('name_native') ?? $code;
    }

    private static function langs(mixed $raw): array
    {
        $v = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
    }

    /** Süresi dolan üstlenmeleri düşürür (görev ve sayfa açılışı). Çevirmene ve asıl yazara bildirim gider. */
    public function lapseDue(?DateTimeImmutable $now = null): int
    {
        $now ??= Clock::now();
        $cutoff = Clock::db($now->modify('-'.$this->lapseDays().' days'));
        $due = DB::table('translation_claims as c')->join('works as o', 'o.id', '=', 'c.original_work_id')
            ->where('c.status', 'active')->whereRaw('COALESCE(c.last_part_at, c.claimed_at) < ?', [$cutoff])
            ->get(['c.id', 'c.translator_account_id', 'c.translation_work_id', 'c.original_work_id', 'c.language_code', 'o.author_account_id', 'o.title']);
        foreach ($due as $c) {
            $hit = DB::transaction(function () use ($c, $now) {
                $n = DB::table('translation_claims')->where('id', $c->id)->where('status', 'active')
                    ->update(['status' => 'lapsed', 'ended_at' => Clock::db($now)]);
                if ($n) {
                    $this->closeEmptyWork($c->translation_work_id, $now);
                }

                return $n > 0;
            });
            if (! $hit) {
                continue;
            }
            $p = ['workId' => $c->translation_work_id, 'title' => $c->title, 'language' => $this->langName($c->language_code), 'event' => 'lapsed'];
            $this->notify->notifyDecision($c->translator_account_id, 'translation', $p, "tr-lapse-{$c->id}");
            $this->notify->notifyDecision($c->author_account_id, 'translation', [...$p, 'workId' => $c->original_work_id], "tr-lapse-o-{$c->id}");
        }

        return $due->count();
    }

    /** Yayımlanmış bölümü olmayan çeviri eseri geri çekilir; yayımlanmış bölümü olan kalır. */
    private function closeEmptyWork(string $translationWorkId, DateTimeImmutable $now): void
    {
        if (! DB::table('work_parts')->where('work_id', $translationWorkId)->where('status', 'published')->exists()) {
            DB::table('works')->where('id', $translationWorkId)->whereIn('status', ['draft', 'active'])
                ->update(['status' => 'withdrawn', 'withdrawn_at' => Clock::db($now)]);
        }
    }

    private function publishedParts(string $workId): int
    {
        return DB::table('work_parts')->where('work_id', $workId)->where('status', 'published')->count();
    }

    private function isTranslator(string $accountId): bool
    {
        $rank = DB::table('account_crafts')->where('account_id', $accountId)->where('craft_code', 'translator')->value('rank');

        return $rank !== null && $rank !== 'candidate';
    }

    // ------------------------------------------------------------ sayfa
    public function page(string $accountId, string $workId): array
    {
        $this->lapseDue();
        $w = DB::table('works')->where('id', $workId)->first(['id', 'title', 'author_account_id', 'original_work_id', 'language_code', 'status']);
        if (! $w || $w->original_work_id) {
            throw ApiError::notFound();
        }
        $owner = $w->author_account_id === $accountId ? $this->ownerView($w) : null;

        return ['workId' => $workId, 'owner' => $owner, 'translator' => $owner ? null : $this->translatorView($accountId),
            'lapseDays' => $this->lapseDays()];
    }

    private function ownerView(object $w): array
    {
        $grant = DB::table('translation_grants')->where('work_id', $w->id)->first();
        $langs = DB::table('languages')->where('code', '<>', $w->language_code)->orderBy('name_native')->get(['code', 'name_native', 'content_enabled']);
        $claims = DB::table('translation_claims as c')->join('profiles as p', 'p.account_id', '=', 'c.translator_account_id')
            ->where('c.original_work_id', $w->id)->orderByDesc('c.claimed_at')
            ->get(['c.id', 'c.language_code', 'c.status', 'c.machine', 'c.translation_work_id', 'c.ended_at', 'c.claimed_at', 'p.pen_name']);
        $published = $this->publishedParts($w->id);
        $names = $langs->pluck('name_native', 'code')->all();
        $granted = $grant && ! $grant->revoked_at;
        $target = $granted ? self::langs($grant->target_languages) : [];
        $rows = [];
        $seen = [];
        foreach ($claims as $c) {
            // Her dil için en yeni üstlenme; düşen ve geri alınanlar bilgi olarak görünür.
            if (isset($seen[$c->language_code])) {
                continue;
            }
            $seen[$c->language_code] = true;
            $rows[] = ['claimId' => $c->id, 'language' => $c->language_code, 'languageName' => $names[$c->language_code] ?? $c->language_code,
                'translatorPenName' => $c->pen_name, 'status' => $c->status, 'machine' => (bool) $c->machine,
                'publishedParts' => $this->publishedParts($c->translation_work_id), 'originalParts' => $published, 'endedAt' => $c->ended_at];
        }
        foreach ($target as $code) {
            if (! isset($seen[$code])) {
                $rows[] = ['claimId' => null, 'language' => $code, 'languageName' => $names[$code] ?? $code, 'translatorPenName' => null,
                    'status' => 'open', 'machine' => false, 'publishedParts' => 0, 'originalParts' => $published, 'endedAt' => null];
            }
        }

        return ['workTitle' => $w->title, 'granted' => $granted, 'languages' => $target,
            'allowMachine' => $granted && $grant->allow_machine, 'revokedAt' => $grant?->revoked_at,
            'options' => $langs->filter(fn ($l) => $l->content_enabled)->map(fn ($l) => ['code' => $l->code, 'name' => $l->name_native])->values()->all(),
            'closed' => $langs->reject(fn ($l) => $l->content_enabled)->map(fn ($l) => ['code' => $l->code, 'name' => $l->name_native])->values()->all(),
            'rows' => $rows, 'publishedParts' => $published];
    }

    private function translatorView(string $accountId): array
    {
        $eligible = $this->isTranslator($accountId);
        $days = $this->lapseDays();
        $mine = DB::table('translation_claims as c')->join('works as o', 'o.id', '=', 'c.original_work_id')
            ->join('languages as l', 'l.code', '=', 'c.language_code')->where('c.translator_account_id', $accountId)
            ->orderByDesc('c.claimed_at')->limit(50)
            ->get(['c.id', 'c.translation_work_id', 'c.language_code', 'c.status', 'c.machine', 'c.last_part_at', 'c.claimed_at', 'c.ended_at', 'o.title', 'l.name_native']);
        $open = [];
        if ($eligible) {
            $rows = DB::table('translation_grants as g')->join('works as w', 'w.id', '=', 'g.work_id')
                ->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
                ->whereNull('g.revoked_at')->whereIn('w.status', self::PUBLIC)->whereNull('w.original_work_id')
                ->where('w.section', '<>', 'little_pens')->where('w.author_account_id', '<>', $accountId)
                ->whereExists(fn ($q) => $q->from('work_parts as wp')->whereColumn('wp.work_id', 'w.id')->where('wp.status', 'published'))
                ->orderBy('w.title')->limit(200)
                ->get(['w.id', 'w.title', 'w.language_code', 'g.target_languages', 'g.allow_machine', 'p.pen_name']);
            $name = DB::table('languages')->where('content_enabled', true)->pluck('name_native', 'code')->all();
            $busy = DB::table('translation_claims')->where('status', 'active')->get(['original_work_id', 'language_code'])
                ->mapWithKeys(fn ($t) => [$t->original_work_id.':'.$t->language_code => true])->all();
            foreach ($rows as $r) {
                foreach (self::langs($r->target_languages) as $code) {
                    if (! isset($name[$code]) || $code === $r->language_code || isset($busy[$r->id.':'.$code])) {
                        continue;
                    }
                    $open[] = ['workId' => $r->id, 'title' => $r->title, 'language' => $r->language_code, 'targetLanguage' => $code,
                        'targetName' => $name[$code], 'machineAllowed' => (bool) $r->allow_machine, 'penName' => $r->pen_name];
                }
            }
        }

        return ['eligible' => $eligible, 'open' => $open, 'mine' => $mine->map(fn ($c) => ['claimId' => $c->id,
            'translationWorkId' => $c->translation_work_id, 'workTitle' => $c->title, 'language' => $c->language_code,
            'languageName' => $c->name_native, 'status' => $c->status, 'machine' => (bool) $c->machine,
            'publishedParts' => $this->publishedParts($c->translation_work_id),
            'lapsesAt' => $c->status === 'active' ? Clock::db(Clock::parse($c->last_part_at ?? $c->claimed_at)->modify("+{$days} days")) : null,
            'endedAt' => $c->ended_at])->all()];
    }

    // ------------------------------------------------------------ yazar: izin
    private function ownOriginal(string $accountId, string $workId): object
    {
        $w = $this->base->ownWork($accountId, $workId);
        if ($w->original_work_id) {
            throw ApiError::notFound();
        }

        return $w;
    }

    /** @param array{languages:list<string>, allowMachine:bool} $b */
    public function grant(string $accountId, string $workId, array $b): void
    {
        $w = $this->ownOriginal($accountId, $workId);
        if ($this->base->author($accountId)['age'] < 18 || $w->section === 'little_pens') {
            throw ApiError::make(403, 'adult_only', t('api.translation.grantAdult'));
        }
        if (! in_array($w->status, ['draft', 'active', 'completed', 'incomplete'], true)) {
            throw ApiError::make(409, 'work_closed', t('api.translation.workClosed'));
        }
        $langs = array_values(array_unique($b['languages']));
        if (! $langs) {
            throw ApiError::make(422, 'validation', t('api.translation.pickLanguage'), ['languages' => t('api.translation.pickLanguageField')]);
        }
        $ok = DB::table('languages')->whereIn('code', $langs)->where('content_enabled', true)->pluck('code')->all();
        if (array_filter($langs, fn ($l) => ! in_array($l, $ok, true) || $l === $w->language_code)) {
            throw ApiError::make(422, 'language_closed', t('api.translation.languageClosed'), ['languages' => t('api.translation.languageField')]);
        }
        $now = Clock::db();
        DB::transaction(function () use ($accountId, $workId, $b, $langs, $now) {
            $docId = DB::table('legal_documents')->where('kind', 'translation_license')->orderByDesc('effective_from')->value('id')
                ?? throw ApiError::make(409, 'license_text_missing', t('api.translation.licenseMissing'))->withGap('legal_publish');
            DB::table('translation_grants')->where('work_id', $workId)->lockForUpdate()->first();
            $consent = Secrets::uuid();
            DB::table('consents')->insert(['id' => $consent, 'account_id' => $accountId, 'document_id' => $docId,
                'subject_type' => 'work', 'subject_id' => $workId, 'granted_at' => $now]);
            // Önceki izin kayıtları kapanır; yenisi yazılır.
            DB::table('content_licenses')->where('work_id', $workId)->whereIn('kind', ['translation', 'machine_translation'])
                ->whereNull('revoked_at')->update(['revoked_at' => $now]);
            $lic = Secrets::uuid();
            DB::table('content_licenses')->insert(['id' => $lic, 'work_id' => $workId, 'kind' => 'translation', 'consent_id' => $consent, 'granted_at' => $now]);
            $mlic = null;
            if ($b['allowMachine']) {
                $mlic = Secrets::uuid();
                DB::table('content_licenses')->insert(['id' => $mlic, 'work_id' => $workId, 'kind' => 'machine_translation', 'consent_id' => $consent, 'granted_at' => $now]);
            }
            DB::table('translation_grants')->upsert([['work_id' => $workId, 'target_languages' => json_encode($langs),
                'allow_machine' => $b['allowMachine'], 'license_id' => $lic, 'machine_license_id' => $mlic, 'granted_at' => $now,
                'revoked_at' => null, 'on_revoke' => null]], ['work_id'],
                ['target_languages', 'allow_machine', 'license_id', 'machine_license_id', 'granted_at', 'revoked_at', 'on_revoke']);
            // Makine çevirisi izni kalkarsa süren makine çevirisi üstlenmeleri kapanır.
            if (! $b['allowMachine']) {
                $this->endClaims($workId, 'revoked', Clock::parse($now), true);
            }
        });
    }

    /**
     * Etkin üstlenmeleri kapatır (yalnızca makine çevirileri ya da hepsi); yayımlanmamış çeviri eseri geri çekilir.
     *
     * @return list<object>
     */
    private function endClaims(string $workId, string $status, DateTimeImmutable $now, bool $machineOnly = false): array
    {
        $q = DB::table('translation_claims')->where('original_work_id', $workId)->where('status', 'active');
        if ($machineOnly) {
            $q->where('machine', true);
        }
        $ended = $q->lockForUpdate()->get(['id', 'translator_account_id', 'translation_work_id'])->all();
        foreach ($ended as $c) {
            DB::table('translation_claims')->where('id', $c->id)->update(['status' => $status, 'ended_at' => Clock::db($now)]);
            $this->closeEmptyWork($c->translation_work_id, $now);
        }

        return $ended;
    }

    public function revoke(string $accountId, string $workId, string $onRevoke): void
    {
        $w = $this->ownOriginal($accountId, $workId);
        $now = Clock::now();
        $ended = DB::transaction(function () use ($workId, $onRevoke, $now) {
            $g = DB::table('translation_grants')->where('work_id', $workId)->lockForUpdate()->first(['revoked_at']);
            if (! $g || $g->revoked_at) {
                throw ApiError::make(409, 'not_granted', t('api.translation.notGranted'));
            }
            DB::table('translation_grants')->where('work_id', $workId)->update(['revoked_at' => Clock::db($now), 'on_revoke' => $onRevoke]);
            DB::table('content_licenses')->where('work_id', $workId)->whereIn('kind', ['translation', 'machine_translation'])
                ->whereNull('revoked_at')->update(['revoked_at' => Clock::db($now)]);
            $ended = $this->endClaims($workId, 'revoked', $now);
            if ($onRevoke === 'remove') {
                DB::table('works')->where('original_work_id', $workId)->whereNotIn('status', ['removed', 'withdrawn'])->update(['status' => 'removed']);
            }

            return $ended;
        });
        foreach ($ended as $n) {
            $this->notify->notifyDecision($n->translator_account_id, 'translation', ['workId' => $n->translation_work_id, 'title' => $w->title,
                'event' => $onRevoke === 'remove' ? 'revoked_removed' : 'revoked'], "tr-revoke-{$n->id}");
        }
    }

    // ------------------------------------------------------------ çevirmen
    /** @param array{workId:string, language:string, machine:bool, title:string} $b */
    public function claim(string $accountId, array $b): string
    {
        $this->lapseDue();
        $me = $this->base->author($accountId);
        if ($blocked = $this->base->block($accountId, $me['status'])) {
            throw ApiError::make(403, $blocked, t('api.translation.blocked'));
        }
        if ($me['age'] < 18) {
            throw ApiError::make(403, 'adult_only', t('api.translation.claimAdult'));
        }
        if (! $this->isTranslator($accountId)) {
            throw ApiError::make(403, 'no_translator_rank', t('api.translation.noRank'));
        }
        $o = DB::table('works')->where('id', $b['workId'])->whereNull('original_work_id')->first();
        if (! $o || ! in_array($o->status, self::PUBLIC, true) || $o->section === 'little_pens') {
            throw ApiError::notFound();
        }
        if ($o->author_account_id === $accountId) {
            throw ApiError::make(403, 'own_work', t('api.translation.ownWork'));
        }
        $g = DB::table('translation_grants')->where('work_id', $o->id)->first();
        if (! $g || $g->revoked_at || ! in_array($b['language'], self::langs($g->target_languages), true)) {
            throw ApiError::make(403, 'translation_not_allowed', t('api.translation.notAllowed'));
        }
        if ($b['machine'] && ! $g->allow_machine) {
            throw ApiError::make(403, 'machine_not_allowed', t('api.translation.machineNotAllowed'));
        }
        if (! DB::table('languages')->where('code', $b['language'])->where('content_enabled', true)->exists()) {
            throw ApiError::make(409, 'language_closed', t('api.translation.targetClosed'));
        }
        $now = Clock::db();
        try {
            $id = DB::transaction(function () use ($accountId, $b, $o, $now) {
                $docs = DB::table('legal_documents')->whereIn('kind', ['translation_license', 'content_license'])
                    ->orderByDesc('effective_from')->get(['id', 'kind']);
                $tl = $docs->firstWhere('kind', 'translation_license');
                $cl = $docs->firstWhere('kind', 'content_license');
                if (! $tl || ! $cl) {
                    throw ApiError::make(503, 'documents_missing', t('api.translation.documentsMissing'))->withGap('legal_publish');
                }
                $id = Secrets::uuid();
                DB::table('works')->insert(['id' => $id, 'author_account_id' => $accountId, 'translator_account_id' => $accountId,
                    'original_work_id' => $o->id, 'is_machine_translation' => $b['machine'], 'genre_code' => $o->genre_code,
                    'level_code' => $o->level_code, 'section' => $o->section, 'language_code' => $b['language'], 'is_serial' => $o->is_serial,
                    'estimated_parts' => $o->estimated_parts, 'title' => $b['title'], 'is_noncompeting' => true, 'listed' => false, 'created_at' => $now]);
                DB::table('translation_claims')->insert(['id' => Secrets::uuid(), 'original_work_id' => $o->id, 'language_code' => $b['language'],
                    'translator_account_id' => $accountId, 'translation_work_id' => $id, 'machine' => $b['machine'], 'claimed_at' => $now]);
                DB::table('ai_declarations')->insert(['work_id' => $id, 'used_none' => ! $b['machine'], 'used_other' => $b['machine'],
                    'detail' => $b['machine'] ? t('api.translation.machineDetail') : null]);
                $license = Secrets::uuid();
                $claimConsent = Secrets::uuid();
                DB::table('consents')->insert([
                    ['id' => $license, 'account_id' => $accountId, 'document_id' => $cl->id, 'subject_type' => 'work', 'subject_id' => $id, 'granted_at' => $now],
                    ['id' => $claimConsent, 'account_id' => $accountId, 'document_id' => $tl->id, 'subject_type' => 'work', 'subject_id' => $id, 'granted_at' => $now]]);
                DB::table('content_licenses')->insert([
                    ['id' => Secrets::uuid(), 'work_id' => $id, 'kind' => 'platform', 'consent_id' => $license, 'granted_at' => $now],
                    ['id' => Secrets::uuid(), 'work_id' => $id, 'kind' => 'translation', 'consent_id' => $claimConsent, 'granted_at' => $now]]);
                DB::table('account_crafts')->insertOrIgnore(['account_id' => $accountId, 'craft_code' => 'translator', 'rank' => 'candidate']);

                return $id;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ApiError::make(409, 'already_claimed', t('api.translation.alreadyClaimed'));
            }
            throw $e;
        }
        $this->notify->notifyDecision($o->author_account_id, 'translation', ['workId' => $o->id, 'title' => $o->title,
            'language' => $this->langName($b['language']), 'event' => 'claimed'], "tr-claim-{$id}");

        return $id;
    }

    public function release(string $accountId, string $claimId): void
    {
        $now = Clock::now();
        DB::transaction(function () use ($accountId, $claimId, $now) {
            $c = DB::table('translation_claims')->where('id', $claimId)->where('translator_account_id', $accountId)
                ->where('status', 'active')->lockForUpdate()->first() ?? throw ApiError::notFound();
            DB::table('translation_claims')->where('id', $c->id)->update(['status' => 'released', 'ended_at' => Clock::db($now)]);
            $this->closeEmptyWork($c->translation_work_id, $now);
        });
    }
}
