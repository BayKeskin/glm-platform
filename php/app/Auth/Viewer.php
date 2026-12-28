<?php

namespace App\Auth;

use App\Support\Taxonomy;

/**
 * Üst çubukta ve menüde görünen kullanıcı (contracts Viewer karşılığı).
 * displayName: 18 yaş üstünde "Ad SOYAD", 18 altında her zaman rumuz (değişmez kural 4).
 */
final class Viewer
{
    /** @param list<string> $roles @param list<string> $otherTitles */
    public function __construct(
        public readonly string $accountId,
        public readonly string $penName,
        public readonly string $displayName,
        public readonly string $title,
        public readonly array $otherTitles,
        public readonly bool $isMinor,
        public readonly string $uiLanguage,
        public readonly array $roles,
        public readonly bool $isProducer,
        public readonly bool $isGuardian,
        public readonly int $unreadNotifications,
    ) {}

    public function has(string ...$roles): bool
    {
        return (bool) array_intersect($roles, Taxonomy::effectiveRoles($this->roles));
    }
}
