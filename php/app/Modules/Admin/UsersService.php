<?php

namespace App\Modules\Admin;

use App\Mail\Mailer;
use App\Modules\Identity\AuthRules;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\IdentityUtil;
use App\Modules\Identity\ProfileService;
use App\Modules\Protection\DataRequestsService;
use App\Modules\Protection\SanctionsService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * K-22: kullanıcılar (Hocam, 2026-12-28). Yalnızca süperadmin. Her işlem ve her hesap açılışı denetim kaydına yazılır.
 * Kilitlenme koruması: kimse kendi hesabını buradan değiştiremez; süperadmin rolü durdukça hesap askıya alınamaz, silinemez.
 * Gerçek ad bu ekranda hiç dönmez (değişmez kural 4).
 */
class UsersService
{
    public const PAGE_SIZE = 25;

    public const STATUSES = ['active', 'suspended', 'pending_verification', 'pending_guardian', 'closed'];

    public function __construct(private readonly AdminBase $base, private readonly RolesService $roles, private readonly Mailer $mailer) {}

    private function role(string $me): string
    {
        return $this->base->need($me, 'superadmin')['role'];
    }

    // ---------------------------------------------------------------- liste
    /** Süzgeç: ara (rumuz, e-posta ya da telefon), durum, rol, sayfa. Silinmiş hesaplar yalnızca durum seçilince görünür. */
    public function page(string $me, array $q): array
    {
        $this->role($me);
        $s = fn (string $k) => is_string($q[$k] ?? null) ? mb_substr(trim($q[$k]), 0, 191) : '';
        $names = RoleCatalog::names();
        $f = ['ara' => $s('ara'), 'durum' => in_array($s('durum'), self::STATUSES, true) ? $s('durum') : '',
            'rol' => isset($names[$s('rol')]) ? $s('rol') : ''];
        $b = DB::table('accounts as a')->leftJoin('profiles as p', 'p.account_id', '=', 'a.id');
        if ($f['ara'] !== '') {
            $like = '%'.addcslashes($f['ara'], '%_\\').'%';
            $b->where(fn ($w) => $w->where('p.pen_name', 'like', $like)->orWhere('a.email', 'like', $like)->orWhere('a.phone', 'like', $like));
        }
        $f['durum'] !== '' ? $b->where('a.status', $f['durum']) : $b->where('a.status', '!=', 'closed');
        if ($f['rol'] !== '') {
            $b->whereExists(fn ($x) => $x->from('staff_roles as sr')->whereColumn('sr.account_id', 'a.id')->where('sr.role', $f['rol'])
                ->whereNull('sr.revoked_at')->where(fn ($v) => $v->whereNull('sr.valid_until')->orWhere('sr.valid_until', '>', Clock::db())));
        }
        // Özet cümlesi: süzgeçteki hesapların duruma göre sayısı.
        $counts = (clone $b)->groupBy('a.status')->selectRaw('a.status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
        $total = array_sum($counts);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($pages, max(1, (int) $s('sayfa')));
        $rows = $b->orderByRaw('p.pen_name IS NULL')->orderBy('p.pen_name')->orderBy('a.id')->limit(self::PAGE_SIZE)->offset(($page - 1) * self::PAGE_SIZE)
            ->get(['a.id', 'a.email', 'a.phone', 'a.status', 'a.last_login_at', 'p.pen_name']);
        $roles = DB::table('staff_roles')->whereIn('account_id', $rows->pluck('id'))->whereNull('revoked_at')
            ->where(fn ($v) => $v->whereNull('valid_until')->orWhere('valid_until', '>', Clock::db()))->get(['account_id', 'role'])->groupBy('account_id');

        return ['items' => $rows->map(fn ($r) => ['id' => $r->id, 'penName' => $r->pen_name, 'contact' => $r->status === 'closed' ? null : ($r->email ?? $r->phone),
            'status' => $r->status, 'lastLoginAt' => Clock::parse($r->last_login_at),
            'roles' => ($roles[$r->id] ?? collect())->pluck('role')->unique()->map(fn ($c) => $names[$c] ?? $c)->values()->all()])->all(),
            'total' => $total, 'counts' => $counts, 'page' => $page, 'pages' => $pages, 'filters' => $f, 'roleNames' => $names];
    }

    // ---------------------------------------------------------------- hesap
    private function find(string $id, bool $lock = false): object
    {
        $id = AdminBase::uuid($id);
        if ($lock) {
            DB::table('accounts')->where('id', $id)->lockForUpdate()->value('id');
        }

        return DB::table('accounts as a')->leftJoin('profiles as p', 'p.account_id', '=', 'a.id')->join('regions as r', 'r.code', '=', 'a.region_code')
            ->where('a.id', $id)->first(['a.id', 'a.email', 'a.phone', 'a.status', 'a.birth_date', 'a.created_at', 'a.last_login_at', 'a.password_hash',
                'p.pen_name', 'r.min_account_age', 'r.guardian_until_age']) ?? throw ApiError::notFound();
    }

    /** İşlem yapılacak hesap: kendi hesabı ve silinmiş hesap olamaz. */
    private function target(string $me, string $id, bool $lock = false): object
    {
        if ($id === $me) {
            throw ApiError::make(409, 'self', t('api.users.self'));
        }
        $a = $this->find($id, $lock);

        return $a->status === 'closed' ? throw ApiError::make(409, 'account_closed', t('api.users.closed')) : $a;
    }

    public function detail(string $me, string $id): array
    {
        $role = $this->role($me);
        $a = $this->find($id);
        $closed = $a->status === 'closed';
        $names = RoleCatalog::names();
        $roles = DB::table('staff_roles as sr')->leftJoin('seasons as s', 's.id', '=', 'sr.season_id')->where('sr.account_id', $a->id)->whereNull('sr.revoked_at')
            ->where(fn ($v) => $v->whereNull('sr.valid_until')->orWhere('sr.valid_until', '>', Clock::db()))->orderBy('sr.valid_from')
            ->get(['sr.id', 'sr.role', 'sr.language_code', 'sr.specialties', 'sr.valid_from', 's.season_year']);
        $tags = RoleCatalog::tags();
        $sus = $this->suspensions($a->id);
        AdminBase::audit($me, $role, 'user.view', 'account', $a->id);

        return ['id' => $a->id, 'penName' => $a->pen_name, 'email' => $closed ? null : $a->email, 'phone' => $a->phone, 'status' => $a->status,
            'birthDate' => substr((string) $a->birth_date, 0, 10), 'age' => AuthService::age($a->birth_date),
            'createdAt' => Clock::parse($a->created_at), 'lastLoginAt' => Clock::parse($a->last_login_at), 'hasPassword' => $a->password_hash !== null,
            'self' => $a->id === $me, 'closed' => $closed, 'super' => AdminBase::isSuperadmin($a->id),
            'roles' => $roles->map(fn ($r) => ['id' => $r->id, 'name' => $names[$r->role] ?? $r->role, 'language' => $r->language_code,
                'seasonYear' => $r->season_year, 'specialties' => RoleCatalog::tagNames(AdminBase::json($r->specialties), $tags),
                'since' => Clock::parse($r->valid_from)])->all(),
            'roleNames' => $names, 'tags' => $tags,
            'suspension' => $sus->isEmpty() ? null : ['reason' => $sus[0]->note_to_account, 'endsAt' => Clock::parse($sus[0]->ends_at)],
            'works' => DB::table('works')->where('author_account_id', $a->id)->whereNotIn('status', ['withdrawn', 'removed'])->count(),
            'children' => DB::table('guardian_links')->where('guardian_account_id', $a->id)->where('status', 'approved')->count(),
            'confirmPhrase' => self::phrase($a)];
    }

    /** Silme onayında yazılması istenen ad. */
    private static function phrase(object $a): string
    {
        return $a->pen_name ?? $a->email ?? $a->phone;
    }

    // ---------------------------------------------------------------- ekleme
    /**
     * Yetişkin hesabını doğrudan etkin açar (K-21'deki e-postasız açmanın davetsiz hali); şifre bağlantısı elden verilir.
     * 18 yaş altı veli onayı gerektirdiği için bu yolla açılmaz. Onaylar ilk girişte alınır.
     *
     * @return array{id:string, penName:string, link:string, expiresAt:\DateTimeImmutable}
     */
    public function create(string $me, array $b): array
    {
        $role = $this->role($me);
        $email = self::email($b['email'] ?? null);
        $birth = self::birth($b['birthDate'] ?? null);
        if (AuthService::age($birth) < AuthRules::ADULT_AGE) {
            throw ApiError::make(409, 'minor_account', t('api.users.createMinor'), ['birthDate' => t('api.invite.directMinorField')]);
        }
        $pen = self::penName($b['penName'] ?? null, null);

        return self::unique(fn () => DB::transaction(function () use ($me, $role, $email, $birth, $pen) {
            $id = self::open($email, $pen, $birth, DB::table('accounts')->where('id', $me)->value('region_code'));
            InviteService::markUsed($id);
            InviteService::grantPendingRole($id);
            $link = app(AuthService::class)->issueHandoverLink($id);
            AdminBase::audit($me, $role, 'user.create', 'account', $id, ['new' => ['penName' => $pen, 'email' => IdentityUtil::maskTarget('email', $email)],
                'reason' => 'Panelden açıldı; şifre bağlantısı elden verilir']);

            return ['id' => $id, 'penName' => $pen, ...$link];
        }));
    }

    /** Şifresiz, etkin yetişkin hesabı yazar; çağıran işlemi ve denetim kaydını kurar. Adres kullanımdaysa 409. */
    public static function open(string $email, string $pen, string $birth, string $regionCode): string
    {
        $region = DB::table('regions')->where('code', $regionCode)->first();
        $old = DB::table('accounts')->where('email', $email)->lockForUpdate()->first(['id', 'status']);
        // Doğrulanmamış yarım kayıt yeniden kullanılır; başka her durumda hesap zaten vardır.
        if ($old && $old->status !== 'pending_verification') {
            throw ApiError::make(409, 'email_taken', t('api.users.emailTaken'), ['email' => t('api.users.emailTakenField')]);
        }
        $id = $old->id ?? Secrets::uuid();
        $values = ['status' => 'active', 'birth_date' => $birth, 'password_hash' => null, 'region_code' => $region->code,
            'ui_language' => $region->default_language, 'timezone' => $region->default_timezone];
        if ($old) {
            // Yarım kaydı başlatan kişinin elinde kalan oturum ve bağlantılar yeni hesabı açamaz.
            self::closeLinks($id, true);
            DB::table('accounts')->where('id', $id)->update($values);
        } else {
            DB::table('accounts')->insert(['id' => $id, 'email' => $email, ...$values, 'created_at' => Clock::db()]);
        }
        DB::table('profiles')->updateOrInsert(['account_id' => $id], ['pen_name' => $pen,
            'content_languages' => json_encode([$region->default_language]), 'updated_at' => Clock::db()]);

        return $id;
    }

    // ---------------------------------------------------------------- düzenleme
    /** Gövde: penName, email, birthDate, reason. Değişen alanlar yazılır; hiçbiri değişmediyse 409. */
    public function update(string $me, string $id, array $b): void
    {
        $role = $this->role($me);
        $reason = Check::reason($b['reason'] ?? null);
        $birth = self::birth($b['birthDate'] ?? null);
        $oldEmail = self::unique(fn () => DB::transaction(function () use ($me, $id, $b, $role, $reason, $birth) {
            $oldEmail = null;
            $a = $this->target($me, $id, true);
            $rawPen = trim((string) ($b['penName'] ?? ''));
            $pen = $rawPen === (string) $a->pen_name ? $a->pen_name : self::penName($rawPen, $a->id);
            $rawEmail = trim((string) ($b['email'] ?? ''));
            // Telefonla açılmış hesapta e-posta boş kalabilir.
            $email = $rawEmail === '' && $a->phone !== null ? null : self::email($rawEmail);
            $old = $new = [];
            if ($pen !== $a->pen_name) {
                [$old['penName'], $new['penName']] = [$a->pen_name, $pen];
                DB::table('profiles')->updateOrInsert(['account_id' => $a->id], ['pen_name' => $pen, 'updated_at' => Clock::db()]);
            }
            if ($email !== $a->email) {
                $mask = fn (?string $e) => $e === null ? null : IdentityUtil::maskTarget('email', $e);
                [$old['email'], $new['email']] = [$mask($a->email), $mask($email)];
                if ($email !== null && DB::table('accounts')->where('email', $email)->where('id', '!=', $a->id)->exists()) {
                    throw ApiError::make(409, 'email_taken', t('api.users.emailTaken'), ['email' => t('api.users.emailTakenField')]);
                }
                DB::table('accounts')->where('id', $a->id)->update(['email' => $email]);
                // Eski adrese gitmiş kod ve bağlantılar geçersizleşir.
                self::closeLinks($a->id);
                $oldEmail = $a->email;
            }
            if ($birth !== substr((string) $a->birth_date, 0, 10)) {
                // Kayda yalnızca yıl yazılır (çocuk verisi).
                [$old['birthYear'], $new['birthYear']] = [substr((string) $a->birth_date, 0, 4), substr($birth, 0, 4)];
                $new['status'] = $this->changeBirth($a, $birth);
            }
            if (! $new) {
                throw ApiError::make(409, 'no_change', t('api.users.noChange'));
            }
            AdminBase::audit($me, $role, 'user.update', 'account', $a->id, ['old' => $old, 'new' => $new, 'reason' => $reason]);

            return $oldEmail;
        }));
        if ($oldEmail) {
            try {
                $this->mailer->send('email', $oldEmail, t('api.mail.contactChangedSubject'), t('api.mail.contactChangedBody'));
            } catch (Throwable $e) {
                // Adres değişti; eski adrese bilgi iletisi gitmese de işlem geçerlidir.
                Log::warning('Adres değişikliği bilgisi gönderilemedi: '.$e->getMessage());
            }
        }
    }

    /** Doğum tarihi yaşa bağlı kuralları da taşır: veli onayı, gerçek ad ve görev. Hesabın yeni durumunu döndürür. */
    private function changeBirth(object $a, string $birth): string
    {
        $age = AuthService::age($birth);
        if ($age < (int) $a->min_account_age) {
            throw ApiError::make(409, 'too_young', t('api.users.tooYoung', ['age' => (int) $a->min_account_age]), ['birthDate' => t('api.invite.birthInvalidField')]);
        }
        if ($age < AuthRules::ADULT_AGE && DB::table('staff_roles')->where('account_id', $a->id)->whereNull('revoked_at')->exists()) {
            throw ApiError::make(409, 'minor_account', t('api.users.minorStaff'), ['birthDate' => t('api.invite.directMinorField')]);
        }
        $status = $a->status;
        $needsGuardian = $age < (int) $a->guardian_until_age;
        $approved = DB::table('guardian_links')->where('child_account_id', $a->id)->where('status', 'approved')->exists();
        if ($status === 'active' && $needsGuardian && ! $approved) {
            $status = 'pending_guardian';
        } elseif ($status === 'pending_guardian' && ! $needsGuardian) {
            // Veli gerekmiyor: kişi sözleşmeleri kendisi onaylayınca hesap etkinleşir.
            $status = 'pending_verification';
        }
        DB::table('accounts')->where('id', $a->id)->update(['birth_date' => $birth, 'status' => $status]);
        if ($age < AuthRules::ADULT_AGE) {
            DB::table('profiles')->where('account_id', $a->id)->update(['real_name' => null, 'show_real_name' => false]);
        }

        return $status;
    }

    // ---------------------------------------------------------------- şifre bağlantısı, askı, silme
    /** @return array{penName:string, link:string, expiresAt:\DateTimeImmutable} */
    public function passwordLink(string $me, string $id): array
    {
        $role = $this->role($me);
        $a = $this->target($me, $id);
        if (! in_array($a->status, ['active', 'suspended'], true) || $a->pen_name === null) {
            throw ApiError::make(409, 'not_active', t('api.users.notActive'));
        }

        return DB::transaction(function () use ($me, $role, $a) {
            $link = app(AuthService::class)->issueHandoverLink($a->id);
            AdminBase::audit($me, $role, 'user.password_link', 'account', $a->id, ['reason' => 'Elden şifre bağlantısı üretildi']);

            return ['penName' => $a->pen_name, ...$link];
        });
    }

    private function suspensions(string $id)
    {
        return DB::table('sanctions')->where('account_id', $id)->where('kind', 'suspension')->whereNull('lifted_at')
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', Clock::db()))->orderByDesc('starts_at')
            ->get(['id', 'reason_code', 'note_to_account', 'ends_at']);
    }

    /** Askı bir yaptırımdır (K-14): kişi gerekçeyi görür ve itiraz edebilir. */
    public function suspend(string $me, string $id, array $b): void
    {
        $this->role($me);
        $a = $this->target($me, $id);
        if (! in_array($a->status, ['active', 'pending_guardian'], true) || $a->pen_name === null) {
            throw ApiError::make(409, 'not_active', t('api.users.notActive'));
        }
        app(SanctionsService::class)->apply($me, ['penName' => $a->pen_name, 'kind' => 'suspension', 'reasonCode' => 'yonetim',
            'reason' => $b['reason'] ?? null, 'days' => $b['days'] ?? null]);
    }

    public function unsuspend(string $me, string $id, mixed $reason): void
    {
        $this->role($me);
        $a = $this->target($me, $id);
        $list = $this->suspensions($a->id);
        if ($list->isEmpty()) {
            throw ApiError::make(409, 'not_suspended', t('api.users.notSuspended'));
        }
        // Koruma dondurması yanlışlıkla açılmasın: yaptırımlar ekranından bilerek kaldırılır.
        if ($list->contains('reason_code', 'safeguarding')) {
            throw ApiError::make(409, 'safeguarding_freeze', t('api.users.safeguardingFreeze'));
        }
        DB::transaction(fn () => $list->each(fn ($s) => app(SanctionsService::class)->lift($me, $s->id, ['reason' => $reason])));
    }

    /** Gövde: reason, works (remove|keep), confirmText (rumuzun kendisi). Geri alınamaz. */
    public function delete(string $me, string $id, array $b): void
    {
        $this->role($me);
        $a = $this->target($me, $id);
        $reason = Check::reason($b['reason'] ?? null);
        $works = Check::enum($b['works'] ?? null, 'works', ['remove', 'keep']);
        $phrase = self::phrase($a);
        if (trim((string) ($b['confirmText'] ?? '')) !== $phrase) {
            throw ApiError::make(422, 'confirm_mismatch', t('api.users.confirmMismatch', ['phrase' => $phrase]), ['confirmText' => t('api.users.confirmMismatchField')]);
        }
        app(DataRequestsService::class)->eraseByAdmin($me, $a->id, $works === 'keep', $reason);
    }

    // ---------------------------------------------------------------- görevler (K-06 kurallarıyla)
    public function grant(string $me, string $id, array $b): void
    {
        $this->role($me);
        $a = $this->target($me, $id);
        $this->roles->grant($me, ['penName' => $a->pen_name, 'role' => $b['role'] ?? null, 'languageCode' => $b['languageCode'] ?? null, 'specialties' => $b['specialties'] ?? [],
            'seasonScoped' => $b['seasonScoped'] ?? false, 'validUntil' => null, 'moveWorksOutOfContest' => $b['moveWorksOutOfContest'] ?? false]);
    }

    /** Rol bu hesabın değilse 404. */
    private function ownRole(string $me, string $id, string $roleId): void
    {
        $this->role($me);
        $a = $this->target($me, $id);
        if (DB::table('staff_roles')->where('id', AdminBase::uuid($roleId))->value('account_id') !== $a->id) {
            throw ApiError::notFound();
        }
    }

    public function revoke(string $me, string $id, string $roleId, mixed $reason): void
    {
        $this->ownRole($me, $id, $roleId);
        $this->roles->revoke($me, $roleId, $reason);
    }

    public function setSpecialties(string $me, string $id, string $roleId, mixed $specialties): void
    {
        $this->ownRole($me, $id, $roleId);
        $this->roles->setSpecialties($me, $roleId, $specialties, 'spec.'.$roleId);
    }

    // ---------------------------------------------------------------- alan denetimi
    public static function email(mixed $v): string
    {
        $e = IdentityUtil::normalizeEmail(is_string($v) ? $v : '');

        return IdentityUtil::isEmail($e) && mb_strlen($e) <= 191 ? $e
            : throw ApiError::make(422, 'validation', t('api.invite.emailInvalid'), ['email' => t('api.invite.emailInvalidField')]);
    }

    public static function birth(mixed $v): string
    {
        $s = trim(is_string($v) ? $v : '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        if (! $d || $d->format('Y-m-d') !== $s || $d > Clock::now() || AuthService::age($s) > 120) {
            throw ApiError::make(422, 'validation', t('api.invite.birthInvalid'), ['birthDate' => t('api.invite.birthInvalidField')]);
        }

        return $s;
    }

    public static function penName(mixed $v, ?string $accountId): string
    {
        $pen = trim(is_string($v) ? $v : '');
        $chk = app(ProfileService::class)->checkPenName($pen, $accountId);
        if (! $chk['available']) {
            throw ApiError::make(422, 'validation', t('api.boot.pen_'.$chk['reason'], ['min' => ProfileService::PEN_NAME_MIN, 'max' => ProfileService::PEN_NAME_MAX]),
                ['penName' => t('api.boot.penField')]);
        }

        return $pen;
    }

    /** Bekleyen şifre bağlantıları ve doğrulama kodları kapanır; istenirse oturumlar da. */
    private static function closeLinks(string $id, bool $sessions = false): void
    {
        $now = Clock::db();
        DB::table('password_resets')->where('account_id', $id)->whereNull('used_at')->where('expires_at', '>', $now)->update(['expires_at' => $now]);
        DB::table('account_verifications')->where('account_id', $id)->whereNull('verified_at')->where('expires_at', '>', $now)->update(['expires_at' => $now]);
        if ($sessions) {
            DB::table('sessions')->where('account_id', $id)->whereNull('revoked_at')->update(['revoked_at' => $now]);
        }
    }

    /** Denetimle kayıt arasında aynı rumuz ya da adres alınırsa 500 yerine anlaşılır hata. */
    private static function unique(\Closure $f): mixed
    {
        try {
            return $f();
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'conflict', t('api.users.raced'));
        }
    }
}
