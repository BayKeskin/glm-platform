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
    /**
     * Liste ve üstünde açılan pencereler (Hocam, 2026-12-11): ?dil=yeni|<kod> dil formu, ?bolge=yeni|<KOD> bölge formu,
     * ?sil-dil=<kod> ve ?sil-bolge=<KOD> silme onayı. Pencere betiksiz çalışır; "Vazgeç" listeye döner.
     */
    public function languagesPage(Request $r)
    {
        $d = $this->langs()->page($this->staff($r, 'coordinator'));
        $q = fn (string $k, int $len) => mb_substr(trim((string) $r->query($k, '')), 0, $len);
        $lang = fn (string $c) => collect($d['languages'])->first(fn ($x) => $x['code'] === $c);
        $region = fn (string $c) => collect($d['regions'])->first(fn ($x) => $x['code'] === strtoupper($c));
        $modal = null;
        if (($c = $q('dil', 20)) !== '') {
            $item = $c === 'yeni' ? null : ($lang($c) ?? abort(404));
            $modal = ['kind' => 'language', 'item' => $item];
        } elseif (($c = $q('bolge', 4)) !== '') {
            // Açık bölgenin kuralları bu ekrandan değiştirilmez; pencere yalnız kapalı bölge için açılır.
            $item = $c === 'yeni' ? null : $region($c);
            if ($c !== 'yeni' && (! $item || $item['isOpen'])) {
                abort(404);
            }
            $modal = ['kind' => 'region', 'item' => $item];
        } elseif (($c = $q('sil-dil', 20)) !== '') {
            $modal = ['kind' => 'deleteLanguage', 'item' => $lang($c) ?? abort(404)];
        } elseif (($c = $q('sil-bolge', 4)) !== '') {
            $modal = ['kind' => 'deleteRegion', 'item' => $region($c) ?? abort(404)];
        }

        return $this->page($r, 'admin.languages', ['d' => $d, 'modal' => $modal,
            'timezones' => \DateTimeZone::listIdentifiers()]);
    }

    private function backToLanguages(?string $notice = null, array $query = [])
    {
        return redirect(href('K-07', [], $query))->with('k07_notice', $notice);
    }

    public function languageSave(Request $r)
    {
        $b = $r->only(['code', 'name', 'direction', 'searchConfig', 'wordCountMode', 'isDefault']);
        $this->langs()->saveLanguage($this->staff($r, 'coordinator'), $b);

        return $this->backToLanguages(t('faz2.languages.savedLanguage', ['name' => trim((string) ($b['name'] ?? ''))]));
    }

    public function languageDefault(Request $r)
    {
        $code = (string) $r->input('code');
        $this->langs()->setDefault($this->staff($r, 'coordinator'), $code);

        return $this->backToLanguages(t('faz2.languages.savedDefault'));
    }

    public function languageDelete(Request $r)
    {
        $name = $this->langs()->deleteLanguage($this->staff($r, 'coordinator'), (string) $r->input('code'));

        return $this->backToLanguages(t('faz2.languages.deletedLanguage', ['name' => $name]));
    }

    public function languageCheck(Request $r)
    {
        $code = (string) $r->input('code');
        $this->langs()->check($this->staff($r, 'coordinator'), $code, ['check' => $r->input('check'), 'note' => $r->input('note')]);

        return $this->backToLanguages(t('faz2.languages.savedCheck'), ['dil' => $code]);
    }

    public function languageOpen(Request $r)
    {
        $code = (string) $r->input('code');
        $this->langs()->open($this->staff($r, 'coordinator'), $code, (string) $r->input('target'));

        return $this->backToLanguages(t('faz2.languages.opened'));
    }

    public function regionSave(Request $r)
    {
        $this->langs()->saveRegion($this->staff($r, 'coordinator'), [...$r->only(['code', 'name', 'timezone', 'defaultLanguage', 'minAccountAge',
            'guardianUntilAge', 'penNameRequiredUntilAge', 'fullVoteMinAge', 'dataResidency', 'legalReviewedAt']), 'channels' => (array) $r->input('channels', [])]);

        return $this->backToLanguages(t('faz2.languages.savedRegion', ['name' => trim((string) $r->input('name'))]));
    }

    public function regionOpen(Request $r)
    {
        $this->langs()->openRegion($this->staff($r, 'coordinator'), (string) $r->input('code'));

        return $this->backToLanguages(t('faz2.languages.regionOpened'));
    }

    public function regionDelete(Request $r)
    {
        $name = $this->langs()->deleteRegion($this->staff($r, 'coordinator'), (string) $r->input('code'));

        return $this->backToLanguages(t('faz2.languages.deletedRegion', ['name' => $name]));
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
