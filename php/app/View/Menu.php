<?php

namespace App\View;

use App\Auth\Viewer;
use App\Support\Taxonomy;

/**
 * Üst çubuk menüsü (Tasarım §2 Üst çubuk > Menü). Görev gerektiren bağlantılar yalnızca yetkiliye görünür.
 * Okurun dergi seçimi (köşe, düzey, bölüm) ana sayfanın adres parametrelerinde taşınır.
 */
final class Menu
{
    public const DEFAULT_SELECTION = ['corner' => 'tefrika', 'level' => 'high', 'section' => 'everyone'];

    public static function issueHref(array $sel): string
    {
        $q = [];
        foreach (self::DEFAULT_SELECTION as $k => $def) {
            if (($sel[$k] ?? $def) !== $def) {
                $q[$k] = $sel[$k];
            }
        }

        return href('O-01', [], $q);
    }

    /** @return list<array{id:string,label:string,rows:list<array{label:string,href:string,selected?:bool}>,note?:string}> */
    public static function build(?Viewer $v, ?array $selection = null, ?string $themeTitle = null, ?string $resumeHref = null): array
    {
        $sel = array_merge(self::DEFAULT_SELECTION, $selection ?? []);
        $levels = array_values(array_filter(Taxonomy::PILOT_LEVELS, fn ($l) => ! ($v?->isMinor && in_array($l, ['university', 'adult'], true))));
        $groups = [];
        $groups[] = ['id' => 'corners', 'label' => t('ui.groupCorners'), 'rows' => array_map(fn ($c) => [
            'label' => t("corner.{$c}"), 'href' => self::issueHref([...$sel, 'corner' => $c]), 'selected' => $c === $sel['corner'],
        ], Taxonomy::corners())];
        $groups[] = ['id' => 'level', 'label' => t('ui.groupLevel'), 'rows' => array_map(fn ($l) => [
            'label' => t("level.{$l}"), 'href' => self::issueHref([...$sel, 'level' => $l]), 'selected' => $l === $sel['level'],
        ], $levels)];
        $sectionLabel = fn ($s) => $s === 'everyone' ? t('ui.sectionEveryone') : ($s === 'authors' ? t('ui.sectionAuthors') : t('ui.sectionLittle'));
        $groups[] = ['id' => 'section', 'label' => t('ui.groupSection'), 'rows' => array_map(fn ($s) => [
            'label' => $sectionLabel($s), 'href' => self::issueHref([...$sel, 'section' => $s]), 'selected' => $s === $sel['section'],
        ], Taxonomy::PILOT_SECTIONS)];

        $nav = [['label' => t('ui.home'), 'href' => href('O-01')]];
        if ($v && $resumeHref) {
            $nav[] = ['label' => t('ui.resume'), 'href' => $resumeHref];
        }
        $nav[] = ['label' => $themeTitle ? t('ui.theme').': '.$themeTitle : t('ui.theme'), 'href' => href('O-02')];
        $nav[] = ['label' => t('ui.search'), 'href' => href('O-10')];
        $nav[] = ['label' => t('ui.results'), 'href' => href('O-15')];
        $nav[] = ['label' => t('ui.archive'), 'href' => href('O-16')];
        $nav[] = ['label' => t('ui.workshops'), 'href' => href('O-17')];
        $nav[] = ['label' => t('ui.littlePens'), 'href' => href('O-18')];
        if ($v) {
            $nav[] = ['label' => t('ui.badges'), 'href' => href('O-14')];
            $nav[] = ['label' => $v->unreadNotifications ? t('ui.notifications').' ('.$v->unreadNotifications.')' : t('ui.notifications'), 'href' => href('O-13')];
        }
        $groups[] = ['id' => 'nav', 'label' => t('ui.groupNav'), 'rows' => $nav];

        if ($v) {
            $work = [['label' => t('ui.studio'), 'href' => href('S-01')]];
            if ($v->has('editor', 'board_member', 'comment_moderator')) {
                $work[] = ['label' => t('ui.reviewPanel'), 'href' => href('Y-01')];
            }
            if ($v->has('judge')) {
                $work[] = ['label' => t('ui.judgePanel'), 'href' => href('J-02')];
            }
            if ($v->has('applications_board', 'ustad')) {
                $work[] = ['label' => t('ui.applicationsPanel'), 'href' => href('Y-13')];
            }
            if ($v->has('coordinator')) {
                $work[] = ['label' => t('ui.shifts'), 'href' => href('Y-11')];
            }
            $work[] = ['label' => t('ui.promotion'), 'href' => href('S-12')];
            if (! $v->isMinor) {
                $work[] = ['label' => t('ui.teacher'), 'href' => href('V-05')];
            }
            if ($v->isGuardian) {
                $work[] = ['label' => t('ui.guardianPanel'), 'href' => href('V-01')];
            }
            if ($v->has('ustad', 'coordinator', 'safeguarding_officer', 'data_officer', 'legal_officer')) {
                $work[] = ['label' => t('ui.admin'), 'href' => href('K-01')];
            }
            $groups[] = ['id' => 'work', 'label' => t('ui.groupWork'), 'rows' => $work];
        }

        $account = [];
        if ($v) {
            $account[] = ['label' => t('ui.settings'), 'href' => href('H-12')];
        }
        $account[] = ['label' => t('ui.language').': '.t('language.tr'), 'href' => $v ? href('H-12') : href('H-01')];
        if ($v) {
            $account[] = ['label' => t('ui.logout'), 'href' => '/cikis'];
        }
        $g = ['id' => 'account', 'label' => t('ui.groupAccount'), 'rows' => $account];
        if ($v && $v->otherTitles) {
            $g['note'] = t('ui.otherTitles').': '.implode(', ', $v->otherTitles);
        }
        $groups[] = $g;

        return $groups;
    }
}
