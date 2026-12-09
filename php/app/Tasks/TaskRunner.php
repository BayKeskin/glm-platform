<?php

namespace App\Tasks;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Zamanlanmış görevleri (eski setInterval işçileri) çalıştırır ve task_runs'a yazar. Bir görevin hatası
 * diğerlerini durdurmaz; hata günlüğe ve task_runs.last_error'a düşer.
 */
final class TaskRunner
{
    /** @param callable():mixed $fn */
    public static function run(string $name, callable $fn): bool
    {
        $now = Clock::db();
        DB::statement('INSERT INTO task_runs (name, last_started_at, runs) VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE last_started_at = ?, runs = runs + 1', [$name, $now, $now]);
        try {
            $fn();
            DB::table('task_runs')->where('name', $name)->update([
                'last_finished_at' => Clock::db(), 'last_ok_at' => Clock::db(), 'last_error' => null,
            ]);

            return true;
        } catch (Throwable $e) {
            Log::error("Görev başarısız: {$name}", ['exception' => $e]);
            DB::table('task_runs')->where('name', $name)->update([
                'last_finished_at' => Clock::db(), 'last_error' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            return false;
        }
    }

    /** Son başarılı nabız (cron çalışıyor mu). */
    public static function lastHeartbeat(): ?\DateTimeImmutable
    {
        try {
            $v = DB::table('task_runs')->where('name', 'heartbeat')->value('last_ok_at');
        } catch (Throwable) {
            return null;
        }

        return Clock::parse($v);
    }
}
