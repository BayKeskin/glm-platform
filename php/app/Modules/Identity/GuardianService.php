<?php

namespace App\Modules\Identity;

use App\Mail\Mailer;
use App\Modules\Reader\ReaderBase;
use App\Modules\Works\Anthology;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use DateTimeZone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Veli onayı (guardian.service.ts): çocuğun daveti (H-05, H-06), velinin onay sayfası (H-07), veli paneli (V-01) ve
 * onaylar (V-03); arka planda davet süresi, hatırlatma ve reddedilen hesabın kapanışı (tick).
 */
class GuardianService
{
    /** guardian.rules.ts: davet 14. günde dolar, 3. ve 7. gün hatırlatılır (A2, Varsayım). */
    public const INVITE_DAYS = 14;

    public const REMINDER_DAYS = [3, 7];

    public const RESEND_WAIT_SECONDS = 60;

    /** Çocuk saatte en çok bu kadar davet gönderir (yeniden gönderme dahil; hatırlatmalar sayılmaz). */
    public const INVITES_PER_HOUR = 5;

    /** Veli reddettikten sonra çocuk bilgilendirmeyi görmezse hesap bu kadar gün sonra kapanır. */
    public const REJECTED_CLOSE_DAYS = 3;

    /** Veri talebi yasal süresi ve silmede bekleme süresi (A5, Varsayım: 30 gün). */
    public const DATA_DUE_DAYS = 30;

    public const ERASE_WAIT_DAYS = 30;

    public const ADULT_AGE = 18;

    public const RELATIONSHIPS = ['mother', 'father', 'legal_guardian', 'other'];

    public function __construct(private readonly Mailer $mailer) {}

    public static function ageGroup(string $birth): string
    {
        return ReaderBase::age($birth) < 14 ? '10-13' : '14-17';
    }

    private static function channelOf(string $contact): string
    {
        return str_contains($contact, '@') ? 'email' : 'phone';
    }

    private static function plusDays(int $days): string
    {
        return Clock::db(Clock::now()->modify("+{$days} days"));
    }

    // ---------------------------------------------------------------- H-05, H-06: çocuk tarafı
    private function assertWaiting(string $childId): object
    {
        $a = DB::table('accounts')->where('id', $childId)->first(['status', 'email', 'phone', 'region_code']) ?? throw ApiError::unauthorized();
        if ($a->status !== 'pending_guardian') {
            throw ApiError::make(409, 'conflict', t('api.guardian.notNeeded'));
        }

        return $a;
    }

    private function latestLink(string $childId): ?object
    {
        return DB::table('guardian_links')->where('child_account_id', $childId)->orderByDesc('requested_at')->first();
    }

    public function inviteState(string $childId): array
    {
        $l = $this->latestLink($childId);
        $base = ['inviteDays' => self::INVITE_DAYS];
        if (! $l) {
            return $base + ['status' => 'none', 'maskedContact' => null, 'relationship' => null, 'sentAt' => null, 'expiresAt' => null, 'resendAt' => null];
        }
        $status = $l->status === 'pending' && Clock::parse($l->expires_at) <= Clock::now() ? 'expired' : ($l->status === 'revoked' ? 'none' : $l->status);

        return $base + [
            'status' => $status,
            'maskedContact' => IdentityUtil::maskTarget(self::channelOf($l->guardian_contact), $l->guardian_contact),
            'relationship' => $l->relationship,
            'sentAt' => Clock::parse($l->last_sent_at),
            'expiresAt' => Clock::parse($l->expires_at),
            'resendAt' => Clock::parse($l->last_sent_at)->modify('+'.self::RESEND_WAIT_SECONDS.' seconds'),
        ];
    }

    /** H-05: yeni davet. Önceki bekleyen davet iptal olur (adres değişikliği de buradan geçer). */
    public function invite(string $childId, string $rawContact, string $relationship): array
    {
        $acc = $this->assertWaiting($childId);
        if (! in_array($relationship, self::RELATIONSHIPS, true)) {
            throw ApiError::make(422, 'validation', t('api.guardian.relationshipInvalid'), ['relationship' => t('api.guardian.relationshipField')]);
        }
        $raw = trim($rawContact);
        $isMail = str_contains($raw, '@');
        $contact = $isMail ? IdentityUtil::normalizeEmail($raw) : IdentityUtil::normalizePhone($raw, trim($acc->region_code));
        if (! $contact || mb_strlen($contact) > 191 || ($isMail && ! preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $contact))) {
            throw ApiError::make(422, 'validation', t('api.guardian.contactInvalid'), ['contact' => t('api.guardian.contactField')]);
        }
        if ($contact === $acc->email || $contact === $acc->phone) {
            throw ApiError::make(422, 'same_address', t('api.guardian.sameAddress'), ['contact' => t('api.guardian.sameAddressField')]);
        }
        // Davet adresi başka bir çocuk hesabına aitse veli olamaz (çocuğun kendi ikinci hesabıyla onay).
        $owner = DB::table('accounts')->join('regions', 'regions.code', '=', 'accounts.region_code')
            ->where($isMail ? 'accounts.email' : 'accounts.phone', $contact)->first(['accounts.birth_date', 'regions.guardian_until_age']);
        if ($owner && ReaderBase::age($owner->birth_date) < max((int) $owner->guardian_until_age, self::ADULT_AGE)) {
            throw ApiError::make(422, 'guardian_minor', t('api.guardian.minorAddress'), ['contact' => t('api.guardian.ownAddressField')]);
        }

        $token = Secrets::newToken();
        $id = DB::transaction(function () use ($childId, $contact, $relationship, $token) {
            // Çocuk hesabı kilitlenir: eşzamanlı iki davet sınırı birlikte aşamaz, tek bekleyen davet kuralı sırayla işlenir.
            $this->lockChild($childId);
            $this->assertSendQuota($childId);
            DB::table('guardian_links')->where('child_account_id', $childId)->where('status', 'pending')
                ->update(['status' => 'expired', 'token_enc' => null]);
            $id = Secrets::uuid();
            DB::table('guardian_links')->insert(['id' => $id, 'child_account_id' => $childId, 'guardian_contact' => $contact,
                'relationship' => $relationship, 'token_hash' => Secrets::sha256($token), 'token_enc' => FieldCrypto::encrypt($token, $id),
                'requested_at' => Clock::db(), 'last_sent_at' => Clock::db(), 'expires_at' => self::plusDays(self::INVITE_DAYS)]);
            DB::table('guardian_invite_sends')->insert(['id' => Secrets::uuid(), 'child_account_id' => $childId, 'link_id' => $id, 'sent_at' => Clock::db()]);

            return $id;
        });
        $this->sendInvite($id, $contact, $token, 'first');

        return $this->inviteState($childId);
    }

    public function resend(string $childId): array
    {
        $this->assertWaiting($childId);
        $sent = DB::transaction(function () use ($childId) {
            $this->lockChild($childId);
            $l = $this->latestLink($childId);
            if (! $l || ! in_array($l->status, ['pending', 'expired'], true) || ! $l->token_enc) {
                throw ApiError::make(409, 'conflict', t('api.guardian.nothingToResend'));
            }
            $wait = Clock::parse($l->last_sent_at)->getTimestamp() + self::RESEND_WAIT_SECONDS - Clock::now()->getTimestamp();
            if ($wait > 0) {
                throw ApiError::make(429, 'resend_wait', t('api.guardian.resendWait', ['s' => $wait]));
            }
            $this->assertSendQuota($childId);
            DB::table('guardian_links')->where('id', $l->id)->update(['status' => 'pending',
                'expires_at' => self::plusDays(self::INVITE_DAYS), 'last_sent_at' => Clock::db()]);
            DB::table('guardian_invite_sends')->insert(['id' => Secrets::uuid(), 'child_account_id' => $childId, 'link_id' => $l->id, 'sent_at' => Clock::db()]);

            return ['id' => $l->id, 'contact' => $l->guardian_contact, 'token' => FieldCrypto::decrypt($l->token_enc, $l->id)];
        });
        $this->sendInvite($sent['id'], $sent['contact'], $sent['token'], 'resend');

        return $this->inviteState($childId);
    }

    private function lockChild(string $childId): void
    {
        if (DB::table('accounts')->where('id', $childId)->lockForUpdate()->value('status') !== 'pending_guardian') {
            throw ApiError::make(409, 'conflict', t('api.guardian.notNeeded'));
        }
    }

    /** İlk davet ve yeniden gönderme birlikte sayılır (SMS/e-posta ile adres bombalamayı önler). */
    private function assertSendQuota(string $childId): void
    {
        $n = DB::table('guardian_invite_sends')->where('child_account_id', $childId)
            ->where('sent_at', '>', Clock::db(Clock::now()->modify('-1 hour')))->count();
        if ($n >= self::INVITES_PER_HOUR) {
            throw ApiError::make(429, 'too_many_invites', t('api.guardian.tooManyInvites'));
        }
    }

    private function sendInvite(string $linkId, string $contact, string $token, string $kind): void
    {
        $this->mailer->send(self::channelOf($contact), $contact, t('api.guardian.mailSubject'), t('api.guardian.mailBody', [
            'lead' => t($kind === 'reminder' ? 'api.guardian.mailLeadReminder' : 'api.guardian.mailLead'),
            'url' => rtrim((string) config('app.url'), '/').href('H-07', ['token' => $token]),
            'days' => self::INVITE_DAYS,
        ]));
        DB::table('guardian_links')->where('id', $linkId)->update(['last_sent_at' => Clock::db()]);
    }

    /** Veli reddettikten sonra çocuğun bilgilendirmeyi görüp hesabı kapatması. */
    public function closeAfterRejection(string $childId): void
    {
        $this->assertWaiting($childId);
        if ($this->latestLink($childId)?->status !== 'rejected') {
            throw ApiError::make(409, 'conflict', t('api.guardian.closeNeedsRejection'));
        }
        $this->closeAccount($childId);
    }

    private function closeAccount(string $childId): void
    {
        DB::transaction(function () use ($childId) {
            DB::table('accounts')->where('id', $childId)->where('status', 'pending_guardian')->update(['status' => 'closed', 'closed_at' => Clock::db()]);
            DB::table('sessions')->where('account_id', $childId)->whereNull('revoked_at')->update(['revoked_at' => Clock::db()]);
        });
    }

    // ---------------------------------------------------------------- H-07: veli onay sayfası
    private function linkByToken(string $token): ?object
    {
        return DB::table('guardian_links')->join('accounts', 'accounts.id', '=', 'guardian_links.child_account_id')
            ->leftJoin('profiles', 'profiles.account_id', '=', 'guardian_links.child_account_id')
            ->where('guardian_links.token_hash', Secrets::sha256($token))
            ->first(['guardian_links.id', 'guardian_links.status', 'guardian_links.expires_at', 'guardian_links.relationship',
                'guardian_links.child_account_id', 'guardian_links.guardian_contact', 'accounts.birth_date', 'accounts.region_code', 'profiles.pen_name']);
    }

    /** @return list<array{id:string, kind:string, version:int, title:string, body:string}> */
    private function consentDocuments(string $childId): array
    {
        $acc = DB::table('accounts')->join('regions', 'regions.code', '=', 'accounts.region_code')->where('accounts.id', $childId)
            ->first(['accounts.region_code', 'accounts.ui_language', 'regions.default_language']);
        $rows = DB::table('legal_documents')->whereIn('kind', ['guardian_consent', 'contest_rules'])
            ->whereIn('language_code', [$acc->ui_language, $acc->default_language])
            ->where(fn ($q) => $q->whereNull('region_code')->orWhere('region_code', $acc->region_code))
            ->where('effective_from', '<=', Clock::db())->orderByDesc('effective_from')
            ->get(['id', 'kind', 'version', 'title', 'body', 'language_code']);
        $pick = fn ($kind) => $rows->first(fn ($r) => $r->kind === $kind && $r->language_code === $acc->ui_language)
            ?? $rows->firstWhere('kind', $kind);
        $own = Legal::current($childId);
        $out = [];
        foreach (['guardian_consent', 'privacy_notice', 'terms', 'contest_rules'] as $kind) {
            $r = in_array($kind, ['privacy_notice', 'terms'], true)
                ? collect($own)->first(fn ($d) => ($d['kind'] ?? null) === $kind)
                : $pick($kind);
            if ($r) {
                $r = (array) $r;
                $out[] = ['id' => $r['id'], 'kind' => $kind, 'version' => $r['version'], 'title' => $r['title'], 'body' => $r['body']];
            }
        }

        return $out;
    }

    public function consentPage(string $token, ?string $viewerId): array
    {
        $empty = fn ($state) => ['state' => $state, 'childPenName' => null, 'ageGroup' => null, 'relationship' => null,
            'documents' => [], 'method' => null, 'viewerAccount' => 'anonymous', 'maskedContact' => null];
        $l = $this->linkByToken($token);
        if (! $l) {
            return $empty('used');
        }
        if ($l->status === 'expired' || ($l->status === 'pending' && Clock::parse($l->expires_at) <= Clock::now())) {
            return $empty('expired');
        }
        if ($l->status !== 'pending') {
            return $empty('used');
        }

        return [
            'state' => 'open',
            'childPenName' => $l->pen_name,
            'ageGroup' => self::ageGroup($l->birth_date),
            'relationship' => $l->relationship,
            'documents' => $this->consentDocuments($l->child_account_id),
            'method' => $this->method($l->region_code),
            'viewerAccount' => ! $viewerId ? 'anonymous'
                : ($this->guardianAccount($viewerId, $l->guardian_contact, $l->child_account_id) ? 'matches' : 'other'),
            'maskedContact' => IdentityUtil::maskTarget(self::channelOf($l->guardian_contact), $l->guardian_contact),
        ];
    }

    private function method(string $regionCode): string
    {
        return (string) DB::table('regions')->where('code', $regionCode)->value('guardian_verification');
    }

    private function isAdult(string $accountId): bool
    {
        $b = DB::table('accounts')->where('id', $accountId)->where('status', 'active')->value('birth_date');

        return $b !== null && ReaderBase::age($b) >= self::ADULT_AGE;
    }

    /**
     * Hesap, davetin gittiği adresin sahibi etkin yetişkin hesap mı? Hesaptaki e-posta ve telefon yalnızca
     * doğrulamadan sonra yazılır (kayıt ve adres değişikliği), bu yüzden eşleşme adrese ulaşmayı kanıtlar.
     */
    private function guardianAccount(string $accountId, string $contact, string $childId): bool
    {
        if ($accountId === $childId) {
            return false;
        }
        $a = DB::table('accounts')->where('id', $accountId)->where('status', 'active')->first(['birth_date', 'email', 'phone']);

        return $a && ReaderBase::age($a->birth_date) >= self::ADULT_AGE && ($a->email === $contact || $a->phone === $contact);
    }

    /** @return 'approved'|'rejected' */
    public function decide(string $token, string $decision, ?string $name, ?string $viewerId): string
    {
        $l = $this->linkByToken($token);
        if ($l?->status !== 'pending' || Clock::parse($l->expires_at) <= Clock::now()) {
            throw ApiError::make(410, 'link_closed', t('api.guardian.linkClosedAsk'));
        }
        if ($viewerId === $l->child_account_id) {
            throw ApiError::make(403, 'forbidden', t('api.guardian.childCannot'));
        }
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ApiError::make(422, 'validation', t('api.guardian.pickDecision'), ['decision' => t('api.guardian.pickDecision')]);
        }
        $name = trim((string) $name);
        if ($decision === 'approve' && ($name === '' || mb_strlen($name) > 120)) {
            throw ApiError::make(422, 'validation', t('api.guardian.nameRequired'), ['name' => t('api.guardian.nameField')]);
        }
        $method = $this->method($l->region_code);
        $matches = $viewerId && $this->guardianAccount($viewerId, $l->guardian_contact, $l->child_account_id);
        // adult_account: onay yalnızca davet adresinin sahibi yetişkin hesapla verilir (çocuk kendi ikinci adresini
        // veli diye yazıp oturumsuz onaylayamaz). Reddetmek hesapsız da olur: zarar vermez.
        if ($decision === 'approve' && $method === 'adult_account' && ! $matches) {
            throw ApiError::make(403, 'guardian_account_needed', t('api.guardian.accountNeeded'));
        }
        $guardianId = $matches ? $viewerId : ($viewerId && $this->isAdult($viewerId) ? $viewerId : null);

        if ($decision === 'reject') {
            $n = DB::table('guardian_links')->where('id', $l->id)->where('status', 'pending')
                ->update(['status' => 'rejected', 'decided_at' => Clock::db(), 'guardian_account_id' => $guardianId, 'token_enc' => null]);
            if (! $n) {
                throw ApiError::make(410, 'link_closed', t('api.guardian.linkClosed'));
            }

            return 'rejected';
        }

        $docs = $this->consentDocuments($l->child_account_id);
        DB::transaction(function () use ($l, $guardianId, $name, $method, $docs) {
            // Davet beklerken kapanan (ya da başka yoldan etkinleşen) hesap onayla yeniden açılmaz.
            if (DB::table('accounts')->where('id', $l->child_account_id)->lockForUpdate()->value('status') !== 'pending_guardian') {
                throw ApiError::make(410, 'link_closed', t('api.guardian.linkClosed'));
            }
            $n = DB::table('guardian_links')->where('id', $l->id)->where('status', 'pending')->update(['status' => 'approved',
                'decided_at' => Clock::db(), 'guardian_account_id' => $guardianId, 'guardian_name' => FieldCrypto::encrypt($name, $l->id),
                'verification_method' => $method,
                // Karar verildi: hatırlatma için tutulan jeton artık gerekmez.
                'token_enc' => null]);
            if (! $n) {
                throw ApiError::make(410, 'link_closed', t('api.guardian.linkClosed'));
            }
            foreach ($docs as $d) {
                DB::table('consents')->insert(['id' => Secrets::uuid(), 'account_id' => $l->child_account_id, 'document_id' => $d['id'],
                    'granted_by_account_id' => $guardianId, 'guardian_link_id' => $l->id, 'granted_at' => Clock::db()]);
            }
            // Profil (rumuz) önceden kurulmuştur; metinleri veli onayladığından çocuk H-09'u yinelemez.
            DB::table('accounts')->where('id', $l->child_account_id)->where('status', 'pending_guardian')->update(['status' => 'active']);
        });

        return 'approved';
    }

    // ---------------------------------------------------------------- veli hesabı
    /** Davet adresiyle kayıtlı yetişkin hesabı, onaylanmış bağlara sahip çıkar (adres kayıtta doğrulanmıştır). */
    public function attach(string $accountId): void
    {
        $a = DB::table('accounts')->where('id', $accountId)->first(['email', 'phone', 'birth_date', 'status']);
        if ($a?->status !== 'active' || ReaderBase::age($a->birth_date) < self::ADULT_AGE) {
            return;
        }
        $contacts = array_values(array_filter([$a->email, $a->phone]));
        if (! $contacts) {
            return;
        }
        DB::table('guardian_links')->where('status', 'approved')->whereNull('guardian_account_id')
            ->whereIn('guardian_contact', $contacts)->where('child_account_id', '!=', $accountId)
            ->update(['guardian_account_id' => $accountId]);
    }

    private function myLinks(string $accountId): Collection
    {
        $this->attach($accountId);

        return DB::table('guardian_links')->join('accounts', 'accounts.id', '=', 'guardian_links.child_account_id')
            ->join('profiles', 'profiles.account_id', '=', 'guardian_links.child_account_id')
            ->where('guardian_links.guardian_account_id', $accountId)->where('guardian_links.status', 'approved')
            ->orderBy('guardian_links.decided_at')
            ->get(['guardian_links.id as linkId', 'guardian_links.child_account_id as childId', 'guardian_links.decided_at',
                'profiles.pen_name', 'accounts.birth_date', 'accounts.status', 'accounts.timezone']);
    }

    /** Bağ veliye ait mi; çocuk hesabını döner. */
    public function ownedLink(string $accountId, string $linkId): object
    {
        $this->attach($accountId);
        $l = Secrets::isUuid($linkId) ? DB::table('guardian_links')->join('profiles', 'profiles.account_id', '=', 'guardian_links.child_account_id')
            ->where('guardian_links.id', $linkId)->where('guardian_links.guardian_account_id', $accountId)
            ->first(['guardian_links.id', 'guardian_links.child_account_id', 'guardian_links.status', 'profiles.pen_name']) : null;
        if ($l?->status !== 'approved') {
            throw ApiError::make(404, 'not_found', t('api.guardian.childNotFound'));
        }

        return $l;
    }

    private function termsRequests(Collection $links): array
    {
        $out = [];
        foreach ($links as $l) {
            if ($l->status !== 'active') {
                continue;
            }
            foreach (Legal::pending($l->childId) as $d) {
                $d = (array) $d;
                $out[] = ['linkId' => $l->linkId, 'id' => "terms.{$l->linkId}.{$d['id']}", 'kind' => 'terms', 'childPenName' => $l->pen_name,
                    'title' => t('api.guardian.termsTitle', ['title' => $d['title'], 'v' => $d['version']]),
                    'detail' => $d['changeSummary'] ?? null, 'announceName' => null, 'dueAt' => null];
            }
        }

        return $out;
    }

    private function pendingRows(array $linkIds): Collection
    {
        return $linkIds ? DB::table('guardian_requests')->whereIn('link_id', $linkIds)->where('status', 'pending')
            ->where('due_at', '>', Clock::db())->orderBy('created_at')->get() : collect();
    }

    /** Programın saat dilimine göre bugünden n gün önceki tarih (YYYY-AA-GG). */
    private static function daysAgo(int $n): string
    {
        return Clock::now()->setTimezone(new DateTimeZone('Europe/Istanbul'))->modify("-{$n} days")->format('Y-m-d');
    }

    public function panel(string $accountId): array
    {
        $links = $this->myLinks($accountId);
        $terms = $this->termsRequests($links);
        $rows = $this->pendingRows($links->pluck('linkId')->all());
        $since = self::daysAgo(6);
        $children = [];
        foreach ($links as $l) {
            $act = DB::table('reader_daily_activity')->where('account_id', $l->childId)
                ->selectRaw('MAX(activity_date) AS last_on, COALESCE(SUM(CASE WHEN activity_date >= ? THEN active_seconds END), 0) AS secs,
                    COALESCE(SUM(CASE WHEN activity_date >= ? THEN parts_read END), 0) AS parts', [$since, $since])->first();
            $pending = count(array_filter($terms, fn ($t) => $t['linkId'] === $l->linkId)) + $rows->where('link_id', $l->linkId)->count();
            $children[] = [
                'linkId' => $l->linkId, 'penName' => $l->pen_name, 'ageGroup' => self::ageGroup($l->birth_date),
                'status' => match ($l->status) {
                    'active' => 'active', 'suspended' => 'suspended', default => 'setting_up'
                },
                'lastActiveOn' => $act->last_on ? substr((string) $act->last_on, 0, 10) : null,
                'minutesLast7Days' => (int) round(((int) $act->secs) / 60), 'partsReadLast7Days' => (int) $act->parts,
                'pendingRequests' => $pending,
            ];
        }

        return ['children' => $children, 'pendingRequests' => array_sum(array_column($children, 'pendingRequests'))];
    }

    public function approvals(string $accountId): array
    {
        $links = $this->myLinks($accountId);
        $names = $links->pluck('pen_name', 'linkId');
        $byChild = $links->pluck('pen_name', 'childId');
        $given = $links->map(fn ($l) => ['id' => $l->linkId, 'type' => 'link', 'childPenName' => $l->pen_name,
            'title' => t('api.guardian.linkTitle'), 'grantedAt' => Clock::parse($l->decided_at) ?? Clock::now()])->all();
        $extra = DB::table('consents')->join('legal_documents', 'legal_documents.id', '=', 'consents.document_id')
            ->where('consents.granted_by_account_id', $accountId)->whereNull('consents.revoked_at')
            ->whereIn('legal_documents.kind', ['anthology_license', 'public_name_consent'])->orderByDesc('consents.granted_at')
            ->get(['consents.id', 'consents.account_id', 'consents.granted_at', 'legal_documents.title']);
        foreach ($extra as $c) {
            $given[] = ['id' => $c->id, 'type' => 'consent', 'childPenName' => $byChild[$c->account_id] ?? '', 'title' => $c->title,
                'grantedAt' => Clock::parse($c->granted_at)];
        }
        $requests = array_map(function ($r) {
            unset($r['linkId']);

            return $r;
        }, $this->termsRequests($links));
        foreach ($this->pendingRows($names->keys()->all()) as $r) {
            $requests[] = ['id' => $r->id, 'kind' => $r->kind, 'childPenName' => $names[$r->link_id] ?? '',
                'title' => t('api.guardian.request_'.$r->kind), 'detail' => $r->detail, 'announceName' => $r->announce_name,
                'dueAt' => Clock::parse($r->due_at)];
        }

        return ['given' => $given, 'requests' => $requests];
    }

    public function decideRequest(string $accountId, string $requestId, string $decision, ?string $announceName = null): void
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ApiError::make(422, 'validation', t('api.guardian.pickDecision'));
        }
        $announceName = trim((string) $announceName) === '' ? null : mb_substr(trim((string) $announceName), 0, 200);
        $parts = explode('.', $requestId);
        if ($parts[0] === 'terms' && count($parts) === 3) {
            [, $linkId, $docId] = $parts;
            if (! Secrets::isUuid($linkId) || ! Secrets::isUuid($docId)) {
                throw ApiError::make(404, 'not_found', t('api.guardian.requestNotFound'));
            }
            $l = $this->ownedLink($accountId, $linkId);
            if (! collect(Legal::pending($l->child_account_id))->contains(fn ($d) => ((array) $d)['id'] === $docId)) {
                throw ApiError::make(409, 'conflict', t('api.guardian.requestAnswered'));
            }
            // Reddedilen sürüm onaylanmış sayılmaz; çocuk yalnızca okuyabilir, talep bekler (varsayılan: izin yok).
            if ($decision === 'approve') {
                DB::table('consents')->insert(['id' => Secrets::uuid(), 'account_id' => $l->child_account_id, 'document_id' => $docId,
                    'granted_by_account_id' => $accountId, 'guardian_link_id' => $l->id, 'granted_at' => Clock::db()]);
            }

            return;
        }
        $r = Secrets::isUuid($requestId) ? DB::table('guardian_requests')->where('id', $requestId)->first() : null;
        if (! $r) {
            throw ApiError::make(404, 'not_found', t('api.guardian.requestNotFound'));
        }
        $l = $this->ownedLink($accountId, $r->link_id);
        if ($r->status !== 'pending' || Clock::parse($r->due_at) <= Clock::now()) {
            throw ApiError::make(409, 'conflict', t('api.guardian.requestClosed'));
        }
        if ($decision === 'approve' && $r->kind === 'public_name' && ! $announceName) {
            throw ApiError::make(422, 'validation', t('api.guardian.announceRequired'), ['announceName' => t('api.guardian.announceField')]);
        }
        DB::transaction(function () use ($r, $l, $accountId, $decision, $announceName) {
            // Aynı talebe eşzamanlı iki yanıttan yalnızca biri işlenir (çift onay kaydı olmaz).
            $n = DB::table('guardian_requests')->where('id', $r->id)->where('status', 'pending')->update([
                'status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_at' => Clock::db(), 'decided_by' => $accountId,
                'announce_name' => $decision === 'approve' ? ($announceName ?? $r->announce_name) : null]);
            if (! $n) {
                throw ApiError::make(409, 'conflict', t('api.guardian.requestAnswered'));
            }
            $docKind = match ($r->kind) {
                'anthology' => 'anthology_license', 'public_name' => 'public_name_consent', default => null
            };
            if ($decision === 'approve' && $docKind) {
                $docId = DB::table('legal_documents')->where('kind', $docKind)->orderByDesc('effective_from')->value('id');
                $consentId = null;
                if ($docId) {
                    $consentId = Secrets::uuid();
                    DB::table('consents')->insert(['id' => $consentId, 'account_id' => $l->child_account_id, 'document_id' => $docId,
                        'granted_by_account_id' => $accountId, 'guardian_link_id' => $l->id, 'subject_type' => $r->subject_type,
                        'subject_id' => $r->subject_id, 'granted_at' => Clock::db()]);
                }
                // Antoloji izni (E7): veli onayı daveti "izin verildi" yapar; çocuğun kitaptaki adı rumuzudur.
                if ($r->kind === 'anthology' && $r->subject_type === 'anthology_item' && $r->subject_id) {
                    $item = DB::table('anthology_items as i')->join('works as w', 'w.id', '=', 'i.work_id')
                        ->join('anthologies as a', 'a.id', '=', 'i.anthology_id')->where('i.id', $r->subject_id)
                        ->where('w.author_account_id', $l->child_account_id)->lockForUpdate()
                        ->first(['i.id', 'i.status', 'i.work_id', 'i.anthology_id', 'a.status as anthology_status']);
                    if ($item?->status === 'invited' && $item->anthology_status !== 'printed') {
                        Anthology::lock($item->anthology_id);
                        Anthology::grant(['itemId' => $item->id, 'workId' => $item->work_id, 'accountId' => $l->child_account_id,
                            'grantedBy' => $accountId, 'displayName' => $l->pen_name, 'contact' => null, 'consentId' => $consentId,
                            'guardianLinkId' => $l->id]);
                    }
                }
                // Ödülde ad ilanı (E5): velinin yazdığı ad, ödülün ilan adı olur
                if ($r->kind === 'public_name' && $r->subject_type === 'work' && $r->subject_id) {
                    DB::table('awards')->where('work_id', $r->subject_id)->whereNull('revoked_at')
                        ->update(['public_name' => $announceName ?? $r->announce_name, 'public_name_consent_id' => $consentId]);
                }
            }
            // Veli antoloji iznini vermedi: eser antolojiye girmez, platformdaki yayın etkilenmez.
            if ($decision === 'reject' && $r->kind === 'anthology' && $r->subject_type === 'anthology_item' && $r->subject_id) {
                DB::table('anthology_items')->where('id', $r->subject_id)->where('status', 'invited')
                    ->update(['status' => 'declined', 'responded_at' => Clock::db(), 'responded_by' => $accountId]);
            }
        });
    }

    /** @param 'link'|'consent' $type @param 'keep'|'remove'|null $works */
    public function revoke(string $accountId, string $type, string $id, ?string $works = null): void
    {
        if ($type === 'consent') {
            // Yalnızca V-03'te tek tek verilen onaylar (antoloji, ad ilanı) ayrı geri alınır; hesap açılışında verilen metin
            // onayları bağla birlikte geri alınır (çocuk şartsız etkin kalmasın).
            $n = Secrets::isUuid($id) ? DB::table('consents')->where('id', $id)->where('granted_by_account_id', $accountId)->whereNull('revoked_at')
                ->whereIn('document_id', DB::table('legal_documents')->select('id')->whereIn('kind', ['anthology_license', 'public_name_consent']))
                ->update(['revoked_at' => Clock::db()]) : 0;
            if (! $n) {
                throw ApiError::make(404, 'not_found', t('api.guardian.consentNotFound'));
            }

            return;
        }
        if ($type !== 'link') {
            throw ApiError::notFound();
        }
        $l = $this->ownedLink($accountId, $id);
        DB::transaction(function () use ($l, $accountId, $works) {
            DB::table('guardian_links')->where('id', $l->id)->update(['status' => 'revoked', 'decided_at' => Clock::db()]);
            DB::table('consents')->where('guardian_link_id', $l->id)->whereNull('revoked_at')->update(['revoked_at' => Clock::db()]);
            // Çocuk yeniden veli adımına döner: yalnızca okur, yazamaz (A2).
            DB::table('accounts')->where('id', $l->child_account_id)->whereIn('status', ['active', 'suspended'])->update(['status' => 'pending_guardian']);
            if ($works === 'remove') {
                DB::table('data_requests')->insert(['id' => Secrets::uuid(), 'account_id' => $l->child_account_id, 'requested_by' => $accountId,
                    'kind' => 'work_removal', 'detail' => t('api.guardian.workRemovalDetail'), 'requested_at' => Clock::db(),
                    'due_at' => self::plusDays(self::DATA_DUE_DAYS)]);
            }
        });
    }

    // ---------------------------------------------------------------- arka plan: süre, hatırlatma, kapanış
    public function tick(): int
    {
        $now = Clock::db();
        $n = DB::table('guardian_links')->where('status', 'pending')->where('expires_at', '<=', $now)->update(['status' => 'expired']);
        DB::table('guardian_requests')->where('status', 'pending')->where('due_at', '<=', $now)->update(['status' => 'expired']);
        $pending = DB::table('guardian_links')->where('status', 'pending')->whereNotNull('token_enc')
            ->where('reminder_count', '<', count(self::REMINDER_DAYS))
            ->get(['id', 'guardian_contact', 'token_enc', 'reminder_count', 'requested_at']);
        foreach ($pending as $l) {
            $day = self::REMINDER_DAYS[$l->reminder_count] ?? null;
            if ($day === null || Clock::parse($l->requested_at)->modify("+{$day} days") > Clock::now()) {
                continue;
            }
            $claimed = DB::table('guardian_links')->where('id', $l->id)->where('reminder_count', $l->reminder_count)
                ->update(['reminder_count' => $l->reminder_count + 1]);
            if (! $claimed) {
                continue;
            }
            try {
                $this->sendInvite($l->id, $l->guardian_contact, FieldCrypto::decrypt($l->token_enc, $l->id), 'reminder');
                $n++;
            } catch (\Throwable $e) {
                Log::error('Veli hatırlatması gönderilemedi: '.$e->getMessage());
            }
        }
        $stale = DB::table('guardian_links')->where('status', 'rejected')
            ->where('decided_at', '<=', Clock::db(Clock::now()->modify('-'.self::REJECTED_CLOSE_DAYS.' days')))->pluck('child_account_id');
        foreach ($stale->unique() as $child) {
            if ($this->latestLink($child)?->status === 'rejected') {
                $this->closeAccount($child);
            }
        }

        return $n;
    }
}
