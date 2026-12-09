<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Admin\Check;
use App\Modules\Protection\AuditLogService;
use App\Modules\Protection\CopyrightService;
use App\Modules\Protection\DataRequestsService;
use App\Modules\Protection\SafeguardingService;
use App\Modules\Protection\SanctionsService;
use App\Support\Clock;
use Illuminate\Http\Request;

/**
 * Yönetim paneli, P5: koruma vakaları (K-12), veri talepleri ve telif (K-13), yaptırımlar (K-14), denetim kaydı (K-15).
 * Koruma ekranına her erişim kayda yazılır (servis); kişisel veri dosyası ve dışa aktarma indirilirken önbelleğe alınmaz.
 */
class ProtectionController extends AdminController
{
    // ------------------------------------------------------------------ K-12
    public function safeguarding(Request $r)
    {
        $me = $this->staff($r, 'safeguarding_officer');
        $case = $r->query('vaka');

        // Notlar ve çocuk verisi: tarayıcı ya da ara sunucu önbelleğine alınmaz.
        return $this->page($r, 'admin.safeguarding', ['d' => app(SafeguardingService::class)->page($me, is_string($case) && $case !== '' ? self::id($case) : null),
            'saved' => $r->query('kayit')])->header('Cache-Control', 'no-store');
    }

    private function toCase(string $id)
    {
        return redirect(href('K-12', [], ['vaka' => $id, 'kayit' => 1]));
    }

    public function claim(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'safeguarding_officer');
        app(SafeguardingService::class)->claim($me, self::id($caseId));

        return $this->toCase($caseId);
    }

    public function caseUpdate(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'safeguarding_officer');
        app(SafeguardingService::class)->update($me, self::id($caseId), ['severity' => $r->input('severity'), 'notes' => $r->input('notes'),
            'guardianIsConcern' => $r->input('guardianIsConcern') === 'on']);

        return $this->toCase($caseId);
    }

    /** Tarih boşsa şimdi; değilse programın saat diliminde yerel giriş. */
    private function at(Request $r, string $field): \DateTimeImmutable
    {
        return Check::optDateTime($r->input('at') ?: null, $field, $this->programTz()) ?? Clock::now();
    }

    public function contact(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'safeguarding_officer');
        app(SafeguardingService::class)->guardianContact($me, self::id($caseId), ['contactedAt' => $this->at($r, 'contactedAt'), 'note' => $r->input('note')]);

        return $this->toCase($caseId);
    }

    public function refer(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'safeguarding_officer');
        app(SafeguardingService::class)->refer($me, self::id($caseId), ['referredAt' => $this->at($r, 'referredAt'), 'note' => $r->input('note')]);

        return $this->toCase($caseId);
    }

    public function freeze(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'safeguarding_officer');
        app(SafeguardingService::class)->freeze($me, self::id($caseId), ['reason' => $r->input('reason')]);

        return $this->toCase($caseId);
    }

    public function close(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'safeguarding_officer');
        app(SafeguardingService::class)->close($me, self::id($caseId), ['kind' => $r->input('kind'), 'reason' => $r->input('reason')]);

        return $this->toCase($caseId);
    }

    // ------------------------------------------------------------------ K-13
    public function data(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'data_officer', 'coordinator', 'ustad');
        $d = app(DataRequestsService::class)->list($me);

        return $this->page($r, 'admin.data', ['d' => [...$d, 'claims' => app(CopyrightService::class)->list()], 'saved' => $r->query('kayit')]);
    }

    private function toData()
    {
        return redirect(href('K-13', [], ['kayit' => 1]));
    }

    public function prepare(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        app(DataRequestsService::class)->prepare($me, self::id($r->input('id')));

        return $this->toData();
    }

    /** Veri dosyası indirme: kişisel veri; önbelleğe alınmaz, ek olarak iner. */
    public function download(Request $r, string $requestId)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        $f = app(DataRequestsService::class)->download($me, self::id($requestId));

        return response($f['content'], 200, ['Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$f['filename'].'"', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function resolve(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        app(DataRequestsService::class)->resolve($me, self::id($r->input('id')), ['result' => $r->input('result'), 'note' => $r->input('note')]);

        return $this->toData();
    }

    public function removeWork(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        app(DataRequestsService::class)->removeWork($me, self::id($r->input('id')), ['note' => $r->input('note')]);

        return $this->toData();
    }

    public function erase(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        app(DataRequestsService::class)->erase($me, self::id($r->input('id')), ['note' => $r->input('note'), 'confirm' => true]);

        return $this->toData();
    }

    public function askAuthor(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        app(CopyrightService::class)->askAuthor($me, self::id($r->input('id')));

        return $this->toData();
    }

    public function explanation(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        app(CopyrightService::class)->explanation($me, self::id($r->input('id')), ['text' => $r->input('text')]);

        return $this->toData();
    }

    public function decide(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        app(CopyrightService::class)->decide($me, self::id($r->input('id')), ['decision' => $r->input('decision'), 'note' => $r->input('note')]);

        return $this->toData();
    }

    public function forward(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        app(CopyrightService::class)->forward($me, self::id($r->input('id')), ['note' => $r->input('note')]);

        return $this->toData();
    }

    // ------------------------------------------------------------------ K-14
    public function sanctions(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'data_officer', 'legal_officer');
        $hesap = $r->query('hesap');

        return $this->page($r, 'admin.sanctions', ['d' => app(SanctionsService::class)->page($me, is_string($hesap) ? $hesap : null),
            'hesap' => is_string($hesap) ? $hesap : '', 'canApply' => $this->viewer($r)->has('coordinator', 'ustad', 'data_officer'), 'saved' => $r->query('kayit')]);
    }

    public function apply(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'data_officer');
        app(SanctionsService::class)->apply($me, $r->only(['penName', 'kind', 'reasonCode', 'reason', 'workId', 'boardCaseId', 'days']));

        return redirect(href('K-14', [], ['hesap' => (string) $r->input('penName'), 'kayit' => 1]));
    }

    public function lift(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'data_officer');
        app(SanctionsService::class)->lift($me, self::id($r->input('id')), ['reason' => $r->input('reason')]);
        $h = $r->input('hesap');

        return redirect(href('K-14', [], ['hesap' => is_string($h) ? $h : null, 'kayit' => 1]));
    }

    // ------------------------------------------------------------------ K-15
    public function auditLog(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'data_officer', 'legal_officer');

        return $this->page($r, 'admin.audit', ['d' => app(AuditLogService::class)->page($me, $r->query())]);
    }

    public function auditExport(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'data_officer', 'legal_officer');
        $f = app(AuditLogService::class)->export($me, $r->query());

        return response($f['content'], 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$f['filename'].'"',
            'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Export-Truncated' => $f['truncated'] ? '1' : '0']);
    }
}
