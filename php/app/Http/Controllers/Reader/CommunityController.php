<?php

namespace App\Http\Controllers\Reader;

use App\Http\Controllers\Controller;
use App\Modules\Community\WorkshopService;
use App\Modules\Reader\ArchiveService;
use App\Modules\Works\LittlePensService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;

/**
 * Faz 2 okur ekranları (P7): O-16 arşiv, O-17 atölyeler, O-18 Küçük Kalemler ve velinin onay sayfası. Arşiv ve sergi
 * herkese açıktır; atölye kaydı giriş ister. Onay sayfası bağlantıdaki jetonla açılır (ekran listesinde yok).
 */
class CommunityController extends Controller
{
    public function __construct(private readonly ArchiveService $archive, private readonly WorkshopService $workshops,
        private readonly LittlePensService $littlePens) {}

    public function archivePage(Request $r)
    {
        $id = (string) $r->query('sezon', '');
        $cat = (string) $r->query('kategori', '');
        if ($id !== '' && ! Secrets::isUuid($id)) {
            throw ApiError::notFound();
        }

        return $this->page($r, 'reader.archive', ['d' => $this->archive->archive($id ?: null, Secrets::isUuid($cat) ? $cat : null)]);
    }

    public function workshopsPage(Request $r)
    {
        $s = $this->session($r);

        return $this->page($r, 'reader.workshops', ['d' => $this->workshops->list($s && $s->isMember() ? $s->accountId : null)]);
    }

    public function register(Request $r)
    {
        $s = $this->requireMember($r);
        $status = $this->workshops->register($s->accountId, (string) $r->input('id'));

        return redirect(href('O-17'))->with('qlm_notice', t('faz2.workshops.'.$status));
    }

    public function unregister(Request $r)
    {
        $s = $this->requireMember($r);
        $this->workshops->unregister($s->accountId, (string) $r->input('id'));

        return redirect(href('O-17'));
    }

    public function littlePensPage(Request $r)
    {
        $eser = $r->query('eser');

        return $this->page($r, 'reader.little-pens', ['d' => $this->archive->littlePens(is_string($eser) ? $eser : null)]);
    }

    private function viewerId(Request $r): ?string
    {
        $s = $this->session($r);

        return $s && $s->isMember() ? $s->accountId : null;
    }

    public function consentPage(Request $r, string $token)
    {
        return $this->page($r, 'reader.little-pen-consent', ['d' => $this->littlePens->consentPage($token, $this->viewerId($r)), 'token' => $token])
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }

    public function consent(Request $r, string $token)
    {
        $this->littlePens->decide($token, $r->input('approve') === 'yes', $this->viewerId($r));

        return redirect(href('O-18').'/onay/'.$token);
    }

    public function consentWithdraw(Request $r, string $token)
    {
        $me = $this->viewerId($r) ?? throw ApiError::unauthorized();
        $d = $this->littlePens->consentPage($token, $me);
        if (! $d['workId']) {
            throw ApiError::notFound();
        }
        $this->littlePens->withdraw($me, $d['workId']);

        return redirect(href('O-18').'/onay/'.$token);
    }
}
