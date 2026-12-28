<?php

namespace App\Modules\Protection;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * K-12: koruma vakaları (F6, safeguarding.service.ts). Yalnızca koruma sorumlusu görür; notlar şifreli saklanır;
 * bu ekrana her erişim denetim kaydına yazılır. Çocuk hesabında yalnızca rumuz döner (CLAUDE.md kural 4).
 */
class SafeguardingService
{
    public const SEVERITY = ['low', 'medium', 'high', 'urgent'];

    public const CLOSURE = ['resolved', 'false_alarm', 'referred'];

    public function __construct(private readonly AdminBase $base) {}

    private function officer(string $me): void
    {
        $this->base->need($me, 'safeguarding_officer');
    }

    private static function excerpt(?string $s, int $n = 400): ?string
    {
        return $s === null || $s === '' ? null : (mb_strlen($s) > $n ? mb_substr($s, 0, $n).'…' : $s);
    }

    private function load(string $id): object
    {
        return DB::table('safeguarding_cases')->where('id', AdminBase::uuid($id))->first()
            ?? throw ApiError::make(404, 'not_found', t('api.protection.caseMissing'));
    }

    /** Üstlenilmiş ve kapanmamış olmalı; yalnızca üstlenen sorumlu işlem yapar. */
    private function mine(string $me, string $id, bool $lock = false): object
    {
        $q = DB::table('safeguarding_cases')->where('id', AdminBase::uuid($id));
        $c = ($lock ? $q->lockForUpdate() : $q)->first() ?? throw ApiError::make(404, 'not_found', t('api.protection.caseMissing'));
        if ($c->status === 'closed') {
            throw ApiError::make(409, 'case_closed', t('api.protection.caseClosed'));
        }
        if ($c->assigned_to !== $me) {
            throw ApiError::make(409, 'claim_first', t('api.protection.claimFirst'));
        }

        return $c;
    }

    private static function ageGroup(string $birth, int $penUntil, int $guardianUntil): string
    {
        $age = ReaderBase::age($birth);

        return $age < $penUntil ? 'under_pen_name_age' : ($age < $guardianUntil ? 'minor' : 'adult');
    }

    private function items(string $me): array
    {
        $now = Clock::now()->getTimestamp();
        $rows = DB::table('safeguarding_cases as c')->join('accounts as a', 'a.id', '=', 'c.subject_account_id')
            ->join('profiles as p', 'p.account_id', '=', 'c.subject_account_id')->join('regions as r', 'r.code', '=', 'a.region_code')
            ->leftJoin('profiles as o', 'o.account_id', '=', 'c.assigned_to')->where('c.status', '!=', 'closed')
            ->get(['c.id', 'c.source', 'c.concern', 'c.severity', 'c.status', 'c.opened_at', 'c.assigned_to', 'c.escalated_at', 'p.pen_name',
                'o.pen_name as officer', 'a.birth_date', 'r.pen_name_required_until_age as pen_until', 'r.guardian_until_age as guardian_until']);
        $items = $rows->map(function ($r) use ($me, $now) {
            $urgent = $r->severity === 'urgent' && $r->assigned_to === null;
            $elapsed = ($now - Clock::parse($r->opened_at)->getTimestamp()) / 60;

            return ['id' => $r->id, 'penName' => $r->pen_name, 'source' => $r->source, 'concern' => $r->concern, 'severity' => $r->severity,
                'status' => $r->status, 'openedAt' => Clock::parse($r->opened_at), 'assignedTo' => $r->officer, 'assignedToMe' => $r->assigned_to === $me,
                'escalated' => $r->escalated_at !== null, 'minutesLeft' => $urgent ? (int) floor(Rules::ESCALATION_MINUTES - $elapsed) : null,
                'ageGroup' => self::ageGroup($r->birth_date, (int) $r->pen_until, (int) $r->guardian_until)];
        })->all();
        $rank = fn ($s) => array_search($s, self::SEVERITY, true);
        usort($items, fn ($a, $b) => $rank($b['severity']) <=> $rank($a['severity']) ?: $a['openedAt'] <=> $b['openedAt']);

        return $items;
    }

    /** İlgili içerik: kaynak türüne göre kısa etiket ve alıntı. İçerik silinmişse null. */
    private function content(object $c): ?array
    {
        $t = $c->source_ref_type;
        $id = $c->source_ref_id;
        if (! $t || ! $id) {
            return null;
        }
        $label = fn ($r) => t('api.protection.partLabel', ['title' => $r->title, 'no' => $r->part_no]);
        if ($t === 'comment') {
            $r = DB::table('comments as m')->join('work_parts as p', 'p.id', '=', 'm.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                ->where('m.id', $id)->first(['m.liked_aspect', 'm.improvable_aspect', 'm.reply_body', 'w.title', 'p.part_no']);

            return $r ? ['type' => $t, 'label' => $label($r),
                'excerpt' => self::excerpt(implode(' / ', array_filter([$r->liked_aspect, $r->improvable_aspect, $r->reply_body])))] : null;
        }
        if ($t === 'submission') {
            $r = DB::table('submissions as s')->join('part_revisions as v', 'v.id', '=', 's.revision_id')->join('work_parts as p', 'p.id', '=', 's.part_id')
                ->join('works as w', 'w.id', '=', 'p.work_id')->where('s.id', $id)->first(['w.title', 'p.part_no', 'v.body_text']);

            return $r ? ['type' => $t, 'label' => $label($r), 'excerpt' => self::excerpt($r->body_text)] : null;
        }
        if ($t === 'part') {
            $r = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->leftJoin('part_revisions as v', 'v.id', '=', 'p.published_revision_id')
                ->where('p.id', $id)->first(['w.title', 'p.part_no', 'v.body_text']);

            return $r ? ['type' => $t, 'label' => $label($r), 'excerpt' => self::excerpt($r->body_text)] : null;
        }
        if ($t === 'work') {
            $w = DB::table('works')->where('id', $id)->first(['title', 'synopsis']);

            return $w ? ['type' => $t, 'label' => $w->title, 'excerpt' => self::excerpt($w->synopsis)] : null;
        }

        return ['type' => $t, 'label' => $t, 'excerpt' => null];
    }

    private function detail(string $me, string $id, array $list): array
    {
        $c = $this->load($id);
        $it = collect($list)->firstWhere('id', $c->id);
        if (! $it) {
            // Kapalı vaka: listede yok, aynı biçimde kurulur.
            $a = DB::table('accounts as a')->join('profiles as p', 'p.account_id', '=', 'a.id')->join('regions as r', 'r.code', '=', 'a.region_code')
                ->where('a.id', $c->subject_account_id)->first(['p.pen_name', 'a.birth_date', 'r.pen_name_required_until_age as pu', 'r.guardian_until_age as gu']);
            $officer = $c->assigned_to ? DB::table('profiles')->where('account_id', $c->assigned_to)->value('pen_name') : null;
            $it = ['id' => $c->id, 'penName' => $a->pen_name, 'source' => $c->source, 'concern' => $c->concern, 'severity' => $c->severity,
                'status' => $c->status, 'openedAt' => Clock::parse($c->opened_at), 'assignedTo' => $officer, 'assignedToMe' => $c->assigned_to === $me,
                'escalated' => $c->escalated_at !== null, 'minutesLeft' => null, 'ageGroup' => self::ageGroup($a->birth_date, (int) $a->pu, (int) $a->gu)];
        }
        $link = DB::table('guardian_links as l')->leftJoin('profiles as g', 'g.account_id', '=', 'l.guardian_account_id')
            ->where('l.child_account_id', $c->subject_account_id)->orderByDesc('l.requested_at')->first(['l.status', 'g.pen_name']);
        $previous = DB::table('safeguarding_cases')->where('subject_account_id', $c->subject_account_id)->where('id', '!=', $c->id)
            ->orderByDesc('opened_at')->limit(20)->get(['id', 'concern', 'severity', 'status', 'opened_at', 'closure_kind']);

        return [...$it, 'notes' => FieldCrypto::decryptNullable($c->notes, $c->id), 'guardianIsConcern' => (bool) $c->guardian_is_concern,
            'guardianContactedAt' => Clock::parse($c->guardian_contacted_at), 'authorityReferredAt' => Clock::parse($c->authority_referred_at),
            'closureKind' => $c->closure_kind, 'closureReason' => $c->closure_reason, 'accountFrozen' => $this->frozen($c->subject_account_id),
            'guardian' => ['linked' => (bool) $link, 'penName' => $link->pen_name ?? null, 'status' => $link->status ?? 'none'],
            'content' => $this->content($c),
            'previous' => $previous->map(fn ($p) => ['id' => $p->id, 'concern' => $p->concern, 'severity' => $p->severity, 'status' => $p->status,
                'openedAt' => Clock::parse($p->opened_at), 'closureKind' => $p->closure_kind])->all()];
    }

    private function frozen(string $accountId): bool
    {
        return DB::table('sanctions')->where('account_id', $accountId)->where('kind', 'suspension')->where('reason_code', 'safeguarding')
            ->whereNull('lifted_at')->exists();
    }

    public function page(string $me, ?string $caseId = null): array
    {
        $this->officer($me);
        if ($caseId !== null) {
            AdminBase::uuid($caseId);
        }
        // Erişim kaydı: liste ve her ayrıntı görüntüleme ayrı satırdır; notlar kayda yazılmaz.
        AdminBase::audit($me, 'safeguarding_officer', 'safeguarding.view', 'safeguarding_case', $caseId, ['reason' => $caseId ? 'ayrıntı' : 'liste']);
        $items = $this->items($me);

        return ['items' => $items, 'selected' => $caseId ? $this->detail($me, $caseId, $items) : null, 'escalationMinutes' => Rules::ESCALATION_MINUTES];
    }

    public function claim(string $me, string $id): void
    {
        $this->officer($me);
        DB::transaction(function () use ($me, $id) {
            $c = DB::table('safeguarding_cases')->where('id', AdminBase::uuid($id))->lockForUpdate()->first()
                ?? throw ApiError::make(404, 'not_found', t('api.protection.caseMissing'));
            if ($c->status === 'closed') {
                throw ApiError::make(409, 'case_closed', t('api.protection.caseClosed'));
            }
            if ($c->assigned_to === $me) {
                return;
            }
            // Başkasının üstlendiği vakayı yalnızca yükseltilmiş vakada yedek sorumlu devralır.
            if ($c->assigned_to && $c->escalated_at === null) {
                throw ApiError::make(409, 'already_claimed', t('api.protection.alreadyClaimed'));
            }
            DB::table('safeguarding_cases')->where('id', $c->id)
                ->update(['assigned_to' => $me, 'assigned_at' => Clock::db(), 'status' => $c->status === 'referred' ? 'referred' : 'in_progress']);
            AdminBase::audit($me, 'safeguarding_officer', 'safeguarding.claim', 'safeguarding_case', $c->id,
                ['old' => ['assignedTo' => $c->assigned_to], 'new' => ['assignedTo' => $me]]);
        });
    }

    /** Gövde: severity, notes, guardianIsConcern. */
    public function update(string $me, string $id, array $b): void
    {
        $this->officer($me);
        $severity = Check::enum($b['severity'] ?? null, 'severity', self::SEVERITY);
        $notes = Check::optText($b['notes'] ?? null, 'notes', 4000);
        $gic = Check::bool($b['guardianIsConcern'] ?? false);
        DB::transaction(function () use ($me, $id, $severity, $notes, $gic) {
            $c = $this->mine($me, $id, true);
            DB::table('safeguarding_cases')->where('id', $c->id)
                ->update(['severity' => $severity, 'notes' => FieldCrypto::encryptNullable($notes, $c->id), 'guardian_is_concern' => $gic]);
            // Kayda notun kendisi değil, neyin değiştiği yazılır.
            AdminBase::audit($me, 'safeguarding_officer', 'safeguarding.update', 'safeguarding_case', $c->id,
                ['old' => ['severity' => $c->severity, 'guardianIsConcern' => (bool) $c->guardian_is_concern],
                    'new' => ['severity' => $severity, 'guardianIsConcern' => $gic, 'notesChanged' => true]]);
        });
    }

    private static function noteLine(object $c, string $line): string
    {
        $old = FieldCrypto::decryptNullable($c->notes, $c->id);

        return FieldCrypto::encrypt($old ? "{$old}\n{$line}" : $line, $c->id);
    }

    private static function notFuture(\DateTimeImmutable $at, string $field): void
    {
        if ($at->getTimestamp() > Clock::now()->getTimestamp() + 300) {
            throw ApiError::make(422, 'future_date', t('api.protection.futureDate'), [$field => t('api.protection.futureDateField')]);
        }
    }

    /** Gövde: contactedAt (DateTimeImmutable), note. */
    public function guardianContact(string $me, string $id, array $b): void
    {
        $this->officer($me);
        $at = $b['contactedAt'] instanceof \DateTimeImmutable ? $b['contactedAt'] : Check::dateTime($b['contactedAt'] ?? null, 'contactedAt');
        $note = Check::optText($b['note'] ?? null, 'note', 1000);
        DB::transaction(function () use ($me, $id, $at, $note) {
            $c = $this->mine($me, $id, true);
            if ($c->guardian_is_concern) {
                throw ApiError::make(409, 'guardian_is_concern', t('api.protection.guardianIsConcern'));
            }
            self::notFuture($at, 'contactedAt');
            $iso = Clock::parse(Clock::db($at))->format('Y-m-d\TH:i:s\Z');
            DB::table('safeguarding_cases')->where('id', $c->id)->update(['guardian_contacted_at' => Clock::db($at),
                'notes' => self::noteLine($c, "[{$iso}] ".t('api.protection.noteContact').($note ? ": {$note}" : ''))]);
            AdminBase::audit($me, 'safeguarding_officer', 'safeguarding.guardian_contact', 'safeguarding_case', $c->id, ['new' => ['at' => $iso]]);
        });
    }

    /** Gövde: referredAt (DateTimeImmutable), note. */
    public function refer(string $me, string $id, array $b): void
    {
        $this->officer($me);
        $at = $b['referredAt'] instanceof \DateTimeImmutable ? $b['referredAt'] : Check::dateTime($b['referredAt'] ?? null, 'referredAt');
        $note = Check::optText($b['note'] ?? null, 'note', 1000);
        DB::transaction(function () use ($me, $id, $at, $note) {
            $c = $this->mine($me, $id, true);
            self::notFuture($at, 'referredAt');
            $iso = Clock::parse(Clock::db($at))->format('Y-m-d\TH:i:s\Z');
            DB::table('safeguarding_cases')->where('id', $c->id)->update(['authority_referred_at' => Clock::db($at), 'status' => 'referred',
                'notes' => self::noteLine($c, "[{$iso}] ".t('api.protection.noteRefer').($note ? ": {$note}" : ''))]);
            AdminBase::audit($me, 'safeguarding_officer', 'safeguarding.refer', 'safeguarding_case', $c->id, ['new' => ['at' => $iso]]);
        });
    }

    /** Hesabı dondurur (askıya alır). Hesaba giden gerekçe nötrdür; vaka ayrıntısı bildirilmez. */
    public function freeze(string $me, string $id, array $b): void
    {
        $this->officer($me);
        $reason = Check::reason($b['reason'] ?? null);
        DB::transaction(function () use ($me, $id, $reason) {
            $c = $this->mine($me, $id, true);
            DB::table('accounts')->where('id', $c->subject_account_id)->lockForUpdate()->first();
            AdminBase::protectSuperadmin($c->subject_account_id);
            if ($this->frozen($c->subject_account_id)) {
                throw ApiError::make(409, 'already_frozen', t('api.protection.alreadyFrozen'));
            }
            DB::table('sanctions')->insert(['id' => Secrets::uuid(), 'account_id' => $c->subject_account_id, 'kind' => 'suspension',
                'reason_code' => 'safeguarding', 'subject_type' => 'account', 'subject_id' => $c->subject_account_id,
                'note_to_account' => t('api.protection.freezeNote'), 'imposed_by' => $me, 'starts_at' => Clock::db()]);
            DB::table('accounts')->where('id', $c->subject_account_id)->whereIn('status', ['active', 'pending_guardian'])->update(['status' => 'suspended']);
            AdminBase::audit($me, 'safeguarding_officer', 'safeguarding.freeze', 'safeguarding_case', $c->id, ['reason' => $reason]);
        });
    }

    /** Gövde: kind, reason. */
    public function close(string $me, string $id, array $b): void
    {
        $this->officer($me);
        $kind = Check::enum($b['kind'] ?? null, 'kind', self::CLOSURE);
        $reason = Check::reason($b['reason'] ?? null);
        DB::transaction(function () use ($me, $id, $kind, $reason) {
            $c = $this->mine($me, $id, true);
            DB::table('safeguarding_cases')->where('id', $c->id)
                ->update(['status' => 'closed', 'closed_at' => Clock::db(), 'closure_kind' => $kind, 'closure_reason' => $reason]);
            AdminBase::audit($me, 'safeguarding_officer', 'safeguarding.close', 'safeguarding_case', $c->id,
                ['old' => ['status' => $c->status], 'new' => ['status' => 'closed', 'kind' => $kind], 'reason' => $reason]);
        });
    }

    /**
     * Görev: süresinde üstlenilmeyen acil vakayı yükseltir (F6). Yükseltme denetim kaydına yazılır;
     * koordinatör K-01'de sayıyı görür (ayrıntıyı görmez), yedek sorumlu K-12'de "yükseltildi" damgasını görür.
     */
    public function escalateDue(): int
    {
        $cutoff = Clock::db(Clock::now()->modify('-'.Rules::ESCALATION_MINUTES.' minutes'));
        $due = DB::table('safeguarding_cases')->where('severity', 'urgent')->where('status', 'open')->whereNull('assigned_to')
            ->whereNull('escalated_at')->where('opened_at', '<', $cutoff)->pluck('id');
        $n = 0;
        foreach ($due as $id) {
            DB::transaction(function () use ($id, &$n) {
                if (DB::table('safeguarding_cases')->where('id', $id)->whereNull('escalated_at')->update(['escalated_at' => Clock::db()])) {
                    $n++;
                    AdminBase::audit(null, 'system', 'safeguarding.escalate', 'safeguarding_case', $id,
                        ['reason' => t('api.protection.escalateReason', ['min' => Rules::ESCALATION_MINUTES])]);
                }
            });
        }

        return $n;
    }
}
