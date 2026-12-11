<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Admin\AnalyticsService;
use App\Modules\Admin\Check;
use App\Modules\Admin\LanguagesService;
use App\Modules\Community\WorkshopService;
use Illuminate\Http\Request;

/** Yönetim paneli, P7 (Faz 2): dil ve bölge (K-07), analiz (K-16), atölyeler (K-18). Yalnız koordinatör. */
class Phase2AdminController extends AdminController
{
    private function langs(): LanguagesService
    {
        return app(LanguagesService::class);
    }

    private function analytics(): AnalyticsService
    {
        return app(AnalyticsService::class);
    }

    private function workshops(): WorkshopService
    {
        return app(WorkshopService::class);
    }

    // ------------------------------------------------------------------ K-07
    public function languagesPage(Request $r)
    {
        $d = $this->langs()->page($this->staff($r, 'coordinator'));
        // ?bolge=TR: kapalı bölgenin kayıtlı kuralları forma dolar; hukuk tarihi girilirken yaş kuralları varsayılana dönmesin.
        $code = strtoupper(mb_substr((string) $r->query('bolge', ''), 0, 2));
        $edit = collect($d['regions'])->first(fn ($x) => $x['code'] === $code && ! $x['isOpen']);

        return $this->page($r, 'admin.languages', ['d' => $d, 'edit' => $edit, 'saved' => $r->query('kayit')]);
    }

    private function backToLanguages()
    {
        return redirect(href('K-07', [], ['kayit' => 1]));
    }

    public function languageSave(Request $r)
    {
        $this->langs()->saveLanguage($this->staff($r, 'coordinator'), $r->only(['code', 'name', 'direction', 'searchConfig', 'wordCountMode']));

        return $this->backToLanguages();
    }

    public function languageCheck(Request $r)
    {
        $this->langs()->check($this->staff($r, 'coordinator'), (string) $r->input('code'), ['check' => $r->input('check'), 'note' => $r->input('note')]);

        return $this->backToLanguages();
    }

    public function languageOpen(Request $r)
    {
        $this->langs()->open($this->staff($r, 'coordinator'), (string) $r->input('code'), (string) $r->input('target'));

        return $this->backToLanguages();
    }

    public function regionSave(Request $r)
    {
        $this->langs()->saveRegion($this->staff($r, 'coordinator'), [...$r->only(['code', 'name', 'timezone', 'defaultLanguage', 'minAccountAge',
            'guardianUntilAge', 'penNameRequiredUntilAge', 'fullVoteMinAge', 'dataResidency', 'legalReviewedAt']), 'channels' => (array) $r->input('channels', [])]);

        return $this->backToLanguages();
    }

    public function regionOpen(Request $r)
    {
        $this->langs()->openRegion($this->staff($r, 'coordinator'), (string) $r->input('code'));

        return $this->backToLanguages();
    }

    // ------------------------------------------------------------------ K-16
    private static function analyticsQuery(Request $r): array
    {
        $q = [];
        foreach (['sezon', 'from', 'to', 'by'] as $k) {
            $v = $r->query($k);
            $q[$k] = is_string($v) && $v !== '' ? mb_substr($v, 0, 40) : null;
        }

        return $q;
    }

    public function analyticsPage(Request $r)
    {
        $q = self::analyticsQuery($r);

        return $this->page($r, 'admin.analytics', ['d' => $this->analytics()->page($this->staff($r, 'coordinator'), $q), 'sezon' => $q['sezon']]);
    }

    private static function download(array $f, string $type)
    {
        return response($f['content'], 200, ['content-type' => $type.'; charset=utf-8',
            'content-disposition' => 'attachment; filename="'.$f['filename'].'"', 'cache-control' => 'no-store']);
    }

    public function analyticsExport(Request $r)
    {
        return self::download($this->analytics()->export($this->staff($r, 'coordinator'), self::analyticsQuery($r)), 'text/csv');
    }

    public function questionsExport(Request $r)
    {
        return self::download($this->analytics()->exportQuestions($this->staff($r, 'coordinator')), 'text/csv');
    }

    // ------------------------------------------------------------------ K-18
    public function workshopsPage(Request $r)
    {
        return $this->page($r, 'admin.workshops', ['d' => $this->workshops()->admin($this->staff($r, 'coordinator'))]);
    }

    private function backToWorkshops()
    {
        return redirect(href('K-18'));
    }

    public function workshopCreate(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $this->workshops()->create($me, [...$r->only(['title', 'description', 'language', 'genre', 'minAge', 'maxAge', 'hostId', 'durationMinutes',
            'capacity', 'joinUrl']), 'startsAt' => Check::optDateTime($r->input('startsAt'), 'startsAt', $this->programTz())]);

        return $this->backToWorkshops();
    }

    public function workshopCancel(Request $r)
    {
        $this->workshops()->cancel($this->staff($r, 'coordinator'), (string) $r->input('id'), $r->input('reason'));

        return $this->backToWorkshops();
    }

    public function workshopRecording(Request $r)
    {
        $this->workshops()->recording($this->staff($r, 'coordinator'), (string) $r->input('id'), $r->input('url'));

        return $this->backToWorkshops();
    }

    public function workshopAttendance(Request $r)
    {
        $this->workshops()->attendance($this->staff($r, 'coordinator'), (string) $r->input('id'), $r->input('accountId'), $r->input('attended') === 'yes');

        return $this->backToWorkshops();
    }

    public function workshopComplete(Request $r)
    {
        $this->workshops()->complete($this->staff($r, 'coordinator'), (string) $r->input('id'));

        return $this->backToWorkshops();
    }
}
