<?php

namespace App\Modules\Review;

/** Ön tarama istemi ve yanıt ayrıştırma (screening-ai.ts). Model karar vermez; işaret ve kısa not üretir. */
final class ScreeningAi
{
    public const PROMPT_VERSION = 'screen-1';

    public const SYSTEM = 'Sen bir edebiyat platformunun yayın ön tarama yardımcısısın. Gönderilen bölüm metnini incele ve YALNIZCA aşağıdaki JSON\'u döndür, başka metin yazma.
Karar verme; yalnızca editör için işaret ve kısa not üret. Kişisel veriler [e-posta], [telefon] gibi yer tutucularla ayıklanmıştır.
Bakılacaklar: müstehcenlik (obscenity), şiddet (violence), hakaret (insult), nefret söylemi (hate), kişisel bilgi (personal_data), ayet ve hadis alıntısı (scripture), düzeye uygunluk (level_fit), metnin dili beyan edilen dilden farklı mı (language), yapay zekâ ile üretilmiş olma ihtimali (ai_generated; yalnızca ihtimal), koruma işaretleri: istismar, kendine zarar, zorbalık, aldatma (safeguarding).
Biçim:
{"flag":"green"|"yellow"|"red","note":"editör için en çok iki cümle","findings":[{"category":"...","severity":"info"|"low"|"medium"|"high","excerpt":"metinden birebir kısa alıntı","explanation":"bir cümle","concern":"abuse"|"self_harm"|"bullying"|"grooming"|"other"}],"ai_likelihood":0..1,"suggested_level":"primary"|"middle"|"high"|"adult"|null,"language_ok":true|false}
"concern" yalnızca safeguarding bulgusunda yazılır. Emin değilsen bulguyu "low" önemle yaz; sorun yoksa findings boş ve flag "green" olsun.';

    public const CATEGORIES = ['obscenity', 'violence', 'insult', 'hate', 'personal_data', 'scripture', 'level_fit', 'language',
        'ai_generated', 'safeguarding'];

    private const SEVERITIES = ['info', 'low', 'medium', 'high'];

    private const CONCERNS = ['abuse', 'self_harm', 'bullying', 'grooming', 'other'];

    private const LEVELS = ['primary', 'middle', 'high', 'university', 'adult'];

    /** Model yanıtından JSON'u çıkarır ve şemaya göre denetler; geçersizse null (çağıran "taranmadı"ya düşer). */
    public static function parse(string $text): ?array
    {
        $a = strpos($text, '{');
        $b = strrpos($text, '}');
        if ($a === false || $b === false || $b <= $a) {
            return null;
        }
        $j = json_decode(substr($text, $a, $b - $a + 1), true);
        if (! is_array($j) || ! in_array($j['flag'] ?? null, ['green', 'yellow', 'red'], true)) {
            return null;
        }
        $note = $j['note'] ?? null;
        if ($note !== null && (! is_string($note) || mb_strlen($note) > 1000)) {
            return null;
        }
        $findings = $j['findings'] ?? [];
        if (! is_array($findings) || ! array_is_list($findings) || count($findings) > 40) {
            return null;
        }
        $out = [];
        foreach ($findings as $f) {
            if (! is_array($f) || ! in_array($f['category'] ?? null, self::CATEGORIES, true)
                || ! in_array($f['severity'] ?? null, self::SEVERITIES, true)
                || ! is_string($f['excerpt'] ?? null) || mb_strlen($f['excerpt']) > 600
                || ! is_string($f['explanation'] ?? null) || mb_strlen($f['explanation']) > 600
                || (isset($f['concern']) && ! in_array($f['concern'], self::CONCERNS, true))) {
                return null;
            }
            $out[] = ['category' => $f['category'], 'severity' => $f['severity'], 'excerpt' => $f['excerpt'],
                'explanation' => $f['explanation'], 'concern' => $f['concern'] ?? null];
        }
        $lk = $j['ai_likelihood'] ?? null;
        if ($lk !== null && (! is_int($lk) && ! is_float($lk) || $lk < 0 || $lk > 1)) {
            return null;
        }
        $lv = $j['suggested_level'] ?? null;
        if ($lv !== null && ! in_array($lv, self::LEVELS, true)) {
            return null;
        }
        if (isset($j['language_ok']) && ! is_bool($j['language_ok'])) {
            return null;
        }

        return ['flag' => $j['flag'], 'note' => $note, 'findings' => $out, 'ai_likelihood' => $lk === null ? null : (float) $lk,
            'suggested_level' => $lv, 'language_ok' => $j['language_ok'] ?? null];
    }

    /** Alıntının düz metindeki konumu (karakter); bulunamazsa null. */
    public static function locate(string $text, string $excerpt): ?array
    {
        $e = trim($excerpt);
        if ($e === '' || ($i = mb_strpos($text, $e)) === false) {
            return null;
        }

        return ['start' => $i, 'end' => $i + mb_strlen($e)];
    }

    /** İki işaretten ağır olanı. */
    public static function worst(string $a, string $b): string
    {
        $rank = ['green' => 0, 'unscanned' => 1, 'yellow' => 2, 'red' => 3];

        return $rank[$a] >= $rank[$b] ? $a : $b;
    }
}
