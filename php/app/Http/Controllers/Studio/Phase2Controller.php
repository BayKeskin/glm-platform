<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Works\AnthologyService;
use App\Modules\Works\ApplicationsService;
use Illuminate\Http\Request;

/**
 * Stüdyo Faz 2 (P7): S-12 Yazarlar Bölümü ve terfi başvurusu, S-14 antoloji izni. Giriş ister; başkasının başvurusu
 * ya da daveti 404 (serviste denetlenir).
 */
class Phase2Controller extends Controller
{
    public function __construct(private readonly ApplicationsService $apps, private readonly AnthologyService $anthology) {}

    // ------------------------------------------------------------------ S-12
    public function applyPage(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.apply', ['d' => $this->apps->page($s->accountId), 'sent' => $r->query('gonderildi')]);
    }

    public function apply(Request $r)
    {
        $s = $this->requireMember($r);
        [$craft, $target] = array_pad(explode(':', (string) $r->input('craftTarget', ''), 2), 2, '');
        $this->apps->apply($s->accountId, ['craft' => $craft, 'target' => $target, 'renewal' => $r->input('renewal') === 'on',
            'resume' => (string) $r->input('resume', ''), 'publications' => ApplicationsService::publications((string) $r->input('publications', '')),
            'sample' => (string) $r->input('sample', ''), 'truth' => $r->input('truth') === 'on']);

        return redirect(href('S-12', [], ['gonderildi' => 1]));
    }

    public function withdraw(Request $r)
    {
        $s = $this->requireMember($r);
        $this->apps->withdraw($s->accountId, (string) $r->input('id', ''));

        return redirect(href('S-12'));
    }

    // ------------------------------------------------------------------ S-14
    public function anthologyPage(Request $r, string $invitationId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.anthology', ['d' => $this->anthology->invitation($s->accountId, $invitationId)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function anthologyRespond(Request $r, string $invitationId)
    {
        $s = $this->requireMember($r);
        $c = $r->input('consent');
        $this->anthology->respond($s->accountId, $invitationId, ['consent' => $c === 'yes' ? true : ($c === 'no' ? false : null),
            'displayName' => (string) $r->input('displayName', 'pen_name'), 'contact' => (string) $r->input('contact', '')]);

        return redirect(href('S-14', ['invitationId' => $invitationId]));
    }

    public function anthologyWithdraw(Request $r, string $invitationId)
    {
        $s = $this->requireMember($r);
        $this->anthology->withdraw($s->accountId, $invitationId);

        return redirect(href('S-14', ['invitationId' => $invitationId]));
    }
}
