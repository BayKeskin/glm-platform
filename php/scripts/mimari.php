<?php

/*
 * Mimari sınaması (CI): değişmez kural 2.
 * - Okur tarafı (app/Modules/Reader, app/Http/Controllers/Reader) yalnızca reader_* görünümlerini sorgular;
 *   works, work_parts, part_revisions tablolarını adıyla anamaz.
 * - Hakem tarafı (app/Modules/Judging/Judge*) yalnızca judge_* görünümlerini kullanır.
 * - Sınıf adı "ad-" ile başlamaz: reklam engelleyiciler (EasyList: .ad-item, .ad-row, .ad-scroll …) bu öğeleri
 *   gizler. Yönetim paneli öneki "yn-"dir (2026-12-11: canlıda K-07 tabloları ve K-21 listesi görünmedi).
 */
$root = dirname(__DIR__);
$rules = [
    ['dirs' => ['app/Modules/Reader', 'app/Http/Controllers/Reader'], 'forbid' => ['works', 'work_parts', 'part_revisions']],
    ['dirs' => ['app/Modules/Judging/JudgeService', 'app/Http/Controllers/Judge'], 'forbid' => ['works', 'work_parts', 'part_revisions', 'profiles', 'accounts']],
];
$bad = [];
foreach ($rules as $rule) {
    foreach ($rule['dirs'] as $d) {
        $path = "$root/$d";
        $files = is_dir($path) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)) : (is_file("$path.php") ? [new SplFileInfo("$path.php")] : []);
        foreach ($files as $f) {
            if ($f->getExtension() !== 'php') {
                continue;
            }
            $src = file_get_contents($f->getPathname());
            foreach ($rule['forbid'] as $t) {
                if (preg_match("/(['\"`])\\s*{$t}\\s*(\\.|\\1|\\s+as\\s)/i", $src) || preg_match("/\\b(from|join)\\s+`?{$t}`?\\b/i", $src)) {
                    $bad[] = substr($f->getPathname(), strlen($root) + 1).": '{$t}' tablosu okur/hakem kodunda kullanılamaz";
                }
            }
        }
    }
}
foreach (['resources/views', 'public/css', 'public/js'] as $d) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$d")) as $f) {
        if ($f->isFile() && preg_match('/\b(?:class(?:Name)?\s*=\s*["\'][^"\']*|\.)\bad-[a-z0-9]/i', (string) file_get_contents($f->getPathname()))) {
            $bad[] = substr($f->getPathname(), strlen($root) + 1).': "ad-" önekli sınıf reklam engelleyicide gizlenir; "yn-" kullanın';
        }
    }
}
if ($bad) {
    fwrite(STDERR, implode("\n", $bad)."\n");
    exit(1);
}
echo "mimari: tamam\n";
