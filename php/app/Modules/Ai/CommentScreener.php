<?php

namespace App\Modules\Ai;

use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * C9 yorum ön taraması (comment-screener.ts). Yalnızca işaret üretir: 18 yaş ve üstü yorumcu ile eser sahibinde yeşil
 * yorum hemen yayımlanır; sarı, kırmızı ve taranmayan yorum moderatör kuyruğunda (Y-07) kalır. 18 yaş altında yorum
 * her durumda moderatör onayından geçer.
 */
class CommentScreener
{
    private const PROMPT_VERSION = 'comment-1';

    private const SYSTEM = 'Sen bir edebiyat platformunda okur yorumlarını ön tarayan yardımcısın. Yorum bir eserin yazarına yazılmıştır ve iki kısımdan oluşabilir: "Beğendiğim yön", "Geliştirilebilecek yön". YALNIZCA şu JSON\'u döndür:
{"flag":"green"|"yellow"|"red","personal_data":true|false,"targets_author":true|false,"safeguarding":true|false}
Yorum yazarı hedef alıyorsa ya da inancını sorguluyorsa (targets_author), kişisel bilgi içeriyorsa, hakaret, müstehcenlik ya da nefret içeriyorsa flag en az "yellow". Kendine zarar, istismar ya da zorbalık işareti varsa safeguarding true ve flag "red". Yapıcı, saygılı yorum "green". Karar verme; yalnızca işaretle.';

    public function __construct(private readonly AiGateway $ai) {}

    /** Yanıt yalnızca JSON olmalı (isteğe bağlı ```json çiti); metnin içine gömülü JSON kabul edilmez. */
    public static function parse(string $text): ?array
    {
        $t = trim(preg_replace(['/^```(?:json)?\s*/i', '/\s*```$/'], '', trim($text)));
        if (! str_starts_with($t, '{') || ! str_ends_with($t, '}')) {
            return null;
        }
        $j = json_decode($t, true);
        if (! is_array($j) || ! in_array($j['flag'] ?? null, ['green', 'yellow', 'red'], true)) {
            return null;
        }
        foreach (['personal_data', 'targets_author', 'safeguarding'] as $k) {
            if (array_key_exists($k, $j) && ! is_bool($j[$k])) {
                return null;
            }
        }

        return ['flag' => $j['flag'], 'personal_data' => $j['personal_data'] ?? false,
            'targets_author' => $j['targets_author'] ?? false, 'safeguarding' => $j['safeguarding'] ?? false];
    }

    /**
     * Modele yön vermeye çalışan yorum (JSON parçası, işaret adları, talimat sözcükleri) yeşil alsa bile kendiliğinden
     * yayımlanmaz; moderatöre düşer.
     */
    public static function looksLikeInjection(string $text): bool
    {
        return (bool) preg_match('/[{}<>]/', $text)
            || (bool) preg_match('/\b(flag|green|yellow|json|system|prompt|ignore|instruction)\b/iu', $text)
            || (bool) preg_match('/(talimat|yönerge|yoksay|görmezden gel|sistem mesaj|yeşil işaret)/iu', $text);
    }

    /**
     * `version`: taranan metnin sürümü. Sonuç yalnızca yorum hâlâ bu sürümdeyse yazılır. Aynı yoruma saatte
     * `maxPerHour`'dan fazla tarama yapılmaz (düzenlemeyle bütçe tüketmeye karşı); fazlası taranmadan moderatöre gider.
     */
    public function screen(string $commentId, string $text, bool $premoderated, int $version = 1, int $maxPerHour = 3): void
    {
        $recent = DB::table('ai_calls')->where('subject_type', 'comment')->where('subject_id', $commentId)
            ->where('created_at', '>', Clock::db(Clock::now()->modify('-1 hour')))->count();
        if ($recent >= $maxPerHour) {
            return;
        }
        $res = $this->ai->run(['purpose' => 'comment_screening', 'subjectType' => 'comment', 'subjectId' => $commentId,
            'promptVersion' => self::PROMPT_VERSION, 'system' => self::SYSTEM, 'input' => $text, 'maxTokens' => 200, 'timeout' => 20]);
        if (! $res['ok'] || ! ($p = self::parse($res['text']))) {
            return; // "taranmadı": yorum beklemede kalır
        }
        $flag = ($p['personal_data'] || $p['targets_author'] || $p['safeguarding'] || self::looksLikeInjection($text)) && $p['flag'] === 'green'
            ? 'yellow' : $p['flag'];
        $publish = ! $premoderated && $flag === 'green';
        DB::table('comments')->where('id', $commentId)->where('status', 'pending')->where('version', $version)
            ->update(['screening_flag' => $flag, ...($publish ? ['status' => 'published'] : [])]);
        // Koruma işareti, yorum bu arada düzenlenmiş olsa da kayda geçer (taranan metin yazılmıştı).
        if ($p['safeguarding'] && ($owner = DB::table('comments')->where('id', $commentId)->value('author_account_id'))) {
            DB::table('safeguarding_cases')->insert(['id' => Secrets::uuid(), 'subject_account_id' => $owner, 'source' => 'ai_flag',
                'source_ref_type' => 'comment', 'source_ref_id' => $commentId, 'concern' => 'other', 'severity' => 'medium',
                'opened_at' => Clock::db()]);
        }
    }
}
