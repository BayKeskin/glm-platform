<?php

namespace App\Modules\Works;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/** Antoloji izni yardımcıları (anthology.service.ts): veli onayında (V-03) ve yazarın izin ekranında kullanılır. */
final class Anthology
{
    /** Antolojiyi kilitler; basıldıysa izin değiştirilemez. İşlem içinde çağrılır. */
    public static function lock(string $anthologyId): object
    {
        $a = DB::table('anthologies')->where('id', $anthologyId)->lockForUpdate()->first(['status', 'respond_by']) ?? throw ApiError::notFound();
        if ($a->status === 'printed') {
            throw ApiError::make(409, 'printed', t('api.anthology.printed'));
        }

        return $a;
    }

    /** Yanıt süresi dolan davetler "yanıt alınamadı" olur (sayfa açılırken ve yönetim ekranında). */
    public static function expireInvites(): void
    {
        DB::table('anthology_items')->where('status', 'invited')
            ->whereIn('anthology_id', DB::table('anthologies')->select('id')->where('respond_by', '<', Clock::db()))
            ->update(['status' => 'no_response']);
    }

    /**
     * Antoloji izni: onay kaydı ve içerik lisansı yazılır, davet "izin verildi" olur. İşlem içinde çağrılır.
     *
     * @param  array{itemId:string, workId:string, accountId:string, grantedBy:string, displayName:string, contact:?string, consentId?:?string, guardianLinkId?:?string}  $o
     */
    public static function grant(array $o): void
    {
        $consentId = $o['consentId'] ?? null;
        if (! $consentId) {
            $doc = DB::table('legal_documents')->where('kind', 'anthology_license')->orderByDesc('effective_from')->value('id');
            if (! $doc) {
                throw ApiError::make(409, 'license_text_missing', t('api.anthology.licenseMissing'))->withGap('legal_publish');
            }
            $consentId = Secrets::uuid();
            DB::table('consents')->insert(['id' => $consentId, 'account_id' => $o['accountId'], 'document_id' => $doc,
                'granted_by_account_id' => $o['grantedBy'] === $o['accountId'] ? null : $o['grantedBy'],
                'guardian_link_id' => $o['guardianLinkId'] ?? null, 'subject_type' => 'anthology_item', 'subject_id' => $o['itemId'],
                'granted_at' => Clock::db()]);
        }
        $lic = Secrets::uuid();
        DB::table('content_licenses')->insert(['id' => $lic, 'work_id' => $o['workId'], 'kind' => 'anthology', 'consent_id' => $consentId, 'granted_at' => Clock::db()]);
        DB::table('anthology_items')->where('id', $o['itemId'])->update(['status' => 'licensed', 'license_id' => $lic,
            'responded_at' => Clock::db(), 'responded_by' => $o['grantedBy'], 'display_name' => $o['displayName'],
            'contact_enc' => $o['contact'] ? FieldCrypto::encrypt($o['contact'], $o['itemId']) : null]);
    }
}
