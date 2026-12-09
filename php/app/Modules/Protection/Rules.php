<?php

namespace App\Modules\Protection;

/**
 * Koruma ve kayıt süreleri (F6, F7). Sezon kuralı olmayan, platform genelindeki değerlerdir;
 * sayı değişirse yalnızca burası değişir. (Yaş eşikleri `regions`, sezon süreleri `seasons.rules`'tadır.)
 */
final class Rules
{
    /** Acil koruma vakası bu sürede üstlenilmezse yedek sorumluya ve koordinatöre yükseltilir (F6). */
    public const ESCALATION_MINUTES = 60;

    /** Veri talebinin son tarihine bu kadar gün kalınca uyarı verilir (F7). */
    public const DATA_WARN_DAYS = 5;

    /** Denetim kaydı sayfa boyutu ve dışa aktarma tavanı. */
    public const AUDIT_PAGE_SIZE = 50;

    public const AUDIT_EXPORT_MAX = 10000;
}
