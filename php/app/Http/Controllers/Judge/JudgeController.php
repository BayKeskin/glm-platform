<?php

namespace App\Http\Controllers\Judge;

use App\Http\Controllers\Controller;
use App\Modules\Judging\DeclarationService;
use App\Modules\Judging\JudgeService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Fmt;
use Illuminate\Http\Request;

/**
 * Hakem paneli (J-01…J-05). Görev yoksa ekran "bulunamadı" olur. Metin yalnızca kimliksiz görünümden gelir;
 * yazar, rumuz, okur puanı ve yorum hiçbir yerde yoktur (mimari sınaması bu dizini de tarar).
 */
class JudgeController extends Controller
{
    public function __construct(private readonly DeclarationService $declaration, private readonly JudgeService $judge) {}

    private function me(Request $r): string
    {
        $s = $this->requireMember($r);
        $v = $this->viewer($r);
        if (! $v || ! $v->has('judge')) {
            throw ApiError::notFound();
        }

        return $s->accountId;
    }

    private static function code(string $code): string
    {
        return preg_match('/^[A-Z]{2}-\d{4}$/', $code) ? $code : throw ApiError::notFound();
    }

    private static function stage(Request $r): ?string
    {
        return $r->input('asama') === 'final' ? 'final' : null;
    }

    // ------------------------------------------------------------------ J-01
    public function declaration(Request $r)
    {
        $me = $this->me($r);
        $q = trim((string) $r->query('q', ''));
        $found = mb_strlen($q) >= 2 && mb_strlen($q) <= 60 ? $this->declaration->search($me, $q) : [];

        return $this->page($r, 'judging.declaration', ['d' => $this->declaration->page($me), 'q' => $q, 'found' => $found]);
    }

    public function sign(Request $r)
    {
        $me = $this->me($r);
        $conflicts = [];
        for ($i = 0; $i < 5; $i++) {
            $pen = trim((string) $r->input("pen_{$i}", ''));
            if ($pen !== '') {
                $conflicts[] = ['penName' => $pen, 'reason' => $r->input("reason_{$i}")];
            }
        }
        $this->declaration->sign($me, ['conflicts' => $conflicts, 'noOtherConflict' => $r->input('noOtherConflict') === 'on',
            'confidentiality' => $r->input('confidentiality') === 'on']);

        return redirect(href('J-02'));
    }

    // ------------------------------------------------------------------ J-02
    public function home(Request $r)
    {
        $d = $this->judge->home($this->me($r));
        if (! $d['signed']) {
            return redirect(href('J-01'));
        }

        return $this->page($r, 'judging.home', ['d' => $d]);
    }

    // ------------------------------------------------------------------ J-03
    public function work(Request $r, string $blindCode)
    {
        $me = $this->me($r);
        $w = $this->judge->work($me, self::code($blindCode), self::stage($r));

        return $this->page($r, 'judging.work', ['w' => $w, 'saved' => (bool) $r->query('kaydedildi')]);
    }

    /** Aynı form iki düğme taşır: "Taslağı kaydet" (intent=draft) ve "Puanı gönder". */
    public function score(Request $r, string $blindCode)
    {
        $me = $this->me($r);
        $code = self::code($blindCode);
        $stage = self::stage($r);
        $body = $r->only(['themeFit', 'accuracy', 'literaryValue', 'originality', 'readerImpact', 'depth', 'plot', 'accuracyErrorNote', 'rationale', 'committeeNote']);
        $body = [...$body, 'seriousAccuracyError' => $r->input('seriousAccuracyError') === 'on', 'shareWithAuthor' => $r->input('shareWithAuthor') === 'on'];
        if ($r->input('intent') === 'draft') {
            $this->judge->draft($me, $code, $body, $stage);

            return redirect(href('J-03', ['blindCode' => $code], ['asama' => $stage, 'kaydedildi' => 1]));
        }
        $this->judge->submit($me, $code, $body, $stage);

        return redirect($stage === 'final' ? href('J-05') : href('J-02'));
    }

    /** Not kâğıdı (notes.js): tek notu açar, günceller ya da siler; yanıtta notun kimliği ve kayıt saati. */
    public function note(Request $r, string $blindCode)
    {
        $me = $this->me($r);
        $id = $r->input('id');
        $id = is_string($id) && preg_match('/^[0-9a-f-]{36}$/i', $id) ? strtolower($id) : null;
        $num = fn ($k) => is_numeric($r->input($k)) ? (int) $r->input($k) : null;
        $saved = $this->judge->note($me, self::code($blindCode), self::stage($r), $id, $num('start'), $num('end'),
            (string) $r->input('excerpt', ''), (string) $r->input('note', ''), (bool) $r->input('remove'));

        return response()->json(['id' => $saved, 'savedLabel' => t('notes.savedAt', ['time' => Fmt::dateTime(Clock::now(), 'HH:mm')])]);
    }

    // ------------------------------------------------------------------ J-04
    public function recusePage(Request $r, string $blindCode)
    {
        $me = $this->me($r);

        return $this->page($r, 'judging.recuse', ['w' => $this->judge->work($me, self::code($blindCode))]);
    }

    public function recuse(Request $r, string $blindCode)
    {
        $this->judge->recuse($this->me($r), self::code($blindCode), ['reason' => $r->input('reason'), 'note' => $r->input('note')]);

        return redirect(href('J-02'));
    }

    // ------------------------------------------------------------------ J-05
    public function final(Request $r)
    {
        return $this->page($r, 'judging.final', ['rounds' => $this->judge->final($this->me($r))]);
    }

    public function minutes(Request $r)
    {
        $this->judge->minutes($this->me($r), (string) $r->input('roundId'), $r->input('noAward') === 'on');

        return redirect(href('J-05'));
    }
}
