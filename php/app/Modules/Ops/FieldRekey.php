<?php

namespace App\Modules\Ops;

use App\Support\FieldCrypto;
use Illuminate\Support\Facades\DB;

/**
 * Şifreli alanları geçerli anahtarla yeniden şifreler (TS: fields:reencrypt). Anahtar döndürme: yeni anahtar
 * FIELD_KEYS listesinin başına eklenir ("2:<yeni>,1:<eski>"), bu iş çalıştırılır, sonra eski anahtar listeden çıkarılır.
 * Düz metin kalmış eski kayıtlar da şifrelenir. Satır kimliği ek doğrulama verisidir; şifreli değer başka satıra taşınamaz.
 */
final class FieldRekey
{
    /** tablo => [birincil anahtar, [sütunlar]]; birincil anahtar aynı zamanda şifrelemenin satır kimliğidir. */
    public const FIELDS = [
        'profiles' => ['account_id', ['real_name']],
        'guardian_links' => ['id', ['token_enc', 'guardian_name']],
        'oauth_clients' => ['id', ['secret_enc']],
        'oidc_signing_keys' => ['kid', ['private_enc']],
        'little_pen_entries' => ['id', ['guardian_contact_enc']],
        'anthology_items' => ['id', ['contact_enc']],
        'safeguarding_cases' => ['id', ['notes']],
    ];

    /** @return array<string,int> tablo.sütun => yeniden şifrelenen satır */
    public static function run(): array
    {
        $current = FieldCrypto::currentVersion();
        $out = [];
        foreach (self::FIELDS as $table => [$pk, $cols]) {
            foreach ($cols as $col) {
                $n = 0;
                DB::table($table)->whereNotNull($col)->orderBy($pk)->select([$pk, $col])
                    ->chunk(200, function ($rows) use ($table, $pk, $col, $current, &$n) {
                        foreach ($rows as $r) {
                            $v = (string) $r->{$col};
                            if (FieldCrypto::isEncrypted($v) && FieldCrypto::keyVersion($v) === $current) {
                                continue;
                            }
                            $plain = FieldCrypto::decrypt($v, (string) $r->{$pk});
                            DB::table($table)->where($pk, $r->{$pk})->where($col, $v)
                                ->update([$col => FieldCrypto::encrypt($plain, (string) $r->{$pk})]);
                            $n++;
                        }
                    });
                $out["{$table}.{$col}"] = $n;
            }
        }

        return $out;
    }
}
