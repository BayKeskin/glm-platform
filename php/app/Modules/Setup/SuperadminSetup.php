<?php

namespace App\Modules\Setup;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\UsersService;
use App\Modules\Identity\AuthRules;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\IdentityUtil;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * İlk süperadmin (/kurulum ya da qlm:superadmin). Adres yalnızca sunucudaki .env'den (QLM_SUPERADMIN_EMAIL) okunur;
 * depoda adres ya da parola yoktur. Hesap yoksa şifresiz açılır, varsa yalnızca rol eklenir. Şifre, bir kez gösterilen
 * tek kullanımlık bağlantıyla belirlenir. Aynı adresle yeniden çalıştırmak yeni bağlantı üretir (e-posta çalışmazken
 * kilitlenmeye karşı). Başka bir hesap süperadminken bu yol kapanır: sonrakileri panelden süperadmin verir.
 */
class SuperadminSetup
{
    /** @return array{state:string, email:?string} unset|new|exists|done|other */
    public static function status(): array
    {
        $email = IdentityUtil::normalizeEmail((string) config('qlm.superadmin_email'));
        if (! IdentityUtil::isEmail($email)) {
            return ['state' => 'unset', 'email' => null];
        }
        $id = DB::table('accounts')->where('email', $email)->where('status', '!=', 'pending_verification')->value('id');
        $holders = self::holders();
        $state = $id && $holders->contains($id) ? 'done' : ($holders->isNotEmpty() ? 'other' : ($id ? 'exists' : 'new'));

        return ['state' => $state, 'email' => $email];
    }

    private static function holders()
    {
        return DB::table('staff_roles')->where('role', 'superadmin')->whereNull('revoked_at')->pluck('account_id');
    }

    /** @return array{penName:string, link:string, expiresAt:\DateTimeImmutable} */
    public function run(mixed $penName, mixed $birthDate): array
    {
        if (! Bootstrapper::done()) {
            throw ApiError::make(409, 'boot_first', t('api.users.bootFirst'));
        }
        ['state' => $state, 'email' => $email] = self::status();
        if ($state === 'unset') {
            throw ApiError::make(409, 'superadmin_unset', t('api.users.superUnset'));
        }
        if ($state === 'other') {
            throw ApiError::make(409, 'superadmin_exists', t('api.users.superExists'));
        }

        return DB::transaction(function () use ($state, $email, $penName, $birthDate) {
            // Rol satırı kilitlenir: eşzamanlı iki istek iki süperadmin yazamaz.
            DB::table('role_definitions')->where('code', 'superadmin')->lockForUpdate()->value('code');
            $program = app(AdminBase::class)->program();
            if ($state === 'new') {
                $birth = UsersService::birth($birthDate);
                self::adult($birth);
                $id = UsersService::open($email, UsersService::penName($penName, null), $birth, $program->region_code);
            } else {
                $a = DB::table('accounts')->where('email', $email)->lockForUpdate()->first(['id', 'status', 'birth_date']);
                if ($a->status !== 'active') {
                    throw ApiError::make(409, 'not_active', t('api.users.superNotActive'));
                }
                self::adult((string) $a->birth_date);
                $id = $a->id;
            }
            $pen = DB::table('profiles')->where('account_id', $id)->value('pen_name') ?? throw ApiError::make(409, 'not_active', t('api.users.superNotActive'));
            if (! self::holders()->contains($id)) {
                $rid = Secrets::uuid();
                DB::table('staff_roles')->insert(['id' => $rid, 'account_id' => $id, 'role' => 'superadmin', 'program_id' => $program->id,
                    'specialties' => '[]', 'valid_from' => Clock::db()]);
                // Görevli yarışmaz (F2): hesap ve varsa yarışan eserleri yarışma dışına alınır.
                DB::table('accounts')->where('id', $id)->update(['is_noncompeting' => true, 'noncompeting_reason' => 'Görev: superadmin', 'two_factor_enabled' => true]);
                $moved = DB::table('works')->where('author_account_id', $id)->where('is_noncompeting', false)
                    ->whereIn('status', ['draft', 'active', 'completed', 'incomplete'])->update(['is_noncompeting' => true]);
                DB::table('sessions')->where('account_id', $id)->whereNull('revoked_at')->update(['revoked_at' => Clock::db()]);
                AdminBase::audit(null, 'system', 'role.grant', 'account', $id, ['new' => ['role' => 'superadmin', 'roleId' => $rid, 'worksMoved' => $moved],
                    'reason' => 'İlk süperadmin (kurulum ekranı)']);
            }
            $link = app(AuthService::class)->issueHandoverLink($id);
            AdminBase::audit(null, 'system', 'user.password_link', 'account', $id, ['reason' => 'Kurulumdan süperadmin şifre bağlantısı']);

            return ['penName' => $pen, ...$link];
        });
    }

    private static function adult(string $birth): void
    {
        if (AuthService::age($birth) < AuthRules::ADULT_AGE) {
            throw ApiError::make(409, 'minor_account', t('api.boot.minor'), ['birthDate' => t('api.boot.minorField')]);
        }
    }
}
