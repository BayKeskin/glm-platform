<?php

namespace App\View;

/**
 * Yapılandırılmış belgeyi (doc JSON) okur görünümünde dizer: paragraf, ara başlık, sahne geçişi, şiir kıtası,
 * ayet ve hadis bloğu. Bütün metin kaçışlanır; yalnızca bu sınıfın ürettiği etiketler HTML'dir.
 */
final class Prose
{
    private const OPENING = '/^[“„«‘"\'—–-]+\s?/u';

    /** @param array|string|null $doc */
    public static function render($doc, bool $dropCap = true, string $dir = 'ltr'): string
    {
        if (is_string($doc)) {
            $doc = json_decode($doc, true);
        }
        $blocks = is_array($doc) ? ($doc['content'] ?? []) : [];
        $out = '<div class="q-prose" dir="'.($dir === 'rtl' ? 'rtl' : 'ltr').'">';
        $first = false;
        foreach ($blocks as $b) {
            $type = $b['type'] ?? '';
            if ($type === 'scene_break') {
                $out .= '<div class="q-scene-break" aria-hidden="true">***</div>';
            } elseif ($type === 'paragraph') {
                $text = self::blockText($b);
                if ($dropCap && ! $first && trim($text) !== '') {
                    $first = true;
                    $out .= self::dropCapParagraph($text, $dir);
                } else {
                    $out .= '<p>'.self::inline($b['content'] ?? []).'</p>';
                }
            } elseif ($type === 'heading') {
                $out .= '<h3 class="q-prose-heading">'.self::inline($b['content'] ?? []).'</h3>';
            } elseif ($type === 'verse') {
                $out .= '<div class="q-verse">';
                foreach ($b['lines'] ?? [] as $line) {
                    $out .= '<div>'.e($line).'</div>';
                }
                $out .= '</div>';
            } elseif ($type === 'scripture') {
                $out .= '<blockquote class="q-scripture">';
                if (! empty($b['arabic'])) {
                    $out .= '<p class="q-arabic" dir="rtl" lang="ar">'.e($b['arabic']).'</p>';
                }
                $out .= '<p>'.e($b['meaning'] ?? '').'</p><footer class="q-scripture-ref">'.e($b['ref'] ?? '').'</footer></blockquote>';
            }
        }

        return $out.'</div>';
    }

    public static function dropCapParagraph(string $text, string $dir = 'ltr'): string
    {
        $d = self::splitDropCap($text, $dir);
        if (! $d) {
            return '<p>'.e($text).'</p>';
        }

        return '<p><span class="q-dropcap" aria-hidden="true">'.e($d['cap']).'</span><span class="sr-only">'.e($d['cap']).'</span>'.e($d['rest']).'</p>';
    }

    /**
     * Büyük baş harf için ilk paragrafı böler. Diyalogla başlayan paragrafta açılış işareti büyük harfle
     * aynı blokta dizilir. Sağdan sola yazılarda büyük baş harf uygulanmaz.
     *
     * @return array{cap:string, rest:string}|null
     */
    public static function splitDropCap(string $text, string $dir = 'ltr'): ?array
    {
        $t = ltrim($text);
        if ($t === '' || $dir === 'rtl') {
            return null;
        }
        $lead = '';
        $after = $t;
        if (preg_match(self::OPENING, $t, $m)) {
            $lead = rtrim($m[0]);
            $after = substr($t, strlen($m[0]));
        }
        $first = mb_substr($after, 0, 1);
        if ($first === '' || ! preg_match('/[\p{L}\p{N}]/u', $first)) {
            return null;
        }

        return ['cap' => $lead.$first, 'rest' => mb_substr($after, 1)];
    }

    public static function blockText(array $b): string
    {
        return match ($b['type'] ?? '') {
            'paragraph', 'heading' => implode('', array_map(fn ($t) => $t['text'] ?? '', $b['content'] ?? [])),
            'verse' => implode("\n", $b['lines'] ?? []),
            'scripture' => (string) ($b['meaning'] ?? ''),
            default => '',
        };
    }

    /** İlk dolu paragrafın metni (kapak, önizleme). */
    public static function firstParagraph($doc): string
    {
        if (is_string($doc)) {
            $doc = json_decode($doc, true);
        }
        foreach (($doc['content'] ?? []) as $b) {
            if (($b['type'] ?? '') === 'paragraph' && trim(self::blockText($b)) !== '') {
                return self::blockText($b);
            }
        }

        return '';
    }

    private static function inline(array $nodes): string
    {
        $out = '';
        foreach ($nodes as $n) {
            $types = array_column($n['marks'] ?? [], 'type');
            $t = e($n['text'] ?? '');
            $t = in_array('italic', $types, true) ? '<em>'.$t.'</em>' : $t;
            $out .= in_array('bold', $types, true) ? '<strong>'.$t.'</strong>' : $t;
        }

        return $out;
    }
}
