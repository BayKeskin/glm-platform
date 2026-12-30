<?php

namespace Tests\Feature\Admin;

/** Yönetim ekranlarının düzeni: kart yalnızca okunur, düzenleme ve onay pencerededir; hatalı gönderim aynı pencereyi açar. */
class AdminWindowTest extends AdminCase
{
    private string $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = $this->account('super');
        $this->give($this->super, 'superadmin');
    }

    /** Sayfanın pencereler dışında kalan bölümü. */
    private function outside(string $html): string
    {
        return (string) preg_replace('#<dialog\b.*?</dialog>#s', '', $html);
    }

    private function dialog(string $html, string $id): string
    {
        $this->assertSame(1, preg_match('#<dialog id="'.preg_quote($id, '#').'".*?</dialog>#s', $html, $m), $id);

        return $m[0];
    }

    public function test_yonetim_sayfalarinda_gonderim_formu_yalniz_pencerede_durur(): void
    {
        $pen = $this->pen($this->super);
        $urls = array_map(fn ($c) => href($c), ['K-02', 'K-03', 'K-04', 'K-06', 'K-09', 'K-13', 'K-14', 'K-17', 'K-18', 'K-19', 'K-20', 'K-21', 'K-22']);
        $urls[] = href('K-22', [], ['kisi' => $this->account('okur')]);
        foreach ($urls as $u) {
            $html = $this->as($pen)->get($u)->assertOk()->getContent();
            $main = preg_match('#<main\b.*</main>#s', $html, $m) ? $this->outside($m[0]) : '';
            $this->assertNotSame('', $main, $u);
            preg_match_all('#<form\b[^>]*method="post".*?</form>#si', $main, $forms);
            foreach ($forms[0] as $f) {
                // Tek düğmelik işlemler (x-act) kalabilir; doldurulacak alan yalnızca pencerede sorulur.
                $this->assertDoesNotMatchRegularExpression('#<(select|textarea|input(?![^>]*type="hidden"))\b#', $f, $u);
            }
            // Açan her düğmenin penceresi sayfadadır.
            preg_match_all('#data-window="([^"]+)"#', $html, $w);
            foreach ($w[1] as $id) {
                $this->dialog($html, $id);
            }
        }
    }

    public function test_hatali_gonderim_ayni_pencereyi_yazilanlarla_acar(): void
    {
        $pen = $this->pen($this->super);
        $url = href('K-22', [], ['kisi' => $id = $this->account('okur')]);
        $this->assertStringNotContainsString('data-open', $this->as($pen)->get($url)->getContent());
        $html = $this->as($pen)->from($url)->followingRedirects()->post(href('K-22').'/kaydet', ['_window' => 'w-edit', '_form' => 'edit', 'accountId' => $id,
            'penName' => 'yeni_yazilan', 'email' => 'bozuk@', 'birthDate' => '1984-02-03', 'reason' => 'Deneme gerekçe'])->getContent();
        $edit = $this->dialog($html, 'w-edit');
        $this->assertStringContainsString('data-open', $edit);
        $this->assertStringContainsString('value="yeni_yazilan"', $edit);
        $this->assertStringContainsString('aria-invalid', $edit);
        foreach (['w-suspend', 'w-delete', 'w-grant'] as $other) {
            $d = $this->dialog($html, $other);
            $this->assertStringNotContainsString('data-open', $d);
            $this->assertStringNotContainsString('aria-invalid', $d);
        }
        $this->assertStringNotContainsString('yeni_yazilan', $this->outside($html));
    }

    public function test_arayuz_metinleri_gecerli_icu_bicimindedir(): void
    {
        $bad = [];
        $walk = function (array $a, string $p) use (&$walk, &$bad): void {
            foreach ($a as $k => $v) {
                if (is_array($v)) {
                    $walk($v, $p.$k.'.');
                } elseif (is_string($v) && str_contains($v, '{') && (! ($f = \MessageFormatter::create('tr', $v)) || $f->format([]) === false)) {
                    $bad[] = $p.$k;
                }
            }
        };
        $walk(json_decode((string) file_get_contents(resource_path('messages/tr.json')), true), '');
        $this->assertSame([], $bad);
    }
}
