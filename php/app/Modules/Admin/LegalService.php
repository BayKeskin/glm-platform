<?php

namespace App\Modules\Admin;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** K-17 hukuki metinler (F5, legal.service.ts). Yayımlanan sürüm değişmez; düzeltme yeni sürümdür. */
class LegalService
{
    public const KINDS = ['terms', 'privacy_notice', 'contest_rules', 'content_license', 'anthology_license', 'guardian_consent',
        'public_name_consent', 'translation_license', 'data_transfer_notice', 'conflict_declaration'];

    public function __construct(private readonly AdminBase $base) {}

    private function staff(string $me): array
    {
        return $this->base->need($me, 'legal_officer', 'coordinator', 'ustad');
    }

    private function editor(string $me): string
    {
        $r = $this->staff($me);
        if (! ($r['has'])('legal_officer')) {
            throw ApiError::make(403, 'forbidden', t('api.legal.officerOnly'));
        }

        return $r['role'];
    }

    private function inSeason(): bool
    {
        $s = $this->base->currentSeason();

        return $s && in_array($s->status, ['writing', 'completion', 'reading', 'judging'], true);
    }

    public function page(string $me): array
    {
        $r = $this->staff($me);
        $active = DB::table('accounts')->where('status', 'active')->count();
        $byDoc = DB::table('consents')->whereNull('revoked_at')->groupBy('document_id')
            ->selectRaw('document_id, COUNT(DISTINCT account_id) AS n')->pluck('n', 'document_id');
        $now = Clock::now();
        $draft = fn ($d) => ['id' => $d->id, 'kind' => $d->kind, 'version' => $d->version, 'languageCode' => $d->language_code,
            'regionCode' => $d->region_code, 'title' => $d->title, 'body' => $d->body, 'effectiveFrom' => Clock::parse($d->effective_from),
            'changeSummary' => $d->change_summary];

        return ['documents' => DB::table('legal_documents')->orderBy('kind')->orderByDesc('effective_from')->get()
            ->map(fn ($d) => ['id' => $d->id, 'kind' => $d->kind, 'version' => $d->version, 'languageCode' => $d->language_code,
                'regionCode' => $d->region_code, 'title' => $d->title, 'effectiveFrom' => Clock::parse($d->effective_from),
                'changeSummary' => $d->change_summary,
                'acceptedPct' => Clock::parse($d->effective_from) > $now || ! $active ? null
                    : min(100, (int) round(((int) ($byDoc[$d->id] ?? 0)) / $active * 100))])->all(),
            'drafts' => DB::table('legal_drafts')->orderByDesc('created_at')->get()->map($draft)->all(),
            'seasonInProgress' => $this->inSeason(), 'canEdit' => ($r['has'])('legal_officer')];
    }

    /** Gövde: id?, kind, version, languageCode, regionCode?, title, body, effectiveFrom (DateTimeImmutable), changeSummary. */
    public function saveDraft(string $me, array $b): string
    {
        $role = $this->editor($me);
        $region = Check::optText($b['regionCode'] ?? null, 'regionCode', 2, 2);
        $eff = $b['effectiveFrom'] ?? null;
        if (! $eff instanceof DateTimeImmutable) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['effectiveFrom' => t('api.admin.fieldDateTime')]);
        }
        $v = ['kind' => Check::enum($b['kind'] ?? null, 'kind', self::KINDS), 'version' => Check::text($b['version'] ?? null, 'version', 1, 20),
            'language_code' => Check::text($b['languageCode'] ?? null, 'languageCode', 2, 8), 'region_code' => $region ? strtoupper($region) : null,
            'title' => Check::text($b['title'] ?? null, 'title', 1, 120), 'body' => Check::text($b['body'] ?? null, 'body', 20, 60000),
            'effective_from' => Clock::db($eff), 'change_summary' => Check::text($b['changeSummary'] ?? null, 'changeSummary', 5, 1000),
            'updated_at' => Clock::db()];
        $dup = DB::table('legal_documents')->where('kind', $v['kind'])->where('version', $v['version'])->where('language_code', $v['language_code'])
            ->where(fn ($q) => $v['region_code'] ? $q->where('region_code', $v['region_code']) : $q->whereNull('region_code'))->exists();
        if ($dup) {
            throw ApiError::make(409, 'conflict', t('api.legal.versionTaken'), ['version' => t('api.legal.versionTakenField')]);
        }
        $id = ($b['id'] ?? null) ?: null;

        return DB::transaction(function () use ($id, $v, $me, $role) {
            if ($id) {
                if (! DB::table('legal_drafts')->where('id', AdminBase::uuid($id))->exists()) {
                    throw ApiError::make(404, 'not_found', t('api.legal.draftNotFound'));
                }
                DB::table('legal_drafts')->where('id', $id)->update($v);
            } else {
                $id = Secrets::uuid();
                DB::table('legal_drafts')->insert([...$v, 'id' => $id, 'created_by' => $me, 'created_at' => Clock::db()]);
            }
            AdminBase::audit($me, $role, 'legal.draft_save', 'legal_draft', $id, ['new' => ['kind' => $v['kind'], 'version' => $v['version']]]);

            return $id;
        });
    }

    public function deleteDraft(string $me, string $id): void
    {
        $role = $this->editor($me);
        DB::transaction(function () use ($id, $me, $role) {
            DB::table('legal_drafts')->where('id', AdminBase::uuid($id))->delete();
            AdminBase::audit($me, $role, 'legal.draft_delete', 'legal_draft', $id);
        });
    }

    public function publish(string $me, string $id, bool $confirmNotAgainst): void
    {
        $role = $this->editor($me);
        $d = DB::table('legal_drafts')->where('id', AdminBase::uuid($id))->first() ?? throw ApiError::make(404, 'not_found', t('api.legal.draftNotFound'));
        // Kurulumun yazdığı taslaklar hukuk onayı bekler: işaret ve yer tutucu kaldıkça yayımlanmaz.
        if (preg_match('/\[TASLAK\]/iu', $d->title) || preg_match('/\[\[[^\]]*\]\]/u', $d->title."\n".$d->body)) {
            throw ApiError::make(409, 'legal_draft_unfinished', t('api.legal.unfinished'))->withGap('legal_unfinished', [], ['taslak' => $id]);
        }
        if ($d->kind === 'contest_rules' && $this->inSeason() && ! $confirmNotAgainst) {
            throw ApiError::make(409, 'season_rules_change', t('api.legal.seasonRulesChange'));
        }
        DB::transaction(function () use ($d, $me, $role) {
            $pid = Secrets::uuid();
            DB::table('legal_documents')->insert(['id' => $pid, 'kind' => $d->kind, 'version' => $d->version, 'language_code' => $d->language_code,
                'region_code' => $d->region_code, 'title' => $d->title, 'body' => $d->body, 'effective_from' => $d->effective_from,
                'change_summary' => $d->change_summary, 'published_by' => $me]);
            DB::table('legal_drafts')->where('id', $d->id)->delete();
            AdminBase::audit($me, $role, 'legal.publish', 'legal_document', $pid, ['new' => ['kind' => $d->kind, 'version' => $d->version,
                'effectiveFrom' => $d->effective_from], 'reason' => $d->change_summary]);
        });
    }
}
