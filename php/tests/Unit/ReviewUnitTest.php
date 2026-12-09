<?php

namespace Tests\Unit;

use App\Modules\Ai\Redact;
use App\Modules\Review\ScreeningAi;
use App\Modules\Review\Similarity;
use App\Support\Diff;
use Tests\TestCase;

/** similarity.test.ts, screening-ai.test.ts, contracts diff.test.ts ve ai redact.test.ts karşılıkları. */
class ReviewUnitTest extends TestCase
{
    private const A = 'Deniz bir söz verdi kıyıya, kıyı unutmadı. Sabaha kadar dalgalar kapıyı çaldı ve kimse açmadı.';

    // ---------------------------------------------------------------- benzerlik
    public function test_ayni_metin_1_oraninda_benzer(): void
    {
        $this->assertSame(1.0, (float) Similarity::of(self::A, self::A)['ratio']);
    }

    public function test_ilgisiz_metin_sifir(): void
    {
        $r = Similarity::of(self::A, 'Saatçi dükkânını açtı, camdaki tozu sildi ve ilk müşteriyi bekledi.');
        $this->assertSame(0.0, (float) $r['ratio']);
        $this->assertNull($r['run']);
    }

    public function test_kismi_alinti_yakalanir_ve_konum_bulunur(): void
    {
        $b = 'Bambaşka bir giriş. '.self::A.' Bambaşka bir son cümle burada biter.';
        $r = Similarity::of(self::A, $b);
        $this->assertGreaterThan(0.9, $r['ratio']);
        $this->assertSame(3, $r['otherStart']);
        $span = Similarity::wordSpan(self::A, $r['run']['start'] ?? 0, $r['run']['length'] ?? 1);
        $this->assertNotNull($span);
        $this->assertStringStartsWith('Deniz', mb_substr(self::A, $span['start'], $span['end'] - $span['start']));
    }

    public function test_buyuk_kucuk_harf_ve_noktalama_onemsiz(): void
    {
        $this->assertSame(1.0, (float) Similarity::of('A b c d e f g.', 'a, B C D E F G!')['ratio']);
    }

    // ---------------------------------------------------------------- tarama yanıtı
    public function test_model_yaniti_kod_citiyle_gelse_de_ayristirilir(): void
    {
        $r = ScreeningAi::parse("```json\n{\"flag\":\"yellow\",\"note\":\"Küçük bir sorun.\",\"findings\":[{\"category\":\"insult\",\"severity\":\"low\",\"excerpt\":\"aptal\",\"explanation\":\"Hakaret.\"}],\"ai_likelihood\":0.2}\n```");
        $this->assertSame('yellow', $r['flag'] ?? null);
        $this->assertSame('insult', $r['findings'][0]['category'] ?? null);
    }

    public function test_gecersiz_yanit_null_doner(): void
    {
        $this->assertNull(ScreeningAi::parse('olmaz'));
        $this->assertNull(ScreeningAi::parse('{"flag":"mavi"}'));
        // intihal bulgusunu model üretemez: benzerlik belirli hesaplanır
        $this->assertNull(ScreeningAi::parse('{"flag":"red","findings":[{"category":"plagiarism","severity":"high","excerpt":"x","explanation":"y"}]}'));
    }

    public function test_alinti_konumu_ve_agir_isaret(): void
    {
        $this->assertSame(['start' => 4, 'end' => 7], ScreeningAi::locate('bir iki üç', 'iki'));
        $this->assertNull(ScreeningAi::locate('bir iki üç', 'dört'));
        // Konum karakter (kod noktası) cinsindendir.
        $this->assertSame(['start' => 8, 'end' => 10], ScreeningAi::locate('bir iki üç', 'üç'));
        $this->assertSame('red', ScreeningAi::worst('yellow', 'red'));
        $this->assertSame('unscanned', ScreeningAi::worst('green', 'unscanned'));
    }

    // ---------------------------------------------------------------- fark
    public function test_ayni_metinde_fark_yoktur(): void
    {
        $ops = Diff::words('Bir gün deniz çekildi.', 'Bir gün deniz çekildi.');
        $this->assertSame([['t' => 'same', 'text' => 'Bir gün deniz çekildi.']], $ops);
        $this->assertSame(0.0, (float) Diff::stats($ops)['ratio']);
    }

    public function test_tek_sozcuk_degisimi_silinen_ve_eklenen_olarak_gorunur(): void
    {
        $ops = Diff::words('Bir gün deniz çekilmiş.', 'Bir gün deniz çekildi.');
        $this->assertSame([['t' => 'del', 'text' => 'çekilmiş.'], ['t' => 'add', 'text' => 'çekildi.']],
            array_values(array_filter($ops, fn ($o) => $o['t'] !== 'same')));
        $s = Diff::stats($ops);
        $this->assertSame(1, $s['changed']);
        $this->assertSame(0.25, (float) $s['ratio']);
    }

    public function test_fark_yeniden_birlestirilince_iki_metni_de_verir(): void
    {
        $a = 'kıyı unutmadı ama deniz unuttu sanırım';
        $b = 'kıyı hiç unutmadı ama deniz unuttu';
        $ops = Diff::words($a, $b);
        $join = fn ($skip) => implode('', array_map(fn ($o) => $o['text'], array_filter($ops, fn ($o) => $o['t'] !== $skip)));
        $this->assertSame($b, $join('del'));
        $this->assertSame($a, $join('add'));
    }

    public function test_bos_eski_metinde_oran_1_olur(): void
    {
        $this->assertSame(1.0, (float) Diff::stats(Diff::words('', 'yeni metin'))['ratio']);
    }

    // ---------------------------------------------------------------- kişisel veri ayıklama
    public function test_e_posta_telefon_kimlik_no_iban_ve_baglanti_ayiklanir(): void
    {
        $r = Redact::personal('Bana ali@ornek.com ya da 0532 123 45 67 ile ulaş. TC 12345678901, TR33 0006 1005 1978 6457 8413 26. https://x.com/a');
        $this->assertSame(5, $r['redacted']);
        $this->assertDoesNotMatchRegularExpression('/ornek\.com|0532|12345678901|0006|https/', $r['text']);
        $this->assertStringContainsString('[e-posta]', $r['text']);
        $this->assertStringContainsString('[telefon]', $r['text']);
    }

    public function test_siradan_metne_dokunulmaz(): void
    {
        $t = 'Deniz bir söz verdi kıyıya, kıyı unutmadı. 1927 yazıydı.';
        $this->assertSame(['text' => $t, 'redacted' => 0], Redact::personal($t));
    }
}
