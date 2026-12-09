<?php

namespace App\Modules\Identity;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/** Onaylanması gereken hukuki metinler (legal.ts karşılığı). */
final class Legal
{
    public const KINDS = ['terms', 'privacy_notice'];

    /**
     * Her tür için yürürlükteki en yeni sürüm (bölgeye özel varsa o, yoksa genel; arayüz dilinde yoksa bölgenin
     * varsayılan dilinde).
     *
     * @return list<array{id:string,kind:string,version:string,title:string,body:string,effectiveFrom:string,changeSummary:?string}>
     */
    public static function current(string $accountId): array
    {
        $acc = DB::table('accounts')->join('regions', 'regions.code', '=', 'accounts.region_code')
            ->where('accounts.id', $accountId)->first(['accounts.region_code', 'accounts.ui_language', 'regions.default_language']);
        $rows = DB::table('legal_documents')->whereIn('kind', self::KINDS)
            ->whereIn('language_code', [$acc->ui_language, $acc->default_language])
            ->where(fn ($q) => $q->whereNull('region_code')->orWhere('region_code', $acc->region_code))
            ->where('effective_from', '<=', Clock::db())->orderByDesc('effective_from')->get();
        $out = [];
        foreach (self::KINDS as $kind) {
            $pick = fn ($lang) => $rows->first(fn ($r) => $r->kind === $kind && $r->language_code === $lang);
            $r = $pick($acc->ui_language) ?? $pick($acc->default_language);
            if ($r) {
                $out[] = ['id' => $r->id, 'kind' => $kind, 'version' => $r->version, 'title' => $r->title, 'body' => $r->body,
                    'effectiveFrom' => $r->effective_from, 'changeSummary' => $r->change_summary];
            }
        }

        return $out;
    }

    public static function pending(string $accountId): array
    {
        $docs = self::current($accountId);
        if (! $docs) {
            return [];
        }
        $given = DB::table('consents')->where('account_id', $accountId)->whereNull('revoked_at')
            ->whereIn('document_id', array_column($docs, 'id'))->pluck('document_id')->all();

        return array_values(array_filter($docs, fn ($d) => ! in_array($d['id'], $given, true)));
    }
}
