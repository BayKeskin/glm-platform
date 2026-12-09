<?php

// public/css/tokens.css üretir. Tasarım belirteçlerinin tek kaynağı resources/tokens.json'dur (eski packages/tokens).
// Kullanım: php scripts/tokens.php   CI üretilen dosyanın depodakiyle aynı olduğunu denetler.

$root = dirname(__DIR__);
$t = json_decode((string) file_get_contents($root.'/resources/tokens.json'), true, 512, JSON_THROW_ON_ERROR);
$kebab = fn (string $s) => preg_replace_callback('/[A-Z]/', fn ($m) => '-'.strtolower($m[0]), $s);
$theme = fn (array $c) => implode("\n", array_map(fn ($k, $v) => "  --c-{$kebab($k)}: {$v};", array_keys($c), $c));

$l = [];
$l[] = '/* Üretilmiş dosya (scripts/tokens.php): resources/tokens.json değiştirilir. */';
$l[] = ':root {';
$l[] = $theme($t['color']['light']);
foreach ($t['color']['status'] as $k => $v) {
    $l[] = "  --c-{$k}: {$v};";
}
foreach ($t['font'] as $k => $v) {
    $l[] = "  --font-{$k}: {$v};";
}
foreach ($t['space'] as $k => $v) {
    $l[] = "  --s-{$k}: {$v}px;";
}
foreach ($t['type'] as $k => $v) {
    $l[] = "  --t-{$kebab($k)}-size: {$v['size']}px;";
    $l[] = "  --t-{$kebab($k)}-line: {$v['line']}px;";
}
foreach ($t['layout'] as $k => $v) {
    $l[] = "  --l-{$kebab($k)}: ".($k === 'readingMeasureCh' ? "{$v}ch" : "{$v}px").';';
}
foreach ($t['motion'] as $k => $v) {
    $l[] = "  --m-{$k}: {$v}ms;";
}
$l[] = "  --shadow-floating: {$t['floatingShadow']};";
$l[] = '}';
$l[] = "[data-theme='dark'] {\n".$theme($t['color']['dark'])."\n}";
$l[] = "[data-theme='sepia'] {\n".$theme($t['color']['sepia'])."\n}";
$l[] = '@media (prefers-color-scheme: dark) {';
$l[] = "  :root:not([data-theme]) {\n".preg_replace('/^/m', '  ', $theme($t['color']['dark']))."\n  }";
$l[] = '}';
$l[] = "@media (max-width: 640px) {\n  :root {";
foreach ($t['type'] as $k => $v) {
    if (isset($v['mobileSize'])) {
        $l[] = "    --t-{$kebab($k)}-size: {$v['mobileSize']}px;";
        $l[] = "    --t-{$kebab($k)}-line: {$v['mobileLine']}px;";
    }
}
$l[] = "  }\n}";
$l[] = "@media (prefers-reduced-motion: reduce) {\n  :root { --m-fast: 0ms; --m-base: 0ms; }\n}";
file_put_contents($root.'/public/css/tokens.css', implode("\n", $l)."\n");
