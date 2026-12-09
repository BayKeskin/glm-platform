<?php

use App\Support\Msg;
use App\Support\Screens;

if (! function_exists('href')) {
    /** Ekran koduna bağlantı: href('O-05', ['workId' => $id]). */
    function href(string $code, array $params = [], array $query = []): string
    {
        return Screens::href($code, $params, $query);
    }
}

if (! function_exists('t')) {
    /** Arayüz metni (ICU): t('home.title', ['count' => 3]). */
    function t(string $key, array $params = []): string
    {
        return Msg::get($key, $params);
    }
}
