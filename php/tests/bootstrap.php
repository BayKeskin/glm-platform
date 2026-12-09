<?php

use App\Db\Migrator;
use App\Db\Schema;
use Database\Seeders\DevSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\HandleExceptions;

/*
 * Sınama başlangıcı: sınama veritabanı (DB_DATABASE, varsayılan qlm_test) her çalıştırmada baştan kurulur,
 * göçler ve örnek veri yüklenir. Sınamalar DatabaseTransactions ile her sınamadan sonra geri alınır.
 */

require __DIR__.'/../vendor/autoload.php';

if (getenv('QLM_SKIP_DB_RESET') !== '1') {
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    Schema::dropAll();
    (new Migrator)->run();
    if (class_exists(DevSeeder::class)) {
        (new DevSeeder)->run();
    }
    $app->flush();
    HandleExceptions::flushState();
}
