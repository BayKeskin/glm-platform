<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Works\CalendarService;
use App\Modules\Works\DraftService;
use App\Modules\Works\ReviewStatusService;
use App\Modules\Works\StudioService;
use App\Modules\Works\SubmitService;
use App\Modules\Works\WorksBase;
use App\Modules\Works\WorkStartWaitlist;
use App\Support\ApiError;
use App\Support\Fmt;
use App\Support\Secrets;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;

/**
 * Stüdyo yazımı: ana sayfa (S-01), eser başlatma (S-02), eser yönetimi (S-03), bölüm editörü (S-04),
 * gönderim onayı (S-05) ve takvim (S-08). Bütün ekranlar etkin ya da askıdaki hesaba açıktır; askıdaki hesabın
 * gönderemeyeceğine servis karar verir. Başkasının eseri 404 döner (varlığı sızmaz).
 */
class StudioController extends Controller
{
    public function __construct(private readonly StudioService $studio, private readonly DraftService $drafts,
        private readonly SubmitService $submits, private readonly CalendarService $calendars,
        private readonly WorksBase $base, private readonly ReviewStatusService $status,
        private readonly WorkStartWaitlist $waitlist) {}

    private static function workId(string $id): string
    {
        return Secrets::isUuid($id) ? $id : throw ApiError::notFound();
    }

    private static function partNo(string $no): int
    {
        return ctype_digit($no) && (int) $no >= 1 && (int) $no <= 10000 ? (int) $no : throw ApiError::notFound();
    }

    private static function on(Request $r, string $k): bool
    {
        return in_array($r->input($k), ['on', '1', 'true', 'yes'], true);
    }

    /** Tarayıcının yerel saat alanı (2027-03-13T09:00) programın saat diliminde yorumlanır. */
    private static function localTime(?string $v, string $tz): DateTimeImmutable
    {
        $d = $v && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v)
            ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v, new DateTimeZone($tz)) : false;
        if (! $d) {
            throw ApiError::make(422, 'validation', t('studio.errors.pickTime'), ['scheduledFor' => t('studio.errors.pickTimeField')]);
        }

        return $d->setTimezone(new DateTimeZone('UTC'));
    }

    // ------------------------------------------------------------------ S-01
    public function home(Request $r)
    {
        $s = $this->requireMember($r);

        $durum = $r->query('durum');

        return $this->page($r, 'studio.home', ['home' => $this->studio->home($s->accountId),
            'durum' => in_array($durum, ['cekildi', 'talep'], true) ? $durum : null,
            'requests' => $this->waitlist->open($s->accountId)]);
    }

    // ------------------------------------------------------------------ S-02
    public function wizard(Request $r)
    {
        $s = $this->requireMember($r);
        // Bekleme listesinden gelen davet: sihirbaz eski talebin seçimleriyle dolar (onaylar boş gelir).
        $requestId = is_string($r->query('talep')) ? $r->query('talep') : null;
        $prefill = session()->hasOldInput() ? null : $this->waitlist->prefill($s->accountId, $requestId);
        if ($prefill !== null) {
            $old = [];
            foreach ($prefill as $k => $v) {
                $old[$k] = match (true) {
                    $k === 'priorAward' => $v ? 'yes' : 'no',
                    is_bool($v) => $v ? 'on' : null,
                    default => $v === null ? null : (string) $v,
                };
            }
            // Yalnızca bu istek için: sonraki sayfaya taşınmaz.
            session()->now('_old_input', array_filter($old, fn ($v) => $v !== null));
        }

        return $this->page($r, 'studio.wizard', ['o' => $this->studio->options($s->accountId),
            'requestId' => $prefill !== null ? $requestId : (is_string(old('requestId')) ? old('requestId') : null)]);
    }

    public function create(Request $r)
    {
        $s = $this->requireMember($r);
        $ep = trim((string) $r->input('estimatedParts', ''));
        try {
            $id = $this->studio->create($s->accountId, [
                'section' => (string) $r->input('section', ''),
                'path' => $r->input('path') === 'free' ? 'free' : 'theme',
                'genre' => (string) $r->input('genre', ''),
                'level' => (string) $r->input('level', ''),
                'language' => (string) $r->input('language', ''),
                'title' => mb_substr((string) $r->input('title', ''), 0, 1000),
                'synopsis' => mb_substr((string) $r->input('synopsis', ''), 0, 5000),
                'estimatedParts' => $ep === '' ? null : (ctype_digit($ep) ? (int) $ep : -1),
                'pace' => $r->input('pace') === 'alternate' ? 'alternate' : 'daily',
                'aiSpellcheck' => self::on($r, 'aiSpellcheck'),
                'aiIdeation' => self::on($r, 'aiIdeation'),
                'aiOther' => self::on($r, 'aiOther'),
                'aiGenerated' => self::on($r, 'aiGenerated'),
                'aiDetail' => mb_substr((string) $r->input('aiDetail', ''), 0, 2000),
                'priorAward' => $r->input('priorAward') === 'yes',
                'originalConfirmed' => self::on($r, 'originalConfirmed'),
                'licenseConsent' => self::on($r, 'licenseConsent'),
                'rulesConsent' => self::on($r, 'rulesConsent'),
                'questionReuse' => self::on($r, 'questionReuse'),
                'noncompeting' => self::on($r, 'noncompeting'),
                'requestId' => Secrets::isUuid((string) $r->input('requestId', '')) ? (string) $r->input('requestId') : null,
            ]);
        } catch (ApiError $e) {
            // Dilde yeterli editör yok: talep bekleme listesine yazıldı; bu bir hata değil, bilgilendirmedir.
            if ($e->errorCode === 'language_waitlisted') {
                return redirect(href('S-01'))->with('qlm_notice', $e->getMessage());
            }
            throw $e;
        }

        return redirect(href('S-04', ['workId' => $id, 'partNo' => 1]));
    }

    // ------------------------------------------------------------------ S-03
    public function work(Request $r, string $workId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.work', ['w' => $this->studio->work($s->accountId, self::workId($workId)),
            'durum' => $r->query('durum')]);
    }

    public function patch(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $workId = self::workId($workId);
        $b = ['synopsis' => mb_substr((string) $r->input('synopsis', ''), 0, 5000),
            'aiSpellcheck' => self::on($r, 'aiSpellcheck'), 'aiIdeation' => self::on($r, 'aiIdeation'),
            'aiOther' => self::on($r, 'aiOther'), 'aiDetail' => mb_substr((string) $r->input('aiDetail', ''), 0, 2000)];
        if ($r->has('estimatedParts')) {
            $ep = trim((string) $r->input('estimatedParts'));
            if ($ep !== '') {
                $b['estimatedParts'] = ctype_digit($ep) ? (int) $ep : -1;
            }
        }
        $this->studio->patch($s->accountId, $workId, $b);

        return redirect(href('S-03', ['workId' => $workId]))->with('qlm_notice', t('ui.saved'))->with('qlm_form', 'work');
    }

    // ------------------------------------------------------------------ S-04
    public function editor(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $state = $this->drafts->state($s->accountId, self::workId($workId), self::partNo($partNo));
        $q = trim(mb_substr((string) $r->query('kaynak', ''), 0, 100));
        $hits = mb_strlen($q) >= 2 && $state['mode'] === 'prose' && ! $state['readOnly']
            ? DraftService::scripture($q, $state['work']->language_code) : null;

        return $this->page($r, 'studio.editor', ['e' => $state, 'preview' => $r->query('onizleme') === '1',
            'scriptureQ' => $q, 'hits' => $hits]);
    }

    /** Taslak kaydı: editor.js otomatik kaydı JSON ister; betiksiz form kaydedip editöre ya da gönderime döner. */
    public function save(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $workId = self::workId($workId);
        $no = self::partNo($partNo);
        $res = $this->drafts->save($s->accountId, $workId, $no, ['title' => $r->input('title'),
            'text' => (string) $r->input('text', ''), 'baseVersion' => $r->input('baseVersion')]);
        if ($r->expectsJson()) {
            return response()->json(['version' => $res['version'], 'savedAt' => $res['savedAt']->format(DATE_ATOM),
                'savedLabel' => t('studio.editor.savedAt', ['time' => Fmt::dateTime($res['savedAt'], 'd MMMM HH:mm')]),
                'words' => $res['words'], 'lines' => $res['lines']]);
        }
        $go = $r->input('go');
        if ($go === 'send' || $go === 'schedule') {
            return redirect(href('S-05', ['workId' => $workId, 'partNo' => $no], $go === 'schedule' ? ['mod' => 'zamanla'] : []));
        }

        return redirect(href('S-04', ['workId' => $workId, 'partNo' => $no], $go === 'preview' ? ['onizleme' => '1'] : []))
            ->with('qlm_notice', t('ui.saved'))->with('qlm_form', 'editor');
    }

    public function remove(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $workId = self::workId($workId);
        $this->drafts->remove($s->accountId, $workId, self::partNo($partNo));

        return redirect(href('S-03', ['workId' => $workId]));
    }

    // ------------------------------------------------------------------ S-05
    public function check(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $c = $this->submits->check($s->accountId, self::workId($workId), self::partNo($partNo));

        return $this->page($r, 'studio.submit', ['c' => $c, 'preferSchedule' => $r->query('mod') === 'zamanla']);
    }

    public function submit(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $workId = self::workId($workId);
        $no = self::partNo($partNo);
        if (! self::on($r, 'authorConfirmed')) {
            throw ApiError::make(422, 'validation', t('api.submit.authorConfirmed'), ['authorConfirmed' => t('api.submit.confirmField')]);
        }
        $at = $r->input('mode') === 'schedule'
            ? self::localTime($r->input('scheduledFor'), $this->base->timezone()) : null;
        $res = $this->submits->submit($s->accountId, $workId, $no, ['scheduledFor' => $at,
            'isFinal' => self::on($r, 'isFinal'), 'confirmFinal' => self::on($r, 'confirmFinal')]);

        return redirect(href('S-03', ['workId' => $workId], ['durum' => $res['status'] === 'scheduled' ? 'zamanlandi' : 'gonderildi']));
    }

    // ------------------------------------------------------------------ S-08
    public function calendar(Request $r, string $workId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.calendar', ['c' => $this->calendars->calendar($s->accountId, self::workId($workId))]);
    }

    public function reschedule(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $workId = self::workId($workId);
        $at = self::localTime($r->input('scheduledFor'), $this->base->timezone());
        $this->submits->reschedule($s->accountId, $workId, self::partNo($partNo), $at);

        return redirect(href('S-08', ['workId' => $workId]))->with('qlm_notice', t('ui.saved'))->with('qlm_form', 'schedule-'.$partNo);
    }

    public function cancelSchedule(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $workId = self::workId($workId);
        $this->submits->cancelSchedule($s->accountId, $workId, self::partNo($partNo));

        return redirect(href('S-08', ['workId' => $workId]));
    }

    // ------------------------------------------------------------------ S-06
    public function reviewStatus(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.review', ['v' => $this->status->status($s->accountId, self::workId($workId), self::partNo($partNo))]);
    }

    public function withdraw(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $workId = self::workId($workId);
        try {
            $this->submits->withdraw($s->accountId, $workId, self::partNo($partNo));
        } catch (ApiError $e) {
            // Editör incelemeye başladıysa geri alınamaz: eser sayfasına dönülür (TS: 409 yutulur).
            if ($e->status !== 409) {
                throw $e;
            }
        }

        return redirect(href('S-03', ['workId' => $workId]));
    }

    // ------------------------------------------------------------------ S-07
    public function typoForm(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.typo', ['v' => $this->status->typoFix($s->accountId, self::workId($workId), self::partNo($partNo)), 'preview' => null]);
    }

    /** "Farkı gör" yalnızca farkı gösterir (betiksiz önizleme); "Gönder" düzeltmeyi denetime yollar. */
    public function typoSubmit(Request $r, string $workId, string $partNo)
    {
        $s = $this->requireMember($r);
        $workId = self::workId($workId);
        $no = self::partNo($partNo);
        $text = (string) $r->input('text', '');
        if ($r->input('onizle')) {
            $v = $this->status->typoFix($s->accountId, $workId, $no);
            $p = $this->status->previewTypo($s->accountId, $workId, $no, $text);

            return $this->page($r, 'studio.typo', ['v' => $v, 'text' => $text,
                'preview' => $p]);
        }
        $this->status->submitTypoFix($s->accountId, $workId, $no, $text);

        return redirect(href('S-03', ['workId' => $workId]));
    }
}
