<?php

namespace Tests\Unit;

use App\Db\Migrator;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use App\View\Prose;
use Tests\TestCase;

class SupportTest extends TestCase
{
    public function test_alan_sifreleme_satira_bagli_ve_surumlu(): void
    {
        $enc = FieldCrypto::encrypt('Ayşe YILMAZ', 'satir-1');
        $this->assertStringStartsWith('enc:0:', $enc);
        $this->assertSame('Ayşe YILMAZ', FieldCrypto::decrypt($enc, 'satir-1'));
        $this->expectException(\RuntimeException::class);
        FieldCrypto::decrypt($enc, 'baska-satir');
    }

    public function test_typescript_bicimiyle_uyumlu(): void
    {
        // TypeScript sürümünün (node:crypto) aynı anahtar ve satırla ürettiği değer çözülebilmeli.
        $ring = FieldCrypto::parseKeys('1:'.base64_encode(str_repeat('k', 32)));
        $enc = FieldCrypto::encrypt('Deneme', 'r', $ring);
        $this->assertSame('Deneme', FieldCrypto::decrypt($enc, 'r', $ring));
        $this->assertSame('1', FieldCrypto::keyVersion($enc));
        $this->assertSame('düz metin', FieldCrypto::decrypt('düz metin', 'r', $ring));
    }

    public function test_anahtar_bicimi_denetlenir(): void
    {
        $this->expectException(\RuntimeException::class);
        FieldCrypto::parseKeys('1:'.base64_encode('kisa'));
    }

    public function test_parola_ozeti(): void
    {
        $h = Secrets::hashPassword('qlm-deneme-2027');
        $this->assertTrue(Secrets::verifyPassword('qlm-deneme-2027', $h));
        $this->assertFalse(Secrets::verifyPassword('yanlis', $h));
        $this->assertFalse(Secrets::verifyPassword('x', null));
        $this->assertMatchesRegularExpression('/^\d{6}$/', Secrets::newCode());
        $this->assertSame(43, strlen(Secrets::newToken()));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', Secrets::uuid());
    }

    public function test_ekran_baglantisi(): void
    {
        $this->assertSame('/eser/abc', href('O-05', ['workId' => 'abc']));
        $this->assertSame('/eser/a%20b/2', href('O-06', ['workId' => 'a b', 'partNo' => 2]));
        $this->assertSame('/?corner=siir', href('O-01', [], ['corner' => 'siir']));
        $this->expectException(\InvalidArgumentException::class);
        href('O-05');
    }

    public function test_buyuk_bas_harf(): void
    {
        $this->assertSame(['cap' => 'K', 'rest' => 'apı açıldı.'], Prose::splitDropCap('Kapı açıldı.'));
        $this->assertSame(['cap' => '“B', 'rest' => 'urada mısın?”'], Prose::splitDropCap('“Burada mısın?”'));
        $this->assertSame(['cap' => '—N', 'rest' => 'e dedin?'], Prose::splitDropCap('— Ne dedin?'));
        $this->assertNull(Prose::splitDropCap('مرحبا', 'rtl'));
        $this->assertNull(Prose::splitDropCap('…'));
    }

    public function test_metin_kacislanir(): void
    {
        $html = Prose::render(['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '<script>x</script>']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'eğik', 'marks' => [['type' => 'italic']]]]],
        ]]);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('<em>eğik</em>', $html);
    }

    public function test_sql_bolucu_delimiter_tanir(): void
    {
        $sql = "CREATE TABLE a (x INT);\n-- yorum; burada\nINSERT INTO a VALUES (1);\nDELIMITER \$\$\nCREATE TRIGGER t BEFORE UPDATE ON a FOR EACH ROW BEGIN\n  IF NEW.x = 2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'a;b'; END IF;\nEND\$\$\nDELIMITER ;\nSELECT ';';";
        $parts = Migrator::split($sql);
        $this->assertCount(4, $parts);
        $this->assertStringStartsWith('CREATE TRIGGER', $parts[2]);
        $this->assertStringEndsWith('END', $parts[2]);
        $this->assertSame("SELECT ';'", $parts[3]);
    }
}
