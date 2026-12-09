<?php

namespace App\Modules\Admin;

use App\Mail\Mailer;
use App\Modules\Identity\IdentityUtil;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Ekip davetleri (P9, göç 0006). İlk açılış yalnızca ekibe: QLM_REGISTRATION=invite iken kayıt (H-02) yalnızca
 * geçerli daveti olan e-posta adresiyle başlar. Daveti Üstad ya da koordinatör K-06'da verir; her davet ve geri alma
 * denetim kaydına yazılır (değişmez kural 8). Davet tek kullanımlıktır: adres doğrulanınca kapanır.
 */
class InviteService
{
    public function __construct(private readonly AdminBase $base, private readonly Mailer $mailer) {}

    public static function inviteOnly(): bool
    {
        return config('qlm.registration') !== 'open';
    }

    public static function days(): int
    {
        return max(1, (int) config('qlm.invite_days', 14));
    }

    /** Kayıt bu adresle başlayabilir mi (davet kipi kapalıysa her zaman evet). */
    public static function allows(string $email): bool
    {
        if (! self::inviteOnly()) {
            return true;
        }

        return self::active()->where('email', IdentityUtil::normalizeEmail($email))->exists();
    }

    /** Adres doğrulanınca açık davet kapanır. */
    public static function markUsed(string $accountId): void
    {
        $email = DB::table('accounts')->where('id', $accountId)->value('email');
        if ($email) {
            self::active()->where('email', $email)->update(['used_at' => Clock::db(), 'used_by' => $accountId]);
        }
    }

    private static function active()
    {
        return DB::table('registration_invites')->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', Clock::db());
    }

    public function page(string $me): array
    {
        $this->base->need($me, 'ustad', 'coordinator');
        $rows = DB::table('registration_invites as i')->leftJoin('profiles as p', 'p.account_id', '=', 'i.invited_by')
            ->orderByDesc('i.created_at')->limit(100)
            ->get(['i.id', 'i.email', 'i.note', 'i.created_at', 'i.expires_at', 'i.used_at', 'i.revoked_at', 'p.pen_name']);
        $now = Clock::now();

        return [
            'inviteOnly' => self::inviteOnly(),
            'days' => self::days(),
            'items' => $rows->map(fn ($r) => [
                'id' => $r->id, 'email' => $r->email, 'note' => $r->note, 'by' => $r->pen_name,
                'createdAt' => Clock::parse($r->created_at), 'expiresAt' => Clock::parse($r->expires_at),
                'state' => $r->used_at ? 'used' : ($r->revoked_at ? 'revoked' : (Clock::parse($r->expires_at) <= $now ? 'expired' : 'open')),
            ])->all(),
        ];
    }

    public function create(string $me, mixed $email, mixed $note): void
    {
        $role = $this->base->need($me, 'ustad', 'coordinator')['role'];
        $addr = IdentityUtil::normalizeEmail((string) $email);
        if (! IdentityUtil::isEmail($addr) || mb_strlen($addr) > 191) {
            throw ApiError::make(400, 'validation', t('api.invite.emailInvalid'), ['email' => t('api.invite.emailInvalidField')]);
        }
        $note = trim((string) $note);
        if (mb_strlen($note) > 200) {
            throw ApiError::make(400, 'validation', t('api.invite.noteLong'), ['note' => t('api.invite.noteLongField')]);
        }
        if (DB::table('accounts')->where('email', $addr)->whereIn('status', ['active', 'pending_guardian', 'suspended'])->exists()) {
            throw ApiError::make(409, 'invite_has_account', t('api.invite.hasAccount'));
        }
        $id = Secrets::uuid();
        DB::transaction(function () use ($id, $addr, $note, $me, $role) {
            // Aynı adrese açık davet varsa yenisi onun yerine geçer (süre baştan başlar).
            self::active()->where('email', $addr)->update(['revoked_at' => Clock::db()]);
            DB::table('registration_invites')->insert(['id' => $id, 'email' => $addr, 'note' => $note === '' ? null : $note,
                'invited_by' => $me, 'created_at' => Clock::db(), 'expires_at' => Clock::db(Clock::now()->modify('+'.self::days().' days'))]);
            AdminBase::audit($me, $role, 'invite.create', 'registration_invite', $id, ['new' => ['email' => $addr]]);
        });
        $this->mailer->send('email', $addr, t('api.mail.inviteSubject'),
            t('api.mail.inviteBody', ['link' => url(href('H-02')), 'days' => self::days()]));
    }

    public function revoke(string $me, mixed $id): void
    {
        $role = $this->base->need($me, 'ustad', 'coordinator')['role'];
        $id = AdminBase::uuid((string) $id);
        $done = self::active()->where('id', $id)->update(['revoked_at' => Clock::db()]);
        if (! $done) {
            throw ApiError::make(409, 'invite_closed', t('api.invite.closed'));
        }
        AdminBase::audit($me, $role, 'invite.revoke', 'registration_invite', $id);
    }
}
