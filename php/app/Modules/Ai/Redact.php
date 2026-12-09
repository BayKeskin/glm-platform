<?php

namespace App\Modules\Ai;

/**
 * Kişisel veri ayıklama (redact.ts). Yapay zekâ geçidine giden her metin önce buradan geçer (değişmez kural 5).
 * Yer tutucular ayıklanan türü söyler; metin ai_calls'a yazılmaz, yalnızca özeti.
 */
final class Redact
{
    private const RULES = [
        ['/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u', '[e-posta]'],
        ['/\bhttps?:\/\/[^\s)]+|\bwww\.[^\s)]+/iu', '[bağlantı]'],
        ['/\bTR\d{2}(?:\s?\d{4}){5}\s?\d{2}\b/iu', '[iban]'],
        // Telefon: +90 5xx xxx xx xx, 05xx…, 0 212 …
        ['/(?:\+?90[\s-]?|\b0[\s-]?)\(?\d{3}\)?[\s-]?\d{3}[\s-]?\d{2}[\s-]?\d{2}\b/u', '[telefon]'],
        // T.C. kimlik no: 11 hane, ilk hane 0 değil
        ['/\b[1-9]\d{10}\b/u', '[kimlik-no]'],
    ];

    /** @return array{text:string, redacted:int} */
    public static function personal(string $text): array
    {
        $n = 0;
        foreach (self::RULES as [$re, $label]) {
            $text = preg_replace($re, $label, $text, -1, $c) ?? $text;
            $n += $c;
        }

        return ['text' => $text, 'redacted' => $n];
    }
}
