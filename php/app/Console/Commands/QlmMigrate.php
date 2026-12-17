<?php

namespace App\Console\Commands;

use App\Db\Migrator;
use App\Db\Schema;
use App\Modules\Setup\Bootstrapper;
use Illuminate\Console\Command;

class QlmMigrate extends Command
{
    protected $signature = 'qlm:migrate {--fresh : Bütün tabloları silip baştan kurar (yalnızca geliştirme)}';

    protected $description = 'Sıralı SQL göçlerini (database/sql) uygular';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            if (config('qlm.production')) {
                $this->error('Canlıda --fresh kullanılamaz.');

                return self::FAILURE;
            }
            Schema::dropAll();
        }
        $m = new Migrator;
        $done = $m->run(fn ($s) => $this->line($s));
        foreach (Bootstrapper::refreshLegalDrafts() as $kind) {
            $this->line("yasal taslak yenilendi: {$kind}");
        }
        $this->info($done ? count($done).' göç uygulandı.' : 'Bekleyen göç yok.');

        return self::SUCCESS;
    }
}
