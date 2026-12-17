<?php

namespace Tests\Feature\Review;

use App\Modules\Review\RankReviewService;
use App\Support\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Yıllık kademe değerlendirmesi: dinlenme, bir yıl sonra düşüş, dinlenmeden çıkış, otomatik usta. */
class RankReviewTest extends TestCase
{
    private string $acc;

    protected function setUp(): void
    {
        parent::setUp();
        Clock::freeze(new DateTimeImmutable('2027-03-12T10:00:00+03:00'));
        $this->acc = $this->accountId('zeynep');
        DB::table('account_crafts')->where('account_id', $this->acc)->where('craft_code', 'writer')->delete();
        DB::table('account_crafts')->insert(['account_id' => $this->acc, 'craft_code' => 'writer', 'rank' => 'producer']);
    }

    private function row(): object
    {
        return DB::table('account_crafts')->where('account_id', $this->acc)->where('craft_code', 'writer')->first();
    }

    public function test_olcut_tutmazsa_dinlenmeye_alinir_bir_yil_sonra_kademe_duser(): void
    {
        $r = app(RankReviewService::class)->run();
        $this->assertGreaterThanOrEqual(1, $r['rested']);
        $this->assertNotNull($this->row()->resting_since);
        $this->assertSame('producer', $this->row()->rank);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'rank.rest')->where('subject_id', $this->acc)->count());

        DB::table('account_crafts')->where('account_id', $this->acc)->where('craft_code', 'writer')
            ->update(['resting_since' => Clock::db(Clock::now()->modify('-13 months'))]);
        app(RankReviewService::class)->run();
        $this->assertSame('candidate', $this->row()->rank);
        $this->assertNull($this->row()->resting_since);
    }

    public function test_olcut_tutunca_dinlenmeden_cikar_ve_usta_olur(): void
    {
        DB::table('account_crafts')->where('account_id', $this->acc)->where('craft_code', 'writer')->update(['resting_since' => Clock::db()]);
        config(['qlm.rank_review' => ['min_votes' => 0, 'min_avg' => 0, 'master_works' => 0, 'master_avg' => 0]]);
        $r = app(RankReviewService::class)->run();
        $this->assertGreaterThanOrEqual(1, $r['cleared']);
        $this->assertGreaterThanOrEqual(1, $r['promoted']);
        $this->assertSame('master', $this->row()->rank);
        $this->assertNull($this->row()->resting_since);
    }
}
