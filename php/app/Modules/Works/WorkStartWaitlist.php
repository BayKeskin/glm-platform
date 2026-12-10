<?php

namespace App\Modules\Works;

use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Eser başlatma bekleme listesi (göç 0007). Dilde yeterli editör yokken (F4) sihirbazdaki talep saklanır; editör
 * sayısı yeniden yeterli olunca işçi bekleyen yazarları davet eder. Davet bildirim kuyruğuna (notifications) yazılır;
 * e-postayı NotifyService::dispatchDue() Mailer ile gönderir, gerçek sağlayıcı bu sınıfı ilgilendirmez.
 */
class WorkStartWaitlist
{
    public const KIND = 'work_start_open';

    /** Sihirbazda yeniden doldurulan alanlar. Onaylar (özgünlük, lisans, kurallar) bilerek saklanmaz. */
    public const FIELDS = ['section', 'genre', 'level', 'language', 'title', 'synopsis', 'estimatedParts', 'pace', 'aiSpellcheck',
        'aiIdeation', 'aiOther', 'aiGenerated', 'aiDetail', 'priorAward', 'questionReuse', 'noncompeting'];

    private const OPEN = ['waiting', 'invited'];

    /**
     * Talebi kaydeder. Yazarın aynı dilde açık bir talebi varsa (ya da $requestId onun açık talebiyse) yenisi açılmaz:
     * seçimler güncellenir ve talep yeniden beklemeye alınır. Talep kimliğini döner.
     */
    public function record(string $accountId, string $lang, array $body, ?string $requestId = null): string
    {
        $payload = json_encode(array_intersect_key($body, array_flip(self::FIELDS)), JSON_UNESCAPED_UNICODE);

        return DB::transaction(function () use ($accountId, $lang, $payload, $requestId) {
            DB::table('accounts')->where('id', $accountId)->lockForUpdate()->value('id');
            $q = DB::table('work_start_requests')->where('account_id', $accountId)->whereIn('status', self::OPEN);
            $existing = ($requestId ? (clone $q)->where('id', $requestId)->value('id') : null)
                ?? (clone $q)->where('language_code', $lang)->where('status', 'waiting')->orderByDesc('created_at')->value('id');
            $now = Clock::db();
            if ($existing) {
                DB::table('work_start_requests')->where('id', $existing)->update(['language_code' => $lang, 'payload' => $payload,
                    'status' => 'waiting', 'invited_at' => null, 'updated_at' => $now]);

                return $existing;
            }
            $id = Secrets::uuid();
            DB::table('work_start_requests')->insert(['id' => $id, 'account_id' => $accountId, 'language_code' => $lang,
                'payload' => $payload, 'status' => 'waiting', 'created_at' => $now, 'updated_at' => $now]);

            return $id;
        });
    }

    /** Yazarın açık talebinin seçimleri (sihirbazı doldurmak için); başkasının ya da kapanmış talep için null. */
    public function prefill(string $accountId, ?string $requestId): ?array
    {
        if (! $requestId || ! preg_match('/^[0-9a-f-]{36}$/i', $requestId)) {
            return null;
        }
        $p = DB::table('work_start_requests')->where('id', $requestId)->where('account_id', $accountId)
            ->whereIn('status', self::OPEN)->value('payload');

        return $p === null ? null : (json_decode((string) $p, true) ?: []);
    }

    /** S-01: yazarın açık talepleri (bekleyen ya da davet gitmiş), eskiden yeniye. */
    public function open(string $accountId): array
    {
        return DB::table('work_start_requests as r')->join('languages as l', 'l.code', '=', 'r.language_code')
            ->where('r.account_id', $accountId)->whereIn('r.status', self::OPEN)->orderBy('r.created_at')
            ->get(['r.id', 'r.status', 'r.payload', 'l.name_native'])
            ->map(fn ($r) => ['id' => $r->id, 'status' => $r->status, 'language' => $r->name_native,
                'title' => (string) ((json_decode((string) $r->payload, true) ?: [])['title'] ?? '')])->all();
    }

    /** Talepten eser başlatıldı: talep kapanır. Eser oluşturma işlemi içinde çağrılır. */
    public function markUsed(string $accountId, ?string $requestId, string $workId): void
    {
        if (! $requestId) {
            return;
        }
        DB::table('work_start_requests')->where('id', $requestId)->where('account_id', $accountId)->whereIn('status', self::OPEN)
            ->update(['status' => 'used', 'used_at' => Clock::db(), 'work_id' => $workId, 'updated_at' => Clock::db()]);
    }

    /**
     * İşçi: editör sayısı yeniden yeterli olan dillerdeki bekleyen talepleri davet eder. Tekrar çalıştırılabilir:
     * yalnızca `waiting` satırlar ele alınır, satır kilit altında `invited` olur ve bildirimler talep kimliğiyle
     * tekilleştirilir (notifications_dedupe_idx). Davet edilen talep sayısını döner.
     */
    public function inviteOpen(int $limit = 200): int
    {
        $langs = DB::table('work_start_requests')->where('status', 'waiting')->distinct()->pluck('language_code');
        $n = 0;
        foreach ($langs as $lang) {
            if (StudioService::languageEditorCount($lang) < StudioService::MIN_LANGUAGE_EDITORS) {
                continue;
            }
            $name = (string) DB::table('languages')->where('code', $lang)->value('name_native');
            $ids = DB::table('work_start_requests')->where('status', 'waiting')->where('language_code', $lang)
                ->orderBy('created_at')->limit($limit - $n)->pluck('id');
            foreach ($ids as $id) {
                $n += DB::transaction(function () use ($id, $name) {
                    $r = DB::table('work_start_requests')->where('id', $id)->lockForUpdate()->first(['id', 'account_id', 'status', 'payload']);
                    if (! $r || $r->status !== 'waiting') {
                        return 0;
                    }
                    $now = Clock::db();
                    DB::table('work_start_requests')->where('id', $id)->update(['status' => 'invited', 'invited_at' => $now, 'updated_at' => $now]);
                    $title = (string) ((json_decode((string) $r->payload, true) ?: [])['title'] ?? '');
                    $payload = json_encode(['requestId' => $id, 'language' => $name, 'title' => $title], JSON_UNESCAPED_UNICODE);
                    $base = ['account_id' => $r->account_id, 'kind' => self::KIND, 'payload' => $payload, 'dedupe_key' => 'request:'.$id.':'.$now];
                    // Yazar bu daveti açıkça istedi: e-posta, e-posta tercihine bakılmaksızın kuyruğa yazılır.
                    DB::table('notifications')->insertOrIgnore([
                        [...$base, 'id' => Secrets::uuid(), 'channel' => 'in_app', 'scheduled_for' => $now, 'sent_at' => $now],
                        [...$base, 'id' => Secrets::uuid(), 'channel' => 'email', 'scheduled_for' => $now, 'sent_at' => null],
                    ]);

                    return 1;
                });
                if ($n >= $limit) {
                    return $n;
                }
            }
        }

        return $n;
    }
}
