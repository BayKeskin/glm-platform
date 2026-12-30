<?php

namespace App\Support;

use App\Modules\Admin\AdminBase;

/**
 * Eksik giderme yolu (Karar, Hocam 2026-12-20): bir eksik, engel ya da koşul gösterilen her yerde eksiğin nasıl
 * giderileceği bir cümleyle yazılır; bakan kişi gidermeye yetkiliyse yanında doğrudan ilgili ekrana giden bağlantı,
 * değilse kimin giderebileceği durur. Bütün eksikler bu katalogdan geçer; ekran kodu, yetkili görevler ve metin
 * anahtarları tek yerde. Metinler `gap.how.<anahtar>` ve `gap.action.<anahtar>`, kişi cümlesi `gap.who`.
 *
 * Görev listesi boşsa ([]) eksiği oturum açmış herkes kendi giderir (ör. yazarın kendi bölümü).
 */
final class Gap
{
    /** @var array<string, array{0:string, 1:list<string>, 2?:string}> anahtar => [ekran kodu, yetkili görevler, #bölüm] */
    public const CATALOG = [
        // K-02 sezon geçişi
        'theme_missing' => ['K-03', ['coordinator']],
        'theme_request' => ['K-03', ['coordinator']],
        'theme_approve' => ['K-03', ['board_member']],
        'dates_missing' => ['K-02', ['coordinator'], 'donem'],
        'no_open_category' => ['K-04', ['coordinator']],
        'category_without_editor' => ['K-06', ['coordinator', 'ustad']],
        'no_backup_safeguarding' => ['K-06', ['coordinator', 'ustad']],
        'previous_season_active' => ['K-02', ['coordinator']],
        'no_formula' => ['K-05', ['coordinator']],
        'judging_round_open' => ['K-09', ['coordinator']],
        'season_advance' => ['K-02', ['coordinator']],
        'no_season' => ['K-02', ['coordinator']],
        // K-09 hakem turları
        'no_codes' => ['K-09', ['coordinator']],
        'not_distributed' => ['K-09', ['coordinator']],
        'prelim_not_locked' => ['K-09', ['coordinator']],
        'panel_size' => ['K-09', ['coordinator']],
        'no_pedagogue' => ['K-09', ['coordinator']],
        'unsigned_judges' => ['K-09', ['coordinator']],
        'no_shortlist' => ['K-09', ['coordinator']],
        'not_enough_judges' => ['K-06', ['coordinator', 'ustad']],
        'judge_role' => ['K-06', ['coordinator', 'ustad']],
        'rounds_open' => ['K-09', ['coordinator']],
        // Görevli eksikleri
        'editor_expert' => ['K-06', ['coordinator', 'ustad']],
        'low_editors' => ['K-21', ['coordinator', 'ustad']],
        'mentor_role' => ['K-06', ['coordinator', 'ustad']],
        'empty_category' => ['K-04', ['coordinator', 'ustad']],
        'applications_board_short' => ['K-06', ['coordinator', 'ustad']],
        // Hukuk ve bölge
        'legal_publish' => ['K-17', ['legal_officer']],
        'legal_unfinished' => ['K-17', ['legal_officer']],
        'region_closed' => ['K-07', ['coordinator']],
        'region_legal' => ['K-07', ['coordinator']],
        // Yazar, editör, öğretmen tarafı
        'guide_unread' => ['Y-10', ['editor', 'comment_moderator']],
        'teacher_unverified' => ['V-04', []],
        'workshop_member' => ['O-17', []],
        'previous_rejected' => ['S-06', []],
        'not_published' => ['S-06', []],
        'account_suspended' => ['H-15', []],
        'submission_banned' => ['O-13', []],
        'media_no_works' => ['S-02', []],
    ];

    /**
     * Eksiğin giderme yolu: how (her zaman), yetkiliyse href + action, değilse who.
     *
     * @param  array<string, string|int>  $params  ekran parametreleri ve sorgu (sezon gibi)
     * @param  bool|null  $can  bakanın yetkisi servis tarafından belli ise (ör. ilmî onay); yoksa görevlerden
     * @param  string|null  $me  bakan hesap servis tarafından belli ise; yoksa isteğin oturumu
     * @param  array<string, string|int>  $text  "nasıl" cümlesindeki sayı ve adlar
     * @return array{key:string, how:string, href:?string, action:?string, who:?string}
     */
    public static function fix(string $key, array $params = [], array $query = [], ?bool $can = null, ?string $me = null, array $text = []): array
    {
        [$screen, $roles] = self::CATALOG[$key] ?? throw new \InvalidArgumentException("Bilinmeyen eksik: {$key}");
        $anchor = self::CATALOG[$key][2] ?? null;
        $can ??= $roles === [] ? ($me !== null || self::signedIn()) : (bool) array_intersect($roles, self::viewerRoles($me));
        $href = $can ? Screens::href($screen, $params, $query).($anchor ? '#'.$anchor : '') : null;
        // Giderme yeri bakılan ekranın kendisiyse (ör. K-09'daki "Dağıt") bağlantı aynı sayfayı açardı: yalnızca nasıl yazılır.
        if ($href && ! $anchor && request()->isMethod('GET') && self::sameScreen($href)) {
            $href = null;
        }

        return ['key' => $key, 'how' => t('gap.how.'.$key, $text), 'href' => $href, 'action' => $href ? t('gap.action.'.$key) : null,
            'who' => $can || $roles === [] ? null : self::who($key, $roles)];
    }

    /** Bağlantı bakılan sayfanın kendisi mi: yol aynı ve bağlantının sorgusu sayfanınkinin içinde (sezon seçimi gibi). */
    private static function sameScreen(string $href): bool
    {
        $r = request();
        if (parse_url($href, PHP_URL_PATH) !== '/'.ltrim($r->path(), '/')) {
            return false;
        }
        parse_str((string) parse_url($href, PHP_URL_QUERY), $q);

        return array_diff_assoc(array_map('strval', $q), array_map('strval', array_filter($r->query(), 'is_scalar'))) === [];
    }

    /** "Bunu koordinatör ya da Üstad yapabilir." Özel cümlesi olan eksik (ör. ilmî onay) onu kullanır. */
    private static function who(string $key, array $roles): ?string
    {
        if (Msg::has('gap.whoOf.'.$key)) {
            // Boş cümle: kimin yapacağı "nasıl" cümlesinde zaten yazar (tema onayı).
            return t('gap.whoOf.'.$key) ?: null;
        }
        // Cümle içinde küçük harf; "Üstad" unvandır, büyük kalır.
        $names = array_map(fn ($r) => $r === 'ustad' ? t('api.roles.'.$r) : mb_strtolower(t('api.roles.'.$r)), $roles);

        return t('gap.who', ['roles' => implode(t('gap.or'), $names)]);
    }

    private static function signedIn(): bool
    {
        return (bool) request()->attributes->get('qlm.session');
    }

    /** Bakanın geçerli görevleri (istek başına bir kez). */
    public static function viewerRoles(?string $me = null): array
    {
        if ($me !== null) {
            return Taxonomy::effectiveRoles(app(AdminBase::class)->roles($me)->pluck('role')->unique()->values()->all());
        }
        $r = request();
        if (! $r->attributes->has('qlm.gapRoles')) {
            $s = $r->attributes->get('qlm.session');
            $r->attributes->set('qlm.gapRoles', $s ? Taxonomy::effectiveRoles(app(AdminBase::class)->roles($s->accountId)->pluck('role')->unique()->values()->all()) : []);
        }

        return $r->attributes->get('qlm.gapRoles');
    }
}
