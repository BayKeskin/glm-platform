<?php

namespace App\Modules\Admin;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** K-19 ayet ve hadis kaynakları (F8, scripture.service.ts). Düzeltme sürümlenir; doğrulama ikinci bir ilmî ekip üyesindendir. */
class ScriptureService
{
    public function __construct(private readonly AdminBase $base) {}

    private function team(string $me): array
    {
        $r = $this->base->need($me, 'board_member', 'coordinator', 'ustad');

        return ['role' => $r['role'], 'canEdit' => $r['theology']];
    }

    private function editor(string $me): string
    {
        $t = $this->team($me);

        return $t['canEdit'] ? $t['role'] : throw ApiError::forbidden();
    }

    public function page(string $me, ?string $kind, ?string $status): array
    {
        $t = $this->team($me);
        $q = DB::table('scripture_sources as s')->leftJoin('profiles as p', 'p.account_id', '=', 's.verified_by')->whereNull('s.replaced_by');
        if (in_array($kind, ['quran', 'hadith'], true)) {
            $q->where('s.kind', $kind);
        }
        match ($status) {
            'verified' => $q->whereNotNull('s.verified_at')->whereNull('s.unusable_reason'),
            'unverified' => $q->whereNull('s.verified_at')->whereNull('s.unusable_reason'),
            'unusable' => $q->whereNotNull('s.unusable_reason'),
            default => null,
        };

        return ['canEdit' => $t['canEdit'],
            'items' => $q->orderBy('s.kind')->orderBy('s.ref_label')->get(['s.id', 's.kind', 's.ref_label', 's.language_code', 's.content_text',
                's.translation_source', 's.authenticity', 's.verified_at', 's.unusable_reason', 's.version', 'p.pen_name as verifier'])
                ->map(fn ($s) => ['id' => $s->id, 'kind' => $s->kind, 'refLabel' => $s->ref_label, 'languageCode' => $s->language_code,
                    'content' => $s->content_text, 'translationSource' => $s->translation_source, 'authenticity' => $s->authenticity,
                    'verified' => (bool) $s->verified_at, 'verifiedBy' => $s->verifier, 'unusableReason' => $s->unusable_reason,
                    'version' => (int) $s->version])->all(),
            'suggestions' => DB::table('scripture_suggestions as g')->join('profiles as p', 'p.account_id', '=', 'g.suggested_by')
                ->where('g.status', 'open')->orderBy('g.created_at')
                ->get(['g.id', 'g.kind', 'g.cited_ref', 'g.quoted_text', 'g.language_code', 'g.created_at', 'p.pen_name'])
                ->map(fn ($g) => ['id' => $g->id, 'kind' => $g->kind, 'citedRef' => $g->cited_ref, 'quotedText' => $g->quoted_text,
                    'languageCode' => $g->language_code, 'suggestedBy' => $g->pen_name, 'createdAt' => Clock::parse($g->created_at)])->all()];
    }

    private static function values(array $b): array
    {
        $kind = Check::enum($b['kind'] ?? null, 'kind', ['quran', 'hadith']);

        return ['kind' => $kind, 'ref_label' => Check::text($b['refLabel'] ?? null, 'refLabel', 1, 120),
            'language_code' => Check::text($b['languageCode'] ?? null, 'languageCode', 2, 8),
            'content_text' => Check::text($b['content'] ?? null, 'content', 2, 4000),
            'translation_source' => Check::text($b['translationSource'] ?? null, 'translationSource', 1, 120),
            'authenticity' => $kind === 'hadith' ? Check::optText($b['authenticity'] ?? null, 'authenticity', 500) : null,
            'unusable_reason' => Check::optText($b['unusableReason'] ?? null, 'unusableReason', 500, 5)];
    }

    private static function dup(\Closure $f): void
    {
        try {
            DB::transaction($f);
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'conflict', t('api.scripture.duplicate'));
        }
    }

    public function add(string $me, array $b): void
    {
        $role = $this->editor($me);
        $v = self::values($b);
        self::dup(function () use ($v, $me, $role) {
            $id = Secrets::uuid();
            DB::table('scripture_sources')->insert([...$v, 'id' => $id, 'created_by' => $me]);
            AdminBase::audit($me, $role, 'scripture.add', 'scripture_source', $id, ['new' => ['ref' => $v['ref_label']]]);
        });
    }

    /** Düzeltme yeni sürümdür: eski satır replaced_by ile kapanır, yeni sürüm yeniden doğrulama bekler. */
    public function edit(string $me, string $id, array $b): void
    {
        $role = $this->editor($me);
        $v = self::values($b);
        $cur = DB::table('scripture_sources')->where('id', AdminBase::uuid($id))->whereNull('replaced_by')->first()
            ?? throw ApiError::make(404, 'not_found', t('api.scripture.notCurrent'));
        self::dup(function () use ($cur, $v, $me, $role) {
            // Eşsiz dizin yalnızca güncel sürümleri kapsar: eski satır önce kendine bağlanıp dizinden çıkarılır.
            DB::table('scripture_sources')->where('id', $cur->id)->update(['replaced_by' => $cur->id]);
            $next = Secrets::uuid();
            DB::table('scripture_sources')->insert([...$v, 'id' => $next, 'version' => $cur->version + 1, 'created_by' => $me]);
            DB::table('scripture_sources')->where('id', $cur->id)->update(['replaced_by' => $next]);
            // Alıntılar eski sürüme bağlı kalır; yeniden denetlenmez, yalnızca raporlanır.
            AdminBase::audit($me, $role, 'scripture.edit', 'scripture_source', $next, ['old' => ['id' => $cur->id, 'version' => (int) $cur->version,
                'content' => $cur->content_text], 'new' => ['version' => $cur->version + 1, 'content' => $v['content_text']]]);
        });
    }

    public function verify(string $me, string $id): void
    {
        $role = $this->editor($me);
        $cur = DB::table('scripture_sources')->where('id', AdminBase::uuid($id))->whereNull('replaced_by')->first(['id', 'created_by'])
            ?? throw ApiError::make(404, 'not_found', t('api.scripture.notFound'));
        if ($cur->created_by === $me) {
            throw ApiError::make(403, 'forbidden', t('api.scripture.selfVerify'));
        }
        DB::transaction(function () use ($cur, $me, $role) {
            DB::table('scripture_sources')->where('id', $cur->id)->update(['verified_by' => $me, 'verified_at' => Clock::db()]);
            AdminBase::audit($me, $role, 'scripture.verify', 'scripture_source', $cur->id);
        });
    }

    public function decide(string $me, string $id, array $b): void
    {
        $role = $this->editor($me);
        $decision = Check::enum($b['decision'] ?? null, 'decision', ['accept', 'reject']);
        $g = DB::table('scripture_suggestions')->where('id', AdminBase::uuid($id))->where('status', 'open')->first()
            ?? throw ApiError::make(404, 'not_found', t('api.scripture.suggestionNotFound'));
        $src = Check::optText($b['translationSource'] ?? null, 'translationSource', 120);
        if ($decision === 'accept' && ! $src) {
            throw ApiError::make(422, 'validation', t('api.scripture.needSource'), ['translationSource' => t('api.scripture.required')]);
        }
        self::dup(function () use ($g, $decision, $src, $me, $role) {
            $sourceId = null;
            if ($decision === 'accept') {
                $sourceId = Secrets::uuid();
                DB::table('scripture_sources')->insert(['id' => $sourceId, 'kind' => $g->kind, 'ref_label' => $g->cited_ref,
                    'language_code' => $g->language_code, 'content_text' => $g->quoted_text, 'translation_source' => $src, 'created_by' => $me]);
            }
            if (! DB::table('scripture_suggestions')->where('id', $g->id)->where('status', 'open')->update(['status' => $decision === 'accept' ? 'accepted' : 'rejected',
                'handled_by' => $me, 'handled_at' => Clock::db(), 'source_id' => $sourceId])) {
                throw ApiError::make(404, 'not_found', t('api.scripture.suggestionNotFound'));
            }
            AdminBase::audit($me, $role, "scripture.suggestion_{$decision}", 'scripture_suggestion', $g->id);
        });
    }
}
