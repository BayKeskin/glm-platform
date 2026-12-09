<?php

namespace Tests;

use App\Support\Clock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Clock::freeze(null);
        Clock::real(false);
    }

    /** Geliştirme oturumuyla (rumuz) istek: $this->as('serpil')->get(...) */
    protected function as(string $penName): static
    {
        return $this->withUnencryptedCookie('qlm_dev', $penName);
    }

    /** Hesabın kimliği (rumuzdan). */
    protected function accountId(string $penName): string
    {
        return (string) DB::table('profiles')->where('pen_name', $penName)->value('account_id');
    }
}
