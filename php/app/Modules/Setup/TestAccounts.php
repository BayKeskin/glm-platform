<?php

namespace App\Modules\Setup;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\RoleCatalog;
use App\Modules\Admin\RolesService;
use App\Modules\Admin\UsersService;
use App\Modules\Identity\Legal;
use App\Modules\Identity\ProfileService;
use App\Modules\Protection\DataRequestsService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Geçici test hesapları (Hocam, 2026-12-30): /kurulum ya da qlm:test-hesaplari. Yalnızca aşağıdaki sabit liste açılır.
 * Parolalar depoda yoktur; elden verilen dosyadan okunur ve yalnızca özetleri yazılır. Tekrar çalıştırılabilir.
 *
 * Bilerek atlanan adımlar: davet, e-posta doğrulaması, kişinin kendi sözleşme onayı ve görevi veren Üstad/koordinatör
 * (kayıtlara "system" yazılır). Korunanlar: 18 yaş sınırı, tanımlı roller, editör ile hakem ayrılığı (tetikleyici),
 * görevlinin yarışma dışı olması, girişteki ikinci adım ve denetim kaydı.
 */
class TestAccounts
{
    /** e-posta => [rumuz, rol kodu] */
    public const ACCOUNTS = [
        'testhakem@ufkayolculuk.com' => ['TestHakem', 'judge'],
        'testyorum@ufkayolculuk.com' => ['TestYorum', 'comment_moderator'],
        'testkoruma@ufkayolculuk.com' => ['TestKoruma', 'safeguarding_officer'],
        'testyolgosterici@ufkayolculuk.com' => ['TestYolgösterici', 'mentor'],
        'testtercuman@ufkayolculuk.com' => ['TestTercüman', 'translator'],
        'testsair@ufkayolculuk.com' => ['TestŞair', 'poet'],
        'testkurul2@ufkayolculuk.com' => ['TestKurul2', 'board_member'],
        'testkurul3@ufkayolculuk.com' => ['TestKurul3', 'board_member'],
        'testkurul4@ufkayolculuk.com' => ['TestKurul4', 'board_member'],
        'testelestirmen@ufkayolculuk.com' => ['TestEleştirmen', 'critic'],
        'testveri@ufkayolculuk.com' => ['TestVeri', 'data_officer'],
        'testceviri@ufkayolculuk.com' => ['TestÇeviri', 'translator_reviewer'],
        'testyazar@ufkayolculuk.com' => ['TestYazar', 'writer'],
        'testcizer@ufkayolculuk.com' => ['TestÇizer', 'illustrator'],
        'testbasvuru1@ufkayolculuk.com' => ['TestBaşvurukurulu1', 'applications_board'],
        'testbasvuru2@ufkayolculuk.com' => ['TestBaşvurukurulu2', 'applications_board'],
        'testbasvuru3@ufkayolculuk.com' => ['TestBaşvurukurulu3', 'applications_board'],
    ];

    private const BIRTH = '1990-01-01';

    /** Şu an açık olan test hesabı sayısı. */
    public static function count(): int
    {
        return DB::table('accounts')->whereIn('email', array_keys(self::ACCOUNTS))->count();
    }

    /**
     * Dosya satırı: "e-posta | rumuz | görev | parola". Listede olmayan adres ve başka satırlar yok sayılır.
     *
     * @return array<string, string> e-posta => parola
     */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $cols = array_map(trim(...), explode('|', $line));
            $email = mb_strtolower($cols[0]);
            if (count($cols) >= 2 && isset(self::ACCOUNTS[$email])) {
                $out[$email] = end($cols);
            }
        }
        if ($out === []) {
            throw ApiError::make(422, 'validation', t('setup.testNoLines'));
        }

        return $out;
    }

    /** @return list<string> hesap başına bir sonuç satırı (parola içermez) */
    public function run(#[\SensitiveParameter] string $text): array
    {
        $passwords = self::parse($text);
        if (! Bootstrapper::done()) {
            throw ApiError::make(409, 'boot_first', t('api.users.bootFirst'));
        }
        $program = app(AdminBase::class)->program();
        $log = [];
        foreach (self::ACCOUNTS as $email => [$pen, $role]) {
            if (! isset($passwords[$email])) {
                $log[] = t('setup.testMissing', ['email' => $email]);

                continue;
            }
            // Her hesap ayrı işlemdir: birindeki engel ötekileri durdurmaz.
            try {
                $new = DB::transaction(fn () => $this->one($email, $pen, $role, $passwords[$email], $program));
                $log[] = t($new ? 'setup.testOpened' : 'setup.testUpdated', ['email' => $email, 'role' => RoleCatalog::name($role)]);
            } catch (ApiError $e) {
                $log[] = t('setup.testFailed', ['email' => $email, 'message' => $e->getMessage()]);
            }
        }

        return $log;
    }

    private function one(string $email, string $pen, string $role, #[\SensitiveParameter] string $password, object $program): bool
    {
        if (mb_strlen($password) < ProfileService::PASSWORD_MIN) {
            throw ApiError::make(422, 'validation', t('api.auth.passwordShort', ['min' => ProfileService::PASSWORD_MIN]));
        }
        $old = DB::table('accounts')->where('email', $email)->lockForUpdate()->first(['id', 'status', 'birth_date', 'password_hash']);
        $new = ! $old || $old->status === 'pending_verification';
        if ($new) {
            $id = UsersService::open($email, UsersService::penName($pen, $old?->id), self::BIRTH, $program->region_code);
        } elseif ($old->status !== 'active' || (string) $old->birth_date > Clock::now()->modify('-18 years')->format('Y-m-d')) {
            throw ApiError::make(409, 'not_active', t('api.users.superNotActive'));
        } else {
            $id = $old->id;
        }
        if ($new || ! Secrets::verifyPassword($password, $old->password_hash)) {
            DB::table('accounts')->where('id', $id)->update(['password_hash' => Secrets::hashPassword($password), 'password_changed_at' => Clock::db()]);
            DB::table('sessions')->where('account_id', $id)->whereNull('revoked_at')->update(['revoked_at' => Clock::db()]);
        }
        foreach (Legal::pending($id) as $d) {
            DB::table('consents')->insert(['id' => Secrets::uuid(), 'account_id' => $id, 'document_id' => $d['id'], 'granted_at' => Clock::db()]);
        }
        $has = DB::table('staff_roles')->where('account_id', $id)->where('role', $role)->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', Clock::db()))->exists();
        if (! $has) {
            $other = ['editor' => 'judge', 'judge' => 'editor'][$role] ?? null;
            if ($other && DB::table('staff_roles')->where('account_id', $id)->where('role', $other)->whereNull('revoked_at')->exists()) {
                throw ApiError::make(409, 'role_conflict', t('api.roles.editorJudge'));
            }
            $rid = Secrets::uuid();
            DB::table('staff_roles')->insert(['id' => $rid, 'account_id' => $id, 'role' => $role, 'program_id' => $program->id,
                'specialties' => '[]', 'valid_from' => Clock::db()]);
            AdminBase::audit(null, 'system', 'role.grant', 'account', $id, ['new' => ['role' => $role, 'roleId' => $rid],
                'reason' => 'Geçici test hesabı (kurulum ekranı)']);
        }
        if (in_array($role, RolesService::NONCOMPETING, true)) {
            DB::table('accounts')->where('id', $id)->update(['is_noncompeting' => true, 'noncompeting_reason' => "Görev: {$role}"]);
            DB::table('works')->where('author_account_id', $id)->where('is_noncompeting', false)
                ->whereIn('status', RolesService::CONTEST_STATUSES)->update(['is_noncompeting' => true]);
        }
        AdminBase::audit(null, 'system', $new ? 'user.create' : 'user.test_refresh', 'account', $id, ['new' => ['penName' => $pen],
            'reason' => 'Geçici test hesabı; onaylar kurulumdan verilmiş sayıldı']);

        return $new;
    }

    /** Listedeki bütün test hesaplarını siler (K-22 silmesiyle aynı sonuç; test eserleri yayından kalkar). @return list<string> */
    public function delete(): array
    {
        $log = [];
        foreach (DB::table('accounts')->whereIn('email', array_keys(self::ACCOUNTS))->orderBy('email')->get(['id', 'email']) as $a) {
            try {
                app(DataRequestsService::class)->eraseBySystem($a->id, 'Geçici test hesabı silindi (kurulum ekranı)');
                $log[] = t('setup.testDeleted', ['email' => $a->email]);
            } catch (ApiError $e) {
                $log[] = t('setup.testFailed', ['email' => $a->email, 'message' => $e->getMessage()]);
            }
        }

        return $log;
    }
}
