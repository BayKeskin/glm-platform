<?php

namespace Tests\Feature\Admin;

use App\Support\ApiError;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Yönetim, liste ve koruma sınamalarının ortak yardımcıları. Her sınama işlem içinde koşar, sonunda geri alınır. */
abstract class AdminCase extends TestCase
{
    protected const PASSWORD = 'uzun-bir-sifre-123';

    protected static int $counter = 0;

    protected static ?string $hash = null;

    protected function account(string $pen, string $birth = '1985-01-01', string $status = 'active'): string
    {
        self::$hash ??= Secrets::hashPassword(self::PASSWORD);
        $id = Secrets::uuid();
        $n = ++self::$counter;
        DB::table('accounts')->insert(['id' => $id, 'email' => "{$pen}-{$n}@ornek.qlm", 'status' => $status, 'birth_date' => $birth,
            'region_code' => 'TR', 'ui_language' => 'tr', 'timezone' => 'Europe/Istanbul', 'password_hash' => self::$hash]);
        DB::table('profiles')->insert(['account_id' => $id, 'pen_name' => "{$pen}-{$n}", 'content_languages' => '["tr"]']);

        return $id;
    }

    protected function pen(string $id): string
    {
        return (string) DB::table('profiles')->where('account_id', $id)->value('pen_name');
    }

    protected function give(string $a, string $r, array $specialties = [], array $o = []): string
    {
        $id = Secrets::uuid();
        DB::table('staff_roles')->insert(['id' => $id, 'account_id' => $a, 'role' => $r, 'specialties' => json_encode($specialties), ...$o]);

        return $id;
    }

    protected function code(\Closure $f): string
    {
        try {
            $f();
        } catch (ApiError $e) {
            return $e->status === 404 ? 'not_found' : $e->errorCode;
        }

        return 'ok';
    }

    protected static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso);
    }
}
