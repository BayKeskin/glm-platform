<?php

namespace Tests\Feature;

use App\Support\Gap;
use App\Support\Msg;
use Tests\TestCase;

/** Eksik kataloğu: her eksiğin ekranı tanımlı, nasıl cümlesi ve bağlantı adı yazılmış; yetkisize kimin yapacağı söylenir. */
class GapCatalogTest extends TestCase
{
    public function test_katalogdaki_her_eksigin_ekrani_ve_metinleri_vardir(): void
    {
        foreach (Gap::CATALOG as $key => [$screen, $roles]) {
            $this->assertNotNull(config("screens.{$screen}"), $key);
            $this->assertTrue(Msg::has('gap.how.'.$key), $key);
            $this->assertTrue(Msg::has('gap.action.'.$key), $key);
            foreach ($roles as $r) {
                $this->assertTrue(Msg::has('api.roles.'.$r), $key.' '.$r);
            }
        }
    }

    public function test_oturumsuz_bakana_baglanti_verilmez_kimin_yapacagi_yazar(): void
    {
        $f = Gap::fix('legal_publish');
        $this->assertNull($f['href']);
        $this->assertSame(t('gap.who', ['roles' => mb_strtolower(t('api.roles.legal_officer'))]), $f['who']);
        $this->assertSame(t('gap.how.legal_publish'), $f['how']);
    }

    public function test_yetkiliye_ilgili_ekrana_baglanti_verilir(): void
    {
        $f = Gap::fix('dates_missing', [], ['sezon' => 'x'], true);
        $this->assertSame(href('K-02', [], ['sezon' => 'x']).'#donem', $f['href']);
        $this->assertSame(t('gap.action.dates_missing'), $f['action']);
        $this->assertNull($f['who']);
    }
}
