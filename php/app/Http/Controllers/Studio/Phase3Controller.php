<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Check;
use App\Modules\Works\ContributorsService;
use App\Modules\Works\CritiqueService;
use App\Modules\Works\MediaService;
use App\Modules\Works\TranslationService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;

/**
 * Stüdyo Faz 3 (P8): S-16 çeviri, S-17 medya, S-18 eleştirmen masası, S-19 ortak yazarlar, S-20 ortak eser davetleri ve
 * eser yazarının eleştiriye yanıtı. Giriş ister; başkasının eseri ya da kaydı 404 (serviste denetlenir).
 */
class Phase3Controller extends Controller
{
    public function __construct(private readonly TranslationService $translations, private readonly MediaService $media,
        private readonly CritiqueService $critiques, private readonly ContributorsService $contributors) {}

    private static function id(mixed $v): string
    {
        return Secrets::isUuid($v) ? $v : throw ApiError::notFound();
    }

    // ------------------------------------------------------------------ S-16
    public function translationPage(Request $r, string $workId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.translation', ['d' => $this->translations->page($s->accountId, $workId)]);
    }

    public function grant(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        if ($r->input('consent') !== 'on') {
            throw ApiError::make(422, 'consent', t('api.translation.consent'), ['consent' => t('api.translation.consentField')]);
        }
        $langs = array_values(array_filter((array) $r->input('languages', []), fn ($v) => is_string($v) && preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $v)));
        $this->translations->grant($s->accountId, $workId, ['languages' => $langs, 'allowMachine' => $r->input('allowMachine') === 'on']);

        return redirect(href('S-16', ['workId' => $workId]));
    }

    public function revoke(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $this->translations->revoke($s->accountId, $workId, Check::enum($r->input('onRevoke'), 'onRevoke', ['keep', 'remove']));

        return redirect(href('S-16', ['workId' => $workId]));
    }

    public function claim(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        if ($r->input('accept') !== 'on') {
            throw ApiError::make(422, 'consent', t('api.translation.accept'), ['accept' => t('api.translation.consentField')]);
        }
        $lang = (string) $r->input('language', '');
        if (! preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $lang)) {
            throw ApiError::make(422, 'validation', t('api.translation.pickLanguage'));
        }
        $id = $this->translations->claim($s->accountId, ['workId' => self::id($r->input('workId')), 'language' => $lang,
            'machine' => $r->input('machine') === 'on', 'title' => Check::text($r->input('title'), 'title', 1, 200)]);

        return redirect(href('S-03', ['workId' => $id]));
    }

    public function release(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $this->translations->release($s->accountId, self::id($r->input('claimId')));

        return redirect(href('S-16', ['workId' => $workId]));
    }

    // ------------------------------------------------------------------ S-17
    public function mediaPage(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.media', ['d' => $this->media->page($s->accountId)]);
    }

    public function mediaLink(Request $r)
    {
        $s = $this->requireMember($r);
        $this->media->link($s->accountId, ['workId' => self::id($r->input('workId')), 'url' => Check::https($r->input('url'), 'url'),
            'altText' => Check::text($r->input('altText'), 'altText', 3, 500), 'durationSeconds' => Check::optInt($r->input('durationSeconds'), 'durationSeconds', 1, 36000),
            'thirdParty' => $r->input('thirdParty') === 'on', 'persons' => $r->input('persons') === 'on']);

        return redirect(href('S-17'));
    }

    public function mediaMove(Request $r)
    {
        $s = $this->requireMember($r);
        $this->media->move($s->accountId, self::id($r->input('id')), Check::enum($r->input('dir'), 'dir', ['up', 'down']));

        return redirect(href('S-17'));
    }

    public function mediaRemove(Request $r)
    {
        $s = $this->requireMember($r);
        $this->media->remove($s->accountId, self::id($r->input('id')));

        return redirect(href('S-17'));
    }

    public function mediaAttach(Request $r)
    {
        $s = $this->requireMember($r);
        [$work, $part] = array_pad(explode(':', (string) $r->input('target', ''), 2), 2, '');
        $this->media->attach($s->accountId, self::id($r->input('id')), self::id($work), Check::int($part, 'target', 1, 10000),
            Check::optText($r->input('caption'), 'caption', 300));

        return redirect(href('S-17'));
    }

    public function mediaDetach(Request $r)
    {
        $s = $this->requireMember($r);
        $this->media->detach($s->accountId, self::id($r->input('id')), self::id($r->input('workId')), Check::int($r->input('partNo'), 'partNo', 1, 10000));

        return redirect(href('S-17'));
    }

    /** O-06, S-17: dosya baytları. Yayımlanmışsa herkese, değilse sahibine; tarayıcı içeriği yorumlamaz. */
    public function mediaFile(Request $r, string $mediaId)
    {
        $f = $this->media->file($this->session($r)?->accountId, self::id($mediaId));

        return response()->file($f['path'], ['Content-Type' => $f['mime'], 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    // ------------------------------------------------------------------ S-18
    public function critiquePage(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.critique', ['d' => $this->critiques->desk($s->accountId)]);
    }

    public function critiqueCreate(Request $r)
    {
        $s = $this->requireMember($r);
        $this->critiques->create($s->accountId, ['workId' => self::id($r->input('workId')), 'title' => Check::text($r->input('title'), 'title', 3, 200),
            'body' => Check::text($r->input('body'), 'body', 100, 20000)]);

        return redirect(href('S-18'));
    }

    public function critiqueEdit(Request $r)
    {
        $s = $this->requireMember($r);
        $id = self::id($r->input('id'));
        $this->critiques->edit($s->accountId, $id, Check::text($r->input('title'), 'title', 3, 200), Check::text($r->input('body'), 'body', 100, 20000));

        return redirect(href('S-18'));
    }

    public function critiqueSubmit(Request $r)
    {
        $s = $this->requireMember($r);
        $this->critiques->submit($s->accountId, self::id($r->input('id')));

        return redirect(href('S-18'));
    }

    public function critiqueReply(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $this->critiques->reply($s->accountId, self::id($r->input('critiqueId')), Check::text($r->input('body'), 'body', 10, 3000));

        return redirect(href('O-05', ['workId' => $workId]));
    }

    // ------------------------------------------------------------------ S-19
    public function contributorsPage(Request $r, string $workId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.coauthors', ['d' => $this->contributors->page($s->accountId, $workId)]);
    }

    /** Yüzde (iki ondalık) → baz puan. */
    private static function bp(mixed $v, string $field): int
    {
        return (int) round(Check::num($v, $field, 0, 100) * 100);
    }

    public function invite(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $lead = $r->input('leadRole');
        $this->contributors->invite($s->accountId, $workId, ['penName' => Check::text($r->input('penName'), 'penName', 2, 40),
            'role' => Check::enum($r->input('role'), 'role', ContributorsService::ROLES), 'shareBp' => self::bp($r->input('share'), 'share'),
            'leadRole' => $lead ? Check::enum($lead, 'leadRole', ContributorsService::ROLES) : null]);

        return redirect(href('S-19', ['workId' => $workId]));
    }

    public function shares(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $shares = [];
        foreach ($r->all() as $k => $v) {
            if (str_starts_with($k, 'share_') && Secrets::isUuid(substr($k, 6))) {
                $shares[substr($k, 6)] = self::bp($v, $k);
            }
        }
        // Sorumlu yazarın payı kalandır
        $page = $this->contributors->page($s->accountId, $workId);
        foreach ($page['rows'] as $row) {
            if ($row['isLead']) {
                $shares[$row['accountId']] = 10000 - array_sum(array_diff_key($shares, [$row['accountId'] => 0]));
            }
        }
        $this->contributors->shares($s->accountId, $workId, $shares);

        return redirect(href('S-19', ['workId' => $workId]));
    }

    public function removeContributor(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $this->contributors->remove($s->accountId, $workId, self::id($r->input('accountId')));

        return redirect(href('S-19', ['workId' => $workId]));
    }

    // ------------------------------------------------------------------ S-20
    public function invitationsPage(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.coauthor-invites', ['d' => $this->contributors->mine($s->accountId)]);
    }

    public function accept(Request $r)
    {
        $s = $this->requireMember($r);
        if ($r->input('consent') !== 'on') {
            throw ApiError::make(422, 'consent', t('api.contrib.consent'), ['consent' => t('api.translation.consentField')]);
        }
        $this->contributors->accept($s->accountId, self::id($r->input('workId')), Check::int($r->input('shareBp'), 'shareBp', 0, 10000));

        return redirect(href('S-20'));
    }

    public function decline(Request $r)
    {
        $s = $this->requireMember($r);
        $this->contributors->decline($s->accountId, self::id($r->input('workId')));

        return redirect(href('S-20'));
    }

    public function leave(Request $r)
    {
        $s = $this->requireMember($r);
        $this->contributors->leaveSelf($s->accountId, self::id($r->input('workId')));

        return redirect(href('S-20'));
    }
}
