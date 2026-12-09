<?php

namespace App\Modules\Admin;

use App\Modules\Identity\TeacherService;
use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * K-06 öğretmen doğrulama (A6, teachers.service.ts): bekleyen ve etkin öğretmen kayıtları. Onay kurumu da doğrular
 * (kurum henüz doğrulanmamışsa); ret ve sona erdirme gerekçe ister. Her karar denetim kaydına yazılır.
 */
class TeachersAdminService
{
    public const ACTIONS = ['approve', 'reject', 'end'];

    public function __construct(private readonly AdminBase $base) {}

    public function page(string $me): array
    {
        $this->base->need($me, 'coordinator', 'ustad');

        return DB::table('institution_members as m')->join('institutions as i', 'i.id', '=', 'm.institution_id')
            ->join('profiles as p', 'p.account_id', '=', 'm.account_id')->where('m.member_role', 'teacher')->whereNull('m.ended_at')->whereNull('m.rejected_at')
            ->orderByRaw('m.approved_at IS NULL DESC, m.approved_at DESC')->orderBy('m.requested_at')->limit(200)
            ->get(['m.institution_id', 'm.account_id', 'p.pen_name', 'i.name', 'i.city', 'i.verified_at', 'm.position', 'm.evidence_kind',
                'm.evidence', 'm.approved_at', 'm.rejected_at', 'm.ended_at', 'm.requested_at'])
            ->map(fn ($r) => ['institutionId' => $r->institution_id, 'accountId' => $r->account_id, 'penName' => $r->pen_name,
                'institutionName' => $r->name, 'city' => $r->city, 'institutionVerified' => $r->verified_at !== null, 'position' => $r->position,
                'evidenceKind' => $r->evidence_kind, 'evidence' => $r->evidence, 'status' => TeacherService::status($r),
                'requestedAt' => Clock::parse($r->requested_at)])->all();
    }

    /** Gövde: action (approve|reject|end), reason (retta ve sona erdirmede 5–500 karakter). */
    public function decide(string $me, string $institutionId, string $memberId, array $b): void
    {
        $role = $this->base->need($me, 'coordinator', 'ustad')['role'];
        $action = (string) ($b['action'] ?? '');
        $reason = trim((string) ($b['reason'] ?? ''));
        if (! in_array($action, self::ACTIONS, true)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['action' => t('api.admin.fieldChoice')]);
        }
        if (mb_strlen($reason) > 500 || ($action !== 'approve' && mb_strlen($reason) < 5)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['reason' => t('api.teacher.reasonField')]);
        }
        $reason = $reason !== '' ? $reason : null;
        $inst = AdminBase::uuid($institutionId);
        $acc = AdminBase::uuid($memberId);
        // Görevli kendi öğretmen kaydına karar veremez (doğrulama başka bir görevliye kalır).
        if ($acc === $me) {
            throw ApiError::make(403, 'own_record', t('api.teacher.ownRecord'));
        }
        DB::transaction(function () use ($me, $role, $action, $reason, $inst, $acc) {
            $key = fn () => DB::table('institution_members')->where('institution_id', $inst)->where('account_id', $acc)->where('member_role', 'teacher');
            $m = $key()->lockForUpdate()->first(['approved_at', 'rejected_at', 'ended_at']);
            $st = $m ? TeacherService::status($m) : null;
            if (! ($action === 'end' ? $st === 'approved' : $st === 'pending')) {
                throw ApiError::make(409, 'conflict', t('api.teacher.badState'));
            }
            $now = Clock::db();
            if ($action === 'approve') {
                $key()->update(['approved_at' => $now, 'decided_by' => $me]);
                if (DB::table('institutions')->where('id', $inst)->whereNull('verified_at')->update(['verified_at' => $now, 'verified_by' => $me])) {
                    AdminBase::audit($me, $role, 'institution.verify', 'institution', $inst);
                }
            } elseif ($action === 'reject') {
                $key()->update(['rejected_at' => $now, 'reject_reason' => $reason, 'decided_by' => $me]);
            } else {
                $key()->update(['ended_at' => $now, 'decided_by' => $me]);
            }
            AdminBase::audit($me, $role, 'teacher.'.$action, 'account', $acc, ['new' => ['institution' => $inst, 'reason' => $reason]]);
        });
    }
}
