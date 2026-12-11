<?php

namespace App\Modules\Identity;

use App\Auth\SessionRef;
use App\Auth\Viewer;
use App\Auth\ViewerResolver;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Taxonomy;
use Illuminate\Support\Facades\DB;

/** Üst çubuk ve menü için oturumdaki kullanıcı (identity.service.ts). 18 yaş altında gerçek ad hiç dönmez. */
class IdentityService extends ViewerResolver
{
    public function resolve(SessionRef $s): ?Viewer
    {
        return $this->viewer($s->accountId);
    }

    public function viewer(string $accountId): ?Viewer
    {
        $a = DB::table('accounts')->join('profiles', 'profiles.account_id', '=', 'accounts.id')
            ->where('accounts.id', $accountId)
            ->first(['accounts.id', 'accounts.birth_date', 'accounts.ui_language', 'accounts.email', 'accounts.phone',
                'profiles.pen_name', 'profiles.real_name', 'profiles.show_real_name']);
        if (! $a) {
            return null;
        }
        $lang = $a->ui_language;
        $isMinor = AuthService::age($a->birth_date) < AuthRules::ADULT_AGE;
        // Unvan adı tanımlı rolden gelir (göç 0009); sonradan eklenen roller kod içi sıranın ardından gelir.
        $roleNames = DB::table('staff_roles as sr')->join('role_definitions as d', 'd.code', '=', 'sr.role')->where('sr.account_id', $accountId)
            ->whereNull('sr.revoked_at')->orderBy('d.sort_order')->pluck('d.name', 'sr.role')->all();
        $roles = array_keys($roleNames);
        $rank = fn ($r) => ($i = array_search($r, Taxonomy::ROLE_PRIORITY, true)) === false ? PHP_INT_MAX : $i;
        usort($roles, fn ($x, $y) => $rank($x) <=> $rank($y));
        $crafts = DB::table('account_crafts')->join('crafts', 'crafts.code', '=', 'account_crafts.craft_code')
            ->where('account_crafts.account_id', $accountId)->get(['account_crafts.rank', 'crafts.rank_titles_i18n']);
        $craftTitles = $crafts->map(fn ($c) => (json_decode($c->rank_titles_i18n, true)[$lang] ?? [])[$c->rank] ?? '')->filter()->values()->all();
        $hasWorks = DB::table('works')->where('author_account_id', $accountId)->exists();
        $titles = [...array_map(fn ($r) => $roleNames[$r], $roles), ...$craftTitles];
        // Veli: bağı hesaba işlenmiş ya da davetin gittiği adres bu hesabın (doğrulanmış) adresi.
        $contacts = array_values(array_filter([$a->email, $a->phone]));
        $guardian = DB::table('guardian_links')->where('status', 'approved')->where('child_account_id', '!=', $accountId)
            ->where(fn ($q) => $q->where('guardian_account_id', $accountId)
                ->when($contacts, fn ($q) => $q->orWhereIn('guardian_contact', $contacts)))->exists();
        // İleri tarihli bildirim (ör. planlı sonuç ilanı) zamanı gelmeden sayılmaz.
        $unread = DB::table('notifications')->where('account_id', $accountId)->where('channel', 'in_app')
            ->whereNull('read_at')->where('scheduled_for', '<=', Clock::db())->count();

        return new Viewer(
            accountId: $a->id,
            penName: $a->pen_name,
            displayName: ! $isMinor && $a->show_real_name && $a->real_name
                ? IdentityUtil::formatDisplayName(FieldCrypto::decrypt($a->real_name, $a->id), $lang) : $a->pen_name,
            title: $titles[0] ?? t('api.readerTitle'),
            otherTitles: array_slice($titles, 1),
            isMinor: $isMinor,
            uiLanguage: $lang,
            roles: $roles,
            isProducer: $crafts->isNotEmpty() || $hasWorks,
            isGuardian: $guardian,
            unreadNotifications: $unread,
        );
    }
}
