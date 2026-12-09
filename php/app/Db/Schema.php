<?php

namespace App\Db;

use Illuminate\Support\Facades\DB;

/** Geliştirme ve sınama yardımcıları. */
final class Schema
{
    /** Bütün tablo, görünüm ve tetikleyicileri siler (yalnızca geliştirme/sınama). */
    public static function dropAll(): void
    {
        $db = DB::connection();
        $name = $db->getDatabaseName();
        $db->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($db->select('SELECT TABLE_NAME n, TABLE_TYPE t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$name]) as $r) {
            $db->statement(($r->t === 'VIEW' ? 'DROP VIEW IF EXISTS `' : 'DROP TABLE IF EXISTS `').$r->n.'`');
        }
        $db->statement('SET FOREIGN_KEY_CHECKS=1');
    }
}
