<?php

namespace App\Modules\Identity;

use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * V-04 öğretmen: kurum doğrulama (A6; teacher.service.ts). Yetişkin kullanıcı okulunu bulur ya da ekler, kurum
 * e-postası ya da görev belgesiyle başvurur; koordinatör K-06'da doğrular. Listede olmayan okul koordinatör
 * doğrulayana kadar bekler. Belge yüklemesi dosya deposu bağlanınca gelir; şimdilik bağlantısı ya da açıklaması.
 */
class TeacherService
{
    public static function status(object $m): string
    {
        return $m->ended_at ? 'ended' : ($m->rejected_at ? 'rejected' : ($m->approved_at ? 'approved' : 'pending'));
    }

    private function me(string $me): object
    {
        $a = DB::table('accounts')->where('id', $me)->first(['status', 'birth_date', 'region_code']) ?? throw ApiError::unauthorized();
        $a->adult = ReaderBase::age($a->birth_date) >= 18;

        return $a;
    }

    private function latest(string $me): ?object
    {
        return DB::table('institution_members as m')->join('institutions as i', 'i.id', '=', 'm.institution_id')
            ->where('m.account_id', $me)->where('m.member_role', 'teacher')->orderByDesc('m.requested_at')
            ->first(['m.institution_id', 'm.position', 'm.approved_at', 'm.rejected_at', 'm.reject_reason', 'm.ended_at', 'm.requested_at',
                'i.name', 'i.city', 'i.verified_at']);
    }

    public function page(string $me): array
    {
        $a = $this->me($me);
        $m = $this->latest($me);

        return ['adult' => $a->adult, 'membership' => $m ? ['institutionName' => $m->name, 'city' => $m->city,
            'institutionVerified' => (bool) $m->verified_at, 'position' => $m->position, 'status' => self::status($m),
            'rejectReason' => $m->rejected_at ? $m->reject_reason : null, 'requestedAt' => Clock::parse($m->requested_at)] : null];
    }

    public function search(string $q): array
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return DB::table('institutions')->where('kind', 'school')->where('name', 'like', $like)->orderBy('name')->limit(20)
            ->get(['id', 'name', 'city', 'verified_at'])
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'city' => $r->city, 'verified' => (bool) $r->verified_at])->all();
    }

    /** Gövde: institutionId (uuid ya da 'new'), newName, newCity, position, evidenceKind, evidence. */
    public function apply(string $me, array $b): void
    {
        $a = $this->me($me);
        if (! $a->adult || $a->status !== 'active') {
            throw ApiError::make(403, 'forbidden', t('api.teacher.adultOnly'));
        }
        $m = $this->latest($me);
        $st = $m ? self::status($m) : null;
        if ($st === 'pending' || $st === 'approved') {
            throw ApiError::make(409, $st === 'pending' ? 'pending' : 'already_verified', t($st === 'pending' ? 'api.teacher.pending' : 'api.teacher.already'));
        }
        $inst = (string) ($b['institutionId'] ?? '');
        $new = $inst === 'new';
        $name = trim((string) ($b['newName'] ?? ''));
        $city = trim((string) ($b['newCity'] ?? ''));
        $position = trim((string) ($b['position'] ?? ''));
        $kind = (string) ($b['evidenceKind'] ?? '');
        $evidence = trim((string) ($b['evidence'] ?? ''));
        $f = [];
        if (! $new && ! Secrets::isUuid($inst)) {
            $f['institutionId'] = t('api.teacher.pickSchool');
        }
        if ($new && (mb_strlen($name) < 3 || mb_strlen($name) > 200)) {
            $f['newName'] = t('api.admin.fieldLength', ['min' => 3, 'max' => 200]);
        }
        if ($new && (mb_strlen($city) < 2 || mb_strlen($city) > 100)) {
            $f['newCity'] = t('api.admin.fieldLength', ['min' => 2, 'max' => 100]);
        }
        if (mb_strlen($position) < 2 || mb_strlen($position) > 100) {
            $f['position'] = t('api.admin.fieldLength', ['min' => 2, 'max' => 100]);
        }
        if (! in_array($kind, ['email', 'document'], true)) {
            $f['evidenceKind'] = t('api.admin.fieldChoice');
        }
        if (mb_strlen($evidence) < 5 || mb_strlen($evidence) > 500) {
            $f['evidence'] = t('api.admin.fieldLength', ['min' => 5, 'max' => 500]);
        } elseif ($kind === 'email' && ! preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $evidence)) {
            $f['evidence'] = t('api.teacher.emailField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), $f);
        }
        DB::transaction(function () use ($me, $a, $new, $inst, $name, $city, $position, $kind, $evidence) {
            if ($new) {
                $inst = Secrets::uuid();
                DB::table('institutions')->insert(['id' => $inst, 'kind' => 'school', 'name' => $name, 'city' => $city,
                    'region_code' => $a->region_code, 'created_by' => $me]);
            } elseif (! DB::table('institutions')->where('id', $inst)->where('kind', 'school')->exists()) {
                throw ApiError::make(422, 'validation', t('api.teacher.schoolNotFound'), ['institutionId' => t('api.teacher.pickSchool')]);
            }
            $vals = ['position' => $position, 'evidence_kind' => $kind, 'evidence' => $evidence, 'requested_at' => Clock::db(),
                'approved_at' => null, 'rejected_at' => null, 'reject_reason' => null, 'ended_at' => null, 'decided_by' => null];
            DB::table('institution_members')->upsert([['institution_id' => $inst, 'account_id' => $me, 'member_role' => 'teacher', ...$vals]],
                ['institution_id', 'account_id'], array_keys($vals));
        });
    }
}
