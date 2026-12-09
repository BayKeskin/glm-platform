<?php

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Modules\Identity\ChildService;
use App\Modules\Identity\TeacherService;
use App\Modules\Works\LittlePensService;
use Illuminate\Http\Request;

/**
 * Faz 2 aile ve öğretmen ekranları (P7): V-02 çocuk etkinliği (veli), V-04 öğretmen kurum doğrulaması, V-05 Küçük
 * Kalemler gönderimi. Hepsi giriş ister; yetki serviste denetlenir (başkasının çocuğu 404).
 */
class FamilyController extends Controller
{
    public function __construct(private readonly ChildService $child, private readonly TeacherService $teacher,
        private readonly LittlePensService $littlePens) {}

    // ------------------------------------------------------------------ V-02
    public function child(Request $r, string $childId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'guardian.child', ['d' => $this->child->page($s->accountId, $childId), 'saved' => $r->query('kaydedildi')])
            ->header('Cache-Control', 'no-store, private');
    }

    public function childSettings(Request $r, string $childId)
    {
        $s = $this->requireMember($r);
        $this->child->saveSettings($s->accountId, $childId, ['dailyMinutes' => $r->input('dailyMinutes'), 'quietFrom' => $r->input('quietFrom'),
            'quietTo' => $r->input('quietTo'), 'commentsAllowed' => $r->input('commentsAllowed') === 'on']);

        return redirect(href('V-02', ['childId' => $childId], ['kaydedildi' => 1]));
    }

    public function childFreeze(Request $r, string $childId)
    {
        $s = $this->requireMember($r);
        $this->child->freeze($s->accountId, $childId, $r->input('frozen') === 'yes');

        return redirect(href('V-02', ['childId' => $childId]));
    }

    // ------------------------------------------------------------------ V-04
    public function teacherPage(Request $r)
    {
        $s = $this->requireMember($r);
        $q = trim((string) $r->query('q', ''));
        $found = mb_strlen($q) >= 2 && mb_strlen($q) <= 100 ? $this->teacher->search($q) : [];

        return $this->page($r, 'guardian.teacher', ['d' => $this->teacher->page($s->accountId), 'q' => $q, 'found' => $found]);
    }

    public function teacherApply(Request $r)
    {
        $s = $this->requireMember($r);
        $this->teacher->apply($s->accountId, $r->only(['institutionId', 'newName', 'newCity', 'position', 'evidenceKind', 'evidence']));

        return redirect(href('V-04'));
    }

    // ------------------------------------------------------------------ V-05
    public function submitPage(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'guardian.little-pens', ['d' => $this->littlePens->page($s->accountId), 'sent' => $r->query('gonderildi')]);
    }

    public function submit(Request $r)
    {
        $s = $this->requireMember($r);
        $this->littlePens->submit($s->accountId, [...$r->only(['as', 'title', 'childPenName', 'childAge', 'genre', 'text', 'guardianContact']),
            'ownWork' => $r->input('ownWork') === 'on']);

        return redirect(href('V-05', [], ['gonderildi' => 1]));
    }

    public function resubmit(Request $r)
    {
        $s = $this->requireMember($r);
        $this->littlePens->resubmit($s->accountId, (string) $r->input('workId'), $r->input('text'));

        return redirect(href('V-05', [], ['gonderildi' => 1]));
    }

    public function withdraw(Request $r)
    {
        $s = $this->requireMember($r);
        $this->littlePens->withdraw($s->accountId, (string) $r->input('workId'));

        return redirect(href('V-05'));
    }
}
