<?php

namespace App\Modules\Setup;

use App\Modules\Admin\AdminBase;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\IdentityUtil;
use App\Modules\Identity\ProfileService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Canlı başlangıç verisi ve ilk Üstad (TS: packages/db/scripts/bootstrap.mjs). Geliştirme tohumundan ayrıdır: örnek
 * hesap, ortak parola, örnek eser yoktur. Tekrar çalıştırılabilir: var olan kayda dokunmaz, eksik olanı ekler.
 *
 * Yazdıkları: dil (tr), bölge (TR, KAPALI başlar), yaş kuralları (değişmez kural 6: koda değil tabloya), dallar, türler,
 * düzeyler, rumuz yasak listesi, Tefrika programı; ilk Üstad (Üstad + koordinatör, şifresiz; şifre H-11 bağlantısıyla
 * e-postayla belirlenir, ortak ya da varsayılan parola yoktur); taslak yasal metinler (legal_drafts, kullanıcı görmez).
 * SMS sağlayıcısı olmadığı için bölgenin doğrulama kanalı yalnızca e-postadır.
 */
class Bootstrapper
{
    public const EXTRA_ROLES = ['legal_officer', 'data_officer', 'safeguarding_officer'];

    public static function legalDir(): string
    {
        return database_path('baslangic/yasal');
    }

    /** Başlangıç verisi yazılmış mı (ilk Üstad dahil). */
    public static function done(): bool
    {
        try {
            return DB::table('staff_roles')->where('role', 'ustad')->whereNull('revoked_at')->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array{email:string, penName:string, birthDate:string, extraRoles?:list<string>, organizer?:string}  $in
     * @return list<string> yapılanlar (arayüz metni)
     */
    public function run(array $in, bool $allowDevData = false): array
    {
        $email = IdentityUtil::normalizeEmail((string) $in['email']);
        $pen = trim((string) $in['penName']);
        $birth = trim((string) $in['birthDate']);
        $extra = array_values(array_unique($in['extraRoles'] ?? []));
        $organizer = trim((string) ($in['organizer'] ?? '')) ?: 'Ufka Yolculuk';

        if (! IdentityUtil::isEmail($email) || mb_strlen($email) > 191) {
            throw ApiError::make(400, 'validation', t('api.boot.email'), ['email' => t('api.boot.emailField')]);
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
        if (! $d || $d->format('Y-m-d') !== $birth) {
            throw ApiError::make(400, 'validation', t('api.boot.birth'), ['birthDate' => t('api.boot.birthField')]);
        }
        if (AuthService::age($birth) < 18) {
            throw ApiError::make(400, 'validation', t('api.boot.minor'), ['birthDate' => t('api.boot.minorField')]);
        }
        foreach ($extra as $r) {
            if (! in_array($r, self::EXTRA_ROLES, true)) {
                throw ApiError::make(400, 'validation', t('api.boot.role'));
            }
        }
        if (! $allowDevData && DB::table('accounts')->where('email', 'like', '%@ornek.qlm')->exists()) {
            throw ApiError::make(409, 'boot_dev_data', t('api.boot.devData'));
        }
        $drafts = self::legalDrafts();

        $log = [];
        DB::transaction(function () use ($email, $pen, $birth, $extra, $organizer, $drafts, &$log) {
            DB::table('languages')->insertOrIgnore(['code' => 'tr', 'name_native' => 'Türkçe', 'direction' => 'ltr',
                'ui_enabled' => true, 'content_enabled' => true, 'search_config' => 'turkish',
                'is_default' => ! DB::table('languages')->where('is_default', true)->exists()]);
            $log[] = t('boot.language');

            // TR pilot: hesap 10 yaştan, kayıt 14 yaştan; 18 altı veli onayı (yetişkin hesabıyla); 14 altı yalnızca rumuz ve
            // "beğendim" oyu; çocukta günlük okuma 90 dk. Bölge kapalı başlar: hukuk incelemesi tarihi girilip K-07'de açılır.
            $made = DB::table('regions')->insertOrIgnore(['code' => 'TR', 'name_i18n' => '{"tr":"Türkiye"}', 'default_timezone' => 'Europe/Istanbul',
                'default_language' => 'tr', 'min_account_age' => 10, 'guardian_until_age' => 18, 'pen_name_required_until_age' => 14,
                'full_vote_min_age' => 14, 'verification_channels' => '["email"]', 'legal_reviewed_at' => null, 'is_open' => false,
                'open_min_age' => 14, 'child_daily_read_minutes' => 90, 'guardian_verification' => 'adult_account']);
            $log[] = t($made ? 'boot.regionNew' : 'boot.regionKept');

            foreach (['admin', 'qlm', 'moderator', 'destek', 'yonetici', 'yönetici', 'ustad', 'üstad', 'editor', 'editör', 'hakem',
                'koordinator', 'koordinatör', 'resmi', 'sistem', 'tefrika'] as $w) {
                DB::table('pen_name_blocklist')->insertOrIgnore(['word' => $w]);
            }
            DB::table('crafts')->insertOrIgnore([
                ['code' => 'writer', 'name_i18n' => '{"tr":"Yazar"}', 'rank_titles_i18n' => '{"tr":{"candidate":"Yazar Adayı","producer":"Yazar","master":"Usta Yazar"}}', 'is_open' => true],
                ['code' => 'poet', 'name_i18n' => '{"tr":"Şair"}', 'rank_titles_i18n' => '{"tr":{"candidate":"Şair Adayı","producer":"Şair","master":"Usta Şair"}}', 'is_open' => true],
            ]);
            // Türler ve uzunluk sınırları (B3). Pilot yalnızca metin; görsel ve video türleri Faz 3'te panelden eklenir.
            $g = fn ($code, $name, $craft, $mode, $editor, $part, $min, $max, $lines, $pieces) => ['code' => $code, 'name_i18n' => json_encode(['tr' => $name], JSON_UNESCAPED_UNICODE),
                'craft_code' => $craft, 'publish_mode' => $mode, 'editor_mode' => $editor, 'min_part_words' => $part, 'min_words' => $min,
                'max_words' => $max, 'max_lines' => $lines, 'max_pieces' => $pieces];
            DB::table('genres')->insertOrIgnore([
                $g('story', 'Hikâye', 'writer', 'serial', 'prose', 300, null, null, null, null),
                $g('essay', 'Deneme', 'writer', 'single', 'prose', null, 500, 4000, null, null),
                $g('poem', 'Şiir', 'poet', 'single', 'poetry', null, null, null, 100, 5),
                $g('letter', 'Mektup', 'writer', 'single', 'prose', null, 300, 1000, null, null),
                $g('question', 'Soru yazısı', 'writer', 'single', 'prose', null, 150, 500, null, null),
            ]);
            DB::table('genres')->insertOrIgnore(['code' => 'script', 'name_i18n' => '{"tr":"Senaryo"}', 'craft_code' => 'writer', 'publish_mode' => 'single',
                'editor_mode' => 'prose', 'min_words' => 300, 'max_words' => 20000, 'min_rank' => 'producer']);
            // Düzey eserin hitap ettiği okuru gösterir, yazanın yaşını değil (Tefrika önerisi, 5. bölüm).
            DB::table('levels')->insertOrIgnore([
                ['code' => 'primary', 'name_i18n' => '{"tr":"İlkokul düzeyi"}', 'reader_min_age' => 7, 'reader_max_age' => 10, 'sort_order' => 1],
                ['code' => 'middle', 'name_i18n' => '{"tr":"Ortaokul düzeyi"}', 'reader_min_age' => 10, 'reader_max_age' => 14, 'sort_order' => 2],
                ['code' => 'high', 'name_i18n' => '{"tr":"Lise düzeyi"}', 'reader_min_age' => 14, 'reader_max_age' => 18, 'sort_order' => 3],
                ['code' => 'university', 'name_i18n' => '{"tr":"Üniversite düzeyi"}', 'reader_min_age' => 18, 'reader_max_age' => 24, 'sort_order' => 4],
                ['code' => 'adult', 'name_i18n' => '{"tr":"Yetişkin düzeyi"}', 'reader_min_age' => 24, 'reader_max_age' => null, 'sort_order' => 5],
            ]);
            $log[] = t('boot.taxonomy');

            $programId = DB::table('programs')->where('slug', 'tefrika')->value('id');
            if (! $programId) {
                $programId = Secrets::uuid();
                DB::table('programs')->insert(['id' => $programId, 'slug' => 'tefrika', 'name_i18n' => '{"tr":"Tefrika"}',
                    'organizer' => $organizer, 'region_code' => 'TR', 'default_language' => 'tr', 'timezone' => 'Europe/Istanbul', 'created_at' => Clock::db()]);
                $log[] = t('boot.programNew', ['organizer' => $organizer]);
            } else {
                $log[] = t('boot.programKept');
            }

            // İlk Üstad
            $acc = DB::table('accounts')->where('email', $email)->first(['id']);
            if (! $acc) {
                $chk = app(ProfileService::class)->checkPenName($pen, null);
                if (! $chk['available']) {
                    throw ApiError::make(400, 'validation', t('api.boot.pen_'.$chk['reason'], ['min' => ProfileService::PEN_NAME_MIN, 'max' => ProfileService::PEN_NAME_MAX]),
                        ['penName' => t('api.boot.penField')]);
                }
                $id = Secrets::uuid();
                DB::table('accounts')->insert(['id' => $id, 'email' => $email, 'status' => 'active', 'birth_date' => $birth, 'region_code' => 'TR',
                    'ui_language' => 'tr', 'timezone' => 'Europe/Istanbul', 'password_hash' => null, 'is_noncompeting' => true,
                    'noncompeting_reason' => 'Üstad ve koordinatör', 'two_factor_enabled' => true, 'created_at' => Clock::db()]);
                DB::table('profiles')->insert(['account_id' => $id, 'pen_name' => $pen, 'content_languages' => '["tr"]', 'updated_at' => Clock::db()]);
                $acc = (object) ['id' => $id];
                $log[] = t('boot.ustadNew', ['pen' => $pen]);
            } else {
                $log[] = t('boot.ustadKept');
            }

            foreach (['ustad', 'coordinator', ...$extra] as $role) {
                if (DB::table('staff_roles')->where('account_id', $acc->id)->where('role', $role)->whereNull('revoked_at')->exists()) {
                    continue;
                }
                $rid = Secrets::uuid();
                DB::table('staff_roles')->insert(['id' => $rid, 'account_id' => $acc->id, 'role' => $role, 'program_id' => $programId,
                    'specialties' => '[]', 'valid_from' => Clock::db()]);
                // Kural 8: geniş yetki denetim kaydına. Kurulum bir kişi değildir: işlemi yapan boş, rol "system".
                AdminBase::audit(null, 'system', 'role.grant', 'staff_role', $rid,
                    ['new' => ['accountId' => $acc->id, 'role' => $role], 'reason' => 'İlk kurulum (başlangıç verisi)']);
                $log[] = t('boot.role', ['role' => t('admin.roles.role_'.$role)]);
            }

            foreach ($drafts as $dr) {
                $exists = DB::table('legal_documents')->where('kind', $dr['kind'])->where('language_code', 'tr')->exists()
                    || DB::table('legal_drafts')->where('kind', $dr['kind'])->where('language_code', 'tr')->exists();
                if ($exists) {
                    $log[] = t('boot.legalKept', ['kind' => $dr['kind']]);

                    continue;
                }
                DB::table('legal_drafts')->insert(['id' => Secrets::uuid(), 'kind' => $dr['kind'], 'version' => $dr['version'], 'language_code' => 'tr',
                    'region_code' => null, 'title' => $dr['title'], 'body' => $dr['body'], 'effective_from' => Clock::db(),
                    'change_summary' => 'İlk taslak (kurulum). Hukuk incelemesi ve onayı gerekir; [[...]] yer tutucuları doldurulmalı, başlıktaki [TASLAK] kaldırılmalı.',
                    'created_by' => $acc->id, 'created_at' => Clock::db(), 'updated_at' => Clock::db()]);
                $log[] = t('boot.legalNew', ['kind' => $dr['kind']]);
            }
        });

        return $log;
    }

    /** İlk Üstad'a şifre belirleme bağlantısı (H-11). Gönderilemezse kurulum sürer; bağlantı sonra /sifre'den istenir. */
    public static function sendPasswordLink(string $email, callable $warn): bool
    {
        try {
            app(AuthService::class)->requestPasswordReset($email);

            return true;
        } catch (\Throwable $e) {
            $warn(t('boot.mailFailed', ['message' => mb_substr($e->getMessage(), 0, 300)]));

            return false;
        }
    }

    /**
     * Dosyalardaki taslak yasal metinlerin sürümü, kayıtlı taslak ya da yayımlanmış sürümden yeniyse taslağı yeniler
     * (göçten sonra /kurulum ve qlm:migrate çağırır). Yayımlanmış sürüme dokunulmaz; yeni sürüm hukuk sorumlusunca
     * K-17'de gözden geçirilip yayımlanır. Taslağı hiç olmayan kurulumda (Üstad yok) bir şey yapmaz.
     *
     * @return list<string> yenilenen metin türleri
     */
    public static function refreshLegalDrafts(): array
    {
        $by = DB::table('staff_roles')->where('role', 'ustad')->whereNull('revoked_at')->value('account_id');
        if (! $by) {
            return [];
        }
        $done = [];
        foreach (self::legalDrafts() as $dr) {
            $v = (int) $dr['version'];
            $pub = (int) DB::table('legal_documents')->where('kind', $dr['kind'])->where('language_code', 'tr')->whereNull('region_code')->max(DB::raw('CAST(version AS UNSIGNED)'));
            $draft = DB::table('legal_drafts')->where('kind', $dr['kind'])->where('language_code', 'tr')->whereNull('region_code')->first(['id', 'version']);
            if ($pub >= $v || ($draft && (int) $draft->version >= $v)) {
                continue;
            }
            if (! $pub && ! $draft) {
                continue;
            }
            $summary = 'Tefrika proje önerisi (Taslak 4) doğrultusunda yeniden yazıldı. Hukuk incelemesi ve onayı gerekir; [[...]] yer tutucuları doldurulmalı, başlıktaki [TASLAK] kaldırılmalı.';
            if ($draft) {
                DB::table('legal_drafts')->where('id', $draft->id)->update(['version' => $dr['version'], 'title' => $dr['title'], 'body' => $dr['body'],
                    'change_summary' => $summary, 'updated_at' => Clock::db()]);
            } else {
                DB::table('legal_drafts')->insert(['id' => Secrets::uuid(), 'kind' => $dr['kind'], 'version' => $dr['version'], 'language_code' => 'tr',
                    'region_code' => null, 'title' => $dr['title'], 'body' => $dr['body'], 'effective_from' => Clock::db(),
                    'change_summary' => $summary, 'created_by' => $by, 'created_at' => Clock::db(), 'updated_at' => Clock::db()]);
            }
            $done[] = $dr['kind'];
        }

        return $done;
    }

    /** @return list<array{kind:string, version:string, title:string, body:string}> */
    public static function legalDrafts(): array
    {
        $out = [];
        $files = glob(self::legalDir().'/*.md') ?: [];
        sort($files);
        foreach ($files as $f) {
            if (basename($f) === 'README.md') {
                continue;
            }
            $raw = str_replace("\r\n", "\n", (string) file_get_contents($f));
            if (! preg_match('/^---\n(.*?)\n---\n(.*)$/s', $raw, $m)) {
                throw new \RuntimeException(basename($f).': başlık bölümü (---) bulunamadı.');
            }
            $meta = [];
            foreach (explode("\n", $m[1]) as $line) {
                if (($i = strpos($line, ':')) !== false) {
                    $meta[trim(substr($line, 0, $i))] = trim(substr($line, $i + 1));
                }
            }
            if (empty($meta['kind']) || empty($meta['version']) || empty($meta['title'])) {
                throw new \RuntimeException(basename($f).': kind, version ve title gerekli.');
            }
            $out[] = ['kind' => $meta['kind'], 'version' => $meta['version'], 'title' => $meta['title'], 'body' => trim($m[2])];
        }

        return $out;
    }
}
