<?php

use Illuminate\Support\Str;
use Pdo\Mysql;

/*
 * Veritabanı: MySQL 8.0.16+ (önerilen 8.4) ya da MariaDB 10.11+. Bütün zamanlar UTC saklanır; bağlantının
 * saat dilimi +00:00'a sabitlenir. Harmanlama göç çalıştırıcısında sunucuya göre seçilir (App\Db\Migrator).
 */
$options = extension_loaded('pdo_mysql') ? array_filter([
    (PHP_VERSION_ID >= 80400 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
]) : [];

$conn = fn (string $driver) => [
    'driver' => $driver,
    'url' => env('DB_URL'),
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '3306'),
    'database' => env('DB_DATABASE', 'qlm'),
    'username' => env('DB_USERNAME', 'qlm'),
    'password' => env('DB_PASSWORD', ''),
    'unix_socket' => env('DB_SOCKET', ''),
    'charset' => 'utf8mb4',
    'collation' => null,
    'prefix' => '',
    'prefix_indexes' => true,
    'strict' => true,
    'timezone' => '+00:00',
    'engine' => 'InnoDB',
    'options' => $options,
];

return [
    'default' => env('DB_CONNECTION', 'mysql'),

    'connections' => [
        'mysql' => $conn('mysql'),
        'mariadb' => $conn('mariadb'),
        // Haftalık geri yükleme denemesinin hedefi (P9): panelde açılan ikinci, boş veritabanı. Tanımlı değilse deneme yapılmaz.
        'yedek_deneme' => array_merge($conn(env('DB_CONNECTION', 'mysql')), [
            'database' => env('YEDEK_DENEME_DB_DATABASE', ''),
            'username' => env('YEDEK_DENEME_DB_USERNAME') ?: env('DB_USERNAME', 'qlm'),
            'password' => env('YEDEK_DENEME_DB_PASSWORD') ?: env('DB_PASSWORD', ''),
        ]),
    ],

    'migrations' => [
        'table' => 'laravel_migrations',
        'update_date_on_publish' => true,
    ],

    'redis' => [
        'client' => 'phpredis',
        'options' => ['prefix' => Str::slug((string) env('APP_NAME', 'qlm')).'-'],
        'default' => ['host' => '127.0.0.1', 'port' => '6379', 'database' => '0'],
    ],
];
