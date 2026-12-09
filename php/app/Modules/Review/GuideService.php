<?php

namespace App\Modules\Review;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Y-10 Yayın Rehberi (C10, guide.service.ts). Rehberin sürümü tek sayaçtır: ilke değiştiren her güncelleme sürümü
 * artırır ve editörler yeni sürümü onaylamadan kuyruğa giremez. Sezon içinde katılımcı aleyhine değişiklik yapılmaz:
 * yeni ilke sezon bitiminden sonra yürürlüğe girer; açıklayıcı örnek eklemek serbesttir.
 */
class GuideService
{
    private const LANG = 'tr';

    public const SECTIONS = ['general', 'level', 'scripture', 'sacred_figures', 'decision'];

    public function __construct(private ReviewBase $base) {}

    public function currentVersion(): int
    {
        return (int) DB::table('publishing_guide_entries')->where('language_code', self::LANG)
            ->where('effective_from', '<=', Clock::db())->max('version');
    }

    public function page(string $accountId, ?string $q = null): array
    {
        ['has' => $has] = $this->base->need($accountId, 'editor', 'board_member', 'ustad');
        $season = $this->base->season();
        $now = Clock::now();
        $version = $this->currentVersion();
        $qb = DB::table('publishing_guide_entries')->where('language_code', self::LANG)->where('effective_from', '<=', Clock::db());
        $q = trim((string) $q);
        if ($q !== '') {
            $like = '%'.addcslashes(mb_substr($q, 0, 100), '%_\\').'%';
            $qb->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like)->orWhere('code', 'like', $like));
        }
        $seen = [];
        $entries = [];
        foreach ($qb->orderBy('code')->orderByDesc('version')->get() as $r) {
            if (isset($seen[$r->code])) {
                continue;
            }
            $seen[$r->code] = true;
            $entries[] = ['id' => $r->id, 'code' => $r->code, 'section' => $r->section, 'title' => $r->title, 'body' => $r->body,
                'examples' => json_decode($r->example_decisions ?? '[]', true) ?: [], 'version' => (int) $r->version,
                'effectiveFrom' => Clock::parse($r->effective_from)];
        }
        $history = DB::table('publishing_guide_entries')->where('language_code', self::LANG)
            ->orderByDesc('version')->orderBy('code')->limit(30)->get(['code', 'title', 'version', 'effective_from'])
            ->map(fn ($h) => ['code' => $h->code, 'title' => $h->title, 'version' => (int) $h->version,
                'effectiveFrom' => Clock::parse($h->effective_from), 'future' => Clock::parse($h->effective_from) > $now])->all();
        $ack = $has('editor') && DB::table('guide_acknowledgements')->where('account_id', $accountId)
            ->where('language_code', self::LANG)->where('version', '>=', $version)->exists();

        return [
            'version' => $version,
            'acknowledged' => $version === 0 || $ack,
            'canEdit' => $has('board_member') || $has('ustad'),
            'isEditor' => $has('editor'),
            'entries' => $entries,
            'history' => $history,
            'inSeason' => $season['id'] !== null && $season['endsAt'] !== null && $season['endsAt'] > $now,
            'q' => $q,
        ];
    }

    public function acknowledge(string $accountId): void
    {
        $this->base->need($accountId, 'editor');
        $version = $this->currentVersion();
        if ($version > 0) {
            DB::table('guide_acknowledgements')->insertOrIgnore(['account_id' => $accountId, 'language_code' => self::LANG,
                'version' => $version, 'acknowledged_at' => Clock::db()]);
        }
    }

    /** GuideEntryBody doğrulaması (contracts). */
    public static function validate(array $b): array
    {
        $txt = fn ($k, $max) => mb_substr(trim((string) ($b[$k] ?? '')), 0, $max + 1);
        $examples = $b['examples'] ?? [];
        if (is_string($examples)) {
            // Formda örnekler boş satırla ayrılır.
            $examples = preg_split('/\R\s*\R/u', $examples) ?: [];
        }
        $examples = array_values(array_filter(array_map(fn ($e) => trim((string) $e), (array) $examples), fn ($e) => $e !== ''));
        $d = ['code' => $txt('code', 20), 'section' => $b['section'] ?? 'general', 'title' => $txt('title', 200),
            'body' => $txt('body', 8000), 'examples' => $examples, 'explanatory' => filter_var($b['explanatory'] ?? false, FILTER_VALIDATE_BOOLEAN)];
        $f = [];
        if (! preg_match('/^[A-Z]{2,4}-\d+(\.\d+)?$/', $d['code'])) {
            $f['code'] = t('api.guide.codeFormat');
        }
        if (! in_array($d['section'], self::SECTIONS, true)) {
            $f['section'] = t('api.review.pickOutcome');
        }
        if ($d['title'] === '' || mb_strlen($d['title']) > 200) {
            $f['title'] = t('api.guide.titleField');
        }
        if ($d['body'] === '' || mb_strlen($d['body']) > 8000) {
            $f['body'] = t('api.guide.bodyField');
        }
        if (count($examples) > 20 || array_filter($examples, fn ($e) => mb_strlen($e) > 1000)) {
            $f['examples'] = t('api.guide.examplesField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.studio.formInvalid'), $f);
        }

        return $d;
    }

    public function upsert(string $accountId, array $input): void
    {
        ['has' => $has] = $this->base->need($accountId, 'board_member', 'ustad');
        $b = self::validate($input);
        $role = $has('ustad') ? 'ustad' : 'board_member';
        $season = $this->base->season();
        $now = Clock::now();
        DB::transaction(function () use ($b, $accountId, $role, $season, $now) {
            $latest = DB::table('publishing_guide_entries')->where('code', $b['code'])->where('language_code', self::LANG)
                ->orderByDesc('version')->lockForUpdate()->first();
            if ($b['explanatory']) {
                // Açıklayıcı örnek: ilke aynı kalır, sürüm artmaz, yeniden onay istenmez
                if (! $latest) {
                    throw ApiError::make(422, 'no_entry', t('api.guide.noEntry'));
                }
                DB::table('publishing_guide_entries')->where('id', $latest->id)
                    ->update(['example_decisions' => json_encode($b['examples'], JSON_UNESCAPED_UNICODE)]);
            } else {
                // Sürüm sayacı dil geneli: aynı anda iki güncelleme aynı sürümü almasın diye dil satırları kilitlenir.
                $max = (int) DB::table('publishing_guide_entries')->where('language_code', self::LANG)->lockForUpdate()->max('version');
                // Sezon içinde ilke değişikliği sezon sonundan itibaren yürürlüğe girer
                $effective = $season['endsAt'] && $season['endsAt'] > $now ? $season['endsAt'] : $now;
                DB::table('publishing_guide_entries')->insert(['id' => Secrets::uuid(), 'code' => $b['code'], 'language_code' => self::LANG,
                    'version' => $max + 1, 'section' => $b['section'], 'title' => $b['title'], 'body' => $b['body'],
                    'example_decisions' => json_encode($b['examples'], JSON_UNESCAPED_UNICODE), 'effective_from' => Clock::db($effective)]);
            }
            DB::table('audit_log')->insert(['actor_account_id' => $accountId, 'actor_role' => $role,
                'action' => $b['explanatory'] ? 'guide.add_example' : 'guide.upsert', 'subject_type' => 'publishing_guide_entry',
                'subject_id' => $latest->id ?? null,
                'old_data' => $latest ? json_encode(['title' => $latest->title, 'version' => (int) $latest->version], JSON_UNESCAPED_UNICODE) : null,
                'new_data' => json_encode(['code' => $b['code'], 'title' => $b['title']], JSON_UNESCAPED_UNICODE)]);
        });
    }
}
