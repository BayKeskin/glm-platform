<?php

namespace App\Modules\Judging;

use App\Modules\Admin\Check;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * J-01 çıkar çatışması beyanı (E3; declaration.service.ts). Beyan sezon başınadır: tanınan katılımcılar rumuzla ayrı
 * satır, "başka çatışmam yok" satırı imzadır. İmza olmadan atama yapılmaz ve hakem eser göremez.
 */
class DeclarationService
{
    public const REASONS = ['kinship', 'student', 'business', 'friendship', 'other'];

    public function __construct(private readonly JudgingBase $base) {}

    public function page(string $me): array
    {
        $this->base->judge($me);
        $s = $this->base->judgingSeason();
        if (! $s) {
            return ['seasonId' => null, 'seasonYear' => null, 'signedAt' => null, 'weights' => Results::weights([]), 'conflicts' => []];
        }
        $rows = DB::table('conflict_declarations as d')->join('profiles as p', 'p.account_id', '=', 'd.subject_account_id')
            ->where('d.declarer_account_id', $me)->where('d.season_id', $s->id)->where('d.reason', '!=', 'none')
            ->orderBy('p.pen_name')->get(['p.pen_name', 'd.reason']);
        $at = $this->base->signedAt($me, $s->id);

        return ['seasonId' => $s->id, 'seasonYear' => (int) $s->season_year, 'signedAt' => $at ? Clock::parse($at) : null,
            'weights' => Results::weights($s->rules), 'conflicts' => $rows->map(fn ($r) => ['penName' => $r->pen_name, 'reason' => $r->reason])->all()];
    }

    /** Sezonda eseri olan katılımcılar arasında rumuzla arama (gerçek ad şifreli olduğundan aranmaz). */
    public function search(string $me, mixed $q): array
    {
        $this->base->judge($me);
        $q = Check::text($q, 'q', 2, 60);
        $s = $this->base->judgingSeason();
        if (! $s) {
            return [];
        }
        $like = '%'.addcslashes($q, '%_\\').'%';

        return DB::table('profiles as p')->where('p.pen_name', 'like', $like)
            ->whereExists(fn ($e) => $e->from('works as w')->whereColumn('w.author_account_id', 'p.account_id')->where('w.season_id', $s->id))
            ->orderBy('p.pen_name')->limit(20)->pluck('p.pen_name')->all();
    }

    /**
     * Gövde: conflicts [{penName, reason}], noOtherConflict, confidentiality. Beyan yenilenebilir; eklenen çatışma
     * silinmez. Sonradan beyan edilen çatışma, puanı gönderilmemiş atamayı çekilmeye döndürür; gönderilmiş puan
     * koordinatör onayı bekleyen çekilmeye döner (J-04 ile aynı yol).
     */
    public function sign(string $me, array $b): void
    {
        $this->base->judge($me);
        if (($b['noOtherConflict'] ?? false) !== true || ($b['confidentiality'] ?? false) !== true) {
            throw ApiError::make(422, 'validation', t('api.judging.mustConfirm'), ['confidentiality' => t('api.judging.mustConfirmField')]);
        }
        $conflicts = [];
        foreach (array_slice((array) ($b['conflicts'] ?? []), 0, 51) as $c) {
            $conflicts[] = ['penName' => Check::text($c['penName'] ?? null, 'conflicts', 2, 60), 'reason' => Check::enum($c['reason'] ?? null, 'conflicts', self::REASONS)];
        }
        if (count($conflicts) > 50) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['conflicts' => t('api.judging.tooMany')]);
        }
        $s = $this->base->judgingSeason() ?? throw ApiError::make(409, 'no_season', t('api.judging.noSeason'));
        $pens = array_values(array_unique(array_column($conflicts, 'penName')));
        $found = $pens ? DB::table('profiles')->whereIn('pen_name', $pens)->pluck('account_id', 'pen_name')->all() : [];
        $missing = array_values(array_filter($pens, fn ($p) => ! isset($found[$p])));
        if ($missing) {
            throw ApiError::make(422, 'unknown_pen_name', t('api.judging.unknownPen', ['names' => implode(', ', $missing)]));
        }
        $late = DB::transaction(function () use ($me, $s, $conflicts, $found) {
            DB::table('accounts')->where('id', $me)->lockForUpdate()->value('id');
            $have = array_flip(array_map(fn ($v) => $v ?? '', DB::table('conflict_declarations')->where('declarer_account_id', $me)
                ->where('season_id', $s->id)->pluck('subject_account_id')->all()));
            $late = 0;
            foreach ($conflicts as $c) {
                $id = $found[$c['penName']];
                if (isset($have[$id])) {
                    continue;
                }
                DB::table('conflict_declarations')->insert(['id' => Secrets::uuid(), 'declarer_account_id' => $me, 'subject_account_id' => $id,
                    'season_id' => $s->id, 'reason' => $c['reason'], 'declared_at' => Clock::db()]);
                $have[$id] = true;
                $codes = DB::table('blind_codes as b')->join('works as w', 'w.id', '=', 'b.work_id')->where('w.author_account_id', $id)->pluck('b.blind_code')->all();
                if (! $codes) {
                    continue;
                }
                DB::table('judge_assignments')->where('judge_account_id', $me)->whereIn('status', ['assigned', 'in_progress'])
                    ->whereIn('blind_code', $codes)->update(['status' => 'recused', 'recusal_reason' => 'known_author']);
                $late += DB::table('judge_assignments')->where('judge_account_id', $me)->where('status', 'submitted')
                    ->whereNull('recusal_requested_at')->whereIn('blind_code', $codes)
                    ->whereIn('round_id', fn ($q) => $q->from('judging_rounds')->select('id')->where('status', '!=', 'locked'))
                    ->update(['recusal_reason' => 'known_author', 'recusal_note' => t('api.judging.lateDeclarationNote'), 'recusal_requested_at' => Clock::db()]);
            }
            if (! isset($have[''])) {
                DB::table('conflict_declarations')->insert(['id' => Secrets::uuid(), 'declarer_account_id' => $me, 'subject_account_id' => null,
                    'season_id' => $s->id, 'reason' => 'none', 'declared_at' => Clock::db()]);
            }

            return $late;
        });
        if ($late) {
            $this->base->tellCoordinators(['event' => 'recusal', 'count' => (string) $late], "declaration:{$me}:".Clock::now()->format('Y-m-d\TH:i:s.u\Z'));
        }
    }
}
