<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
 * İki yerleşim desteklenir:
 * - Geliştirme: bu dosya php/public/ içinde, uygulama bir üst klasörde.
 * - Barındırma (CyberPanel): bu dosya public_html/ içinde, uygulama yanındaki qlm/ klasöründe; kaynak kod ve
 *   .env web kökünün dışında kalır.
 */
$base = is_dir(__DIR__.'/../qlm/vendor') ? __DIR__.'/../qlm' : __DIR__.'/..';

if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
