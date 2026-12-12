<?php

namespace App\Support;

/**
 * Editörün düz metin biçimi ↔ yapılandırılmış belge (contracts/studio/text.ts karşılığı). Yazar düz yazı alanına yazar:
 *  - boş satır paragrafı (şiirde kıtayı) ayırır;
 *  - tek başına `***` satırı sahne geçişidir;
 *  - `## ` ile başlayan satır ara başlıktır;
 *  - `*söz*` italik, `**söz**` kalın, `***söz***` kalın italiktir;
 *  - `{{alıntı:<kaynak-kimliği>|<künye>|<metin>}}` ayet ya da hadis bloğudur (kimlik boşsa elle kaynak).
 * Aynı çevirici istemcide (editor.js sayaç) ve sunucuda (kayıt, gönderim) aynı sonucu verir.
 */
final class DocText
{
    private const SCENE = '/^(\*\s?\*\s?\*|\*{3,})$/u';

    private const CITE = '/^\{\{alıntı:([^|}]*)\|([^|}]*)\|([\s\S]*)\}\}$/u';

    /** `***söz***` kalın italik, `**söz**` kalın, `*söz*` italik. */
    private const MARKS = '/\*\*\*([^*\n]+)\*\*\*|\*\*([^*\n]+)\*\*|\*([^*\n]+)\*/u';

    private static function inline(string $line): array
    {
        $out = [];
        $last = 0;
        preg_match_all(self::MARKS, $line, $m, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($m[0] as $i => [$whole, $at]) {
            if ($at > $last) {
                $out[] = ['type' => 'text', 'text' => substr($line, $last, $at - $last)];
            }
            [$text, $marks] = match (true) {
                $m[1][$i][0] !== null => [$m[1][$i][0], [['type' => 'bold'], ['type' => 'italic']]],
                $m[2][$i][0] !== null => [$m[2][$i][0], [['type' => 'bold']]],
                default => [$m[3][$i][0], [['type' => 'italic']]],
            };
            $out[] = ['type' => 'text', 'text' => $text, 'marks' => $marks];
            $last = $at + strlen($whole);
        }
        if ($last < strlen($line)) {
            $out[] = ['type' => 'text', 'text' => substr($line, $last)];
        }

        return $out;
    }

    /** @return array{type:string, content:array} */
    public static function toDoc(string $text, string $mode = 'prose'): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $blocks = array_values(array_filter(
            array_map(fn ($b) => preg_replace('/^\n+|\n+$/', '', $b), preg_split('/\n[ \t]*\n+/', $text)),
            fn ($b) => trim($b) !== ''
        ));
        $content = [];
        foreach ($blocks as $raw) {
            $b = trim($raw);
            if ($mode === 'poetry') {
                $content[] = ['type' => 'verse', 'lines' => array_values(array_filter(
                    array_map('rtrim', explode("\n", $raw)), fn ($l) => trim($l) !== ''))];

                continue;
            }
            if (preg_match(self::CITE, $b, $c)) {
                $content[] = ['type' => 'scripture', 'sourceId' => trim($c[1]) ?: null, 'ref' => trim($c[2]), 'meaning' => trim($c[3])];
            } elseif (preg_match(self::SCENE, $b)) {
                $content[] = ['type' => 'scene_break'];
            } elseif (str_starts_with($b, '## ')) {
                $content[] = ['type' => 'heading', 'content' => self::inline(substr($b, 3))];
            } else {
                $content[] = ['type' => 'paragraph', 'content' => self::inline(preg_replace('/\s*\n\s*/', ' ', $b))];
            }
        }

        return ['type' => 'doc', 'content' => $content];
    }

    private static function flat(?array $nodes): string
    {
        return implode('', array_map(function ($n) {
            $m = collect($n['marks'] ?? []);
            $stars = ($m->contains('type', 'bold') ? 2 : 0) + ($m->contains('type', 'italic') ? 1 : 0);

            return $stars ? str_repeat('*', $stars).$n['text'].str_repeat('*', $stars) : $n['text'];
        }, $nodes ?? []));
    }

    public static function toText(?array $doc): string
    {
        return implode("\n\n", array_map(fn ($b) => match ($b['type'] ?? '') {
            'paragraph' => self::flat($b['content'] ?? []),
            'heading' => '## '.self::flat($b['content'] ?? []),
            'scene_break' => '***',
            'verse' => implode("\n", $b['lines'] ?? []),
            'scripture' => '{{alıntı:'.($b['sourceId'] ?? '').'|'.($b['ref'] ?? '').'|'.($b['meaning'] ?? '').'}}',
            default => '',
        }, $doc['content'] ?? []));
    }

    public static function blockText(array $b): string
    {
        return match ($b['type'] ?? '') {
            'paragraph', 'heading' => implode('', array_column($b['content'] ?? [], 'text')),
            'verse' => implode("\n", $b['lines'] ?? []),
            'scripture' => (string) ($b['meaning'] ?? ''),
            default => '',
        };
    }

    /** Düz metin (arama, tarama, denetim): bloklar iki satır sonuyla ayrılır. */
    public static function plain(?array $doc): string
    {
        return implode("\n\n", array_filter(array_map([self::class, 'blockText'], $doc['content'] ?? []), fn ($t) => $t !== ''));
    }

    public static function countWords(string $text): int
    {
        $t = trim($text);

        return $t === '' ? 0 : count(preg_split('/\s+/u', $t, -1, PREG_SPLIT_NO_EMPTY));
    }

    public static function words(?array $doc): int
    {
        return self::countWords(self::plain($doc));
    }

    /** Şiirde boş olmayan dize sayısı. */
    public static function lines(?array $doc): int
    {
        return array_sum(array_map(fn ($b) => ($b['type'] ?? '') === 'verse' ? count($b['lines'] ?? []) : 0, $doc['content'] ?? []));
    }

    /** İçerik özeti: aynı metni yeniden göndermeyi tanımak için (TS hashDoc ile aynı girdi: JSON). */
    public static function hash(array $doc): string
    {
        return hash('sha256', json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
