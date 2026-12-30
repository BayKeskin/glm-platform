<?php

namespace App\Modules\Admin;

use App\Support\ApiError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tanımlı roller (role_definitions) ve uzmanlık etiketleri (specialty_tags), göç 0009.
 * Görev ve davette rol yalnızca bu listeden seçilir. Kod içi kurallar rol koduna bağlıdır (RolesService);
 * sonradan eklenen rollerin kod içi yetkisi yoktur, yalnızca ad olarak görünür.
 */
class RoleCatalog
{
    public const NAME_MAX = 80;

    public const TAG_MAX = 40;

    /** @return list<object{code:string, name:string, is_system:int|bool, sort_order:int}> */
    public static function all(): array
    {
        return DB::table('role_definitions')->orderBy('sort_order')->orderBy('name')->get(['code', 'name', 'is_system', 'sort_order'])->all();
    }

    /** @return array<string, string> kod => ad */
    public static function names(): array
    {
        return collect(self::all())->mapWithKeys(fn ($r) => [$r->code => $r->name])->all();
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::names());
    }

    public static function name(string $code): string
    {
        return DB::table('role_definitions')->where('code', $code)->value('name') ?? $code;
    }

    /** Türkçe büyük/küçük harf farkı gözetmeyen karşılaştırma anahtarı (İ/i, I/ı). */
    public static function key(string $s): string
    {
        return mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], preg_replace('/\s+/u', ' ', trim($s))));
    }

    /** Ad için kısa, benzersiz kod: "Kitap Tasarımcısı" → kitap_tasarimcisi. */
    private static function codeFor(string $table, string $name, int $max): string
    {
        $base = substr(Str::slug($name, '_', 'tr'), 0, $max - 4) ?: 'x';
        $code = $base;
        for ($i = 2; DB::table($table)->where('code', $code)->exists(); $i++) {
            $code = $base.'_'.$i;
        }

        return $code;
    }

    /** Yeni rol (Üstad ya da koordinatör). Aynı adlı rol varsa hata. */
    public static function define(string $me, string $actingRole, mixed $name): string
    {
        $name = Check::text(is_string($name) ? preg_replace('/\s+/u', ' ', $name) : $name, 'roleName', 2, self::NAME_MAX);
        if (collect(self::names())->contains(fn ($n) => self::key($n) === self::key($name))) {
            throw ApiError::make(409, 'role_exists', t('api.roles.roleExists', ['name' => $name]), ['roleName' => t('api.roles.roleExistsField')]);
        }
        $code = self::codeFor('role_definitions', $name, 40);
        $order = (int) DB::table('role_definitions')->max('sort_order') + 10;
        DB::transaction(function () use ($code, $name, $order, $me, $actingRole) {
            DB::table('role_definitions')->insert(['code' => $code, 'name' => $name, 'is_system' => false, 'sort_order' => $order, 'created_by' => $me]);
            AdminBase::audit($me, $actingRole, 'role.define', 'role', null, ['new' => ['code' => $code, 'name' => $name]]);
        });

        return $code;
    }

    /** @return array<string, string> etiket kodu => ad, ada göre sıralı */
    public static function tags(): array
    {
        return DB::table('specialty_tags')->orderBy('name')->pluck('name', 'code')->all();
    }

    /** Etiket kodlarını adlara çevirir; bilinmeyen kod olduğu gibi kalır. @return list<string> */
    public static function tagNames(array $codes, ?array $tags = null): array
    {
        $tags ??= self::tags();

        return array_values(array_map(fn ($c) => $tags[$c] ?? (string) $c, $codes));
    }

    /**
     * Yazılan uzmanlık alanlarını etiket kodlarına çevirir: ad ya da kodla eşleşen mevcut etiket kullanılır,
     * yoksa yeni etiket eklenir. Çağıran işlemin içinde çalışmalıdır.
     *
     * @param  list<string>  $inputs
     * @return list<string>
     */
    public static function resolveTags(array $inputs, string $me): array
    {
        $out = [];
        $known = [];
        foreach (self::tags() as $code => $name) {
            $known[self::key($name)] = $code;
            $known['#'.$code] = $code;
        }
        foreach ($inputs as $s) {
            $s = preg_replace('/\s+/u', ' ', trim($s));
            $code = $known['#'.$s] ?? $known[self::key($s)] ?? null;
            if ($code === null) {
                $code = self::codeFor('specialty_tags', $s, 40);
                DB::table('specialty_tags')->insert(['code' => $code, 'name' => $s, 'created_by' => $me]);
                $known[self::key($s)] = $code;
            }
            $out[] = $code;
        }

        return array_values(array_unique($out));
    }

    /** Formdan gelen virgüllü metni ya da diziyi ayıklar; 8'den fazla ya da 2-40 karakter dışı değer hata ($field alanında). @return list<string> */
    public static function parseTags(mixed $v, string $field = 'specialties'): array
    {
        $list = is_array($v) ? $v : explode(',', (string) $v);
        $specs = [];
        foreach ($list as $s) {
            $s = is_string($s) ? preg_replace('/\s+/u', ' ', trim($s)) : '';
            if ($s !== '' && ! in_array(self::key($s), array_map(self::key(...), $specs), true)) {
                $specs[] = $s;
            }
        }
        if (count($specs) > 8 || collect($specs)->contains(fn ($s) => mb_strlen($s) < 2 || mb_strlen($s) > self::TAG_MAX)) {
            throw ApiError::make(422, 'validation', t('api.roles.specialtiesInvalid'), [$field => t('api.roles.specialtiesInvalidField')]);
        }

        return $specs;
    }
}
