<?php

namespace App\Support;

/** Pilotun sabit sınıflandırması (packages/contracts/src/taxonomy.ts karşılığı). Türler kayıt olarak da durur. */
final class Taxonomy
{
    public const GENRES = ['story', 'essay', 'poem', 'letter', 'question', 'script'];

    public const LEVELS = ['primary', 'middle', 'high', 'university', 'adult'];

    public const SECTIONS = ['authors', 'everyone', 'little_pens'];

    /** Köşe → tür. Varsayım: "Tefrika" köşesi pilotta yalnızca hikâye türünü gösterir. */
    public const CORNER_GENRE = [
        'tefrika' => 'story',
        'deneme' => 'essay',
        'siir' => 'poem',
        'mektup' => 'letter',
        'soru' => 'question',
        'senaryo' => 'script',
    ];

    /** Pilotta açık düzeyler ve bölümler (Mimari §12 Faz 1). Çocuk hesabında yetişkin düzeyi görünmez. */
    public const PILOT_LEVELS = ['high', 'university', 'adult'];

    public const PILOT_SECTIONS = ['everyone', 'authors'];

    public const STAFF_ROLES = [
        'superadmin', 'ustad', 'coordinator', 'editor', 'board_member', 'applications_board', 'judge', 'critic',
        'comment_moderator', 'data_officer', 'safeguarding_officer', 'legal_officer', 'mentor', 'translator_reviewer',
    ];

    /** Unvan sırası: üst çubukta ilk görev unvanı görünür (contracts titles.ts rolePriority). */
    public const ROLE_PRIORITY = [
        'superadmin', 'ustad', 'coordinator', 'editor', 'board_member', 'applications_board', 'judge', 'critic',
        'safeguarding_officer', 'data_officer', 'legal_officer', 'comment_moderator', 'mentor', 'translator_reviewer',
    ];

    /**
     * Süperadmin'in kapsadığı görevler (Hocam, 2026-12-28): bütün yönetim ekranları, koruma vakaları dahil. Yayın ve
     * yarışma hükmü veren görevler (editör, hakem, kurul oyu) kapsam dışıdır; editör ile hakem ayrılığı korunur.
     */
    public const SUPERADMIN_COVERS = ['superadmin', 'coordinator', 'ustad', 'data_officer', 'legal_officer', 'safeguarding_officer'];

    /** @param list<string> $roles @return list<string> verilmiş görevler ve süperadmin'in kapsadıkları */
    public static function effectiveRoles(array $roles): array
    {
        return in_array('superadmin', $roles, true) ? array_values(array_unique([...$roles, ...self::SUPERADMIN_COVERS])) : $roles;
    }

    public static function corners(): array
    {
        return array_keys(self::CORNER_GENRE);
    }

    public static function genreCorner(string $genre): ?string
    {
        $c = array_search($genre, self::CORNER_GENRE, true);

        return $c === false ? null : $c;
    }
}
