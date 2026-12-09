<?php

namespace App\Modules\Judging;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Notify\NotifyService;
use App\Modules\Reader\ReaderBase;
use App\Modules\Works\Anthology;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DocText;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * K-11'deki antoloji seçimi (E7, anthology-admin.service.ts). Koordinatör sezonun ödüllü eserlerinden seçer; her
 * yazara ayrı ve açık izin sorulur (S-14), 18 yaş altında veliye (V-03). İzin verilen eserler dizgi için düz metin
 * olarak dışa aktarılır (platformdaki yayımlanmış sürüm). Baskıya girince izin artık geri alınamaz.
 */
class AnthologyAdminService
{
    private const LIVE = ['active', 'completed', 'incomplete'];

    public function __construct(private readonly AdminBase $admin, private readonly NotifyService $notify) {}

    private function coord(string $me): string
    {
        return $this->admin->need($me, 'coordinator')['role'];
    }

    private function awarded(string $seasonId)
    {
        return DB::table('awards as a')->join('works as w', 'w.id', '=', 'a.work_id')->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
            ->where('a.season_id', $seasonId)->whereNull('a.revoked_at')->whereNotNull('a.announced_at')->whereIn('w.status', self::LIVE);
    }

    public function page(string $me, string $seasonId): array
    {
        $this->coord($me);
        $s = $this->admin->season($seasonId);
        Anthology::expireInvites();
        $books = DB::table('anthologies')->where('season_id', $s->id)->orderBy('created_at')->get();
        $items = DB::table('anthology_items as i')->join('anthologies as a', 'a.id', '=', 'i.anthology_id')->join('works as w', 'w.id', '=', 'i.work_id')
            ->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')->join('accounts as ac', 'ac.id', '=', 'w.author_account_id')
            ->where('a.season_id', $s->id)->orderBy('i.sort_order')
            ->get(['i.id', 'i.anthology_id', 'i.status', 'i.display_name', 'w.title', 'p.pen_name', 'ac.birth_date']);

        return [
            'anthologies' => $books->map(fn ($b) => ['id' => $b->id, 'title' => $b->title, 'scope' => $b->scope, 'status' => $b->status,
                'respondBy' => Clock::parse($b->respond_by),
                'items' => $items->where('anthology_id', $b->id)->map(fn ($i) => ['itemId' => $i->id, 'workTitle' => $i->title, 'penName' => $i->pen_name,
                    'status' => $i->status, 'displayName' => $i->display_name, 'minor' => ReaderBase::age($i->birth_date) < 18])->values()->all()])->all(),
            'candidates' => $this->awarded($s->id)->orderBy('w.title')->get(['w.id', 'w.title', 'p.pen_name', 'a.kind'])
                ->map(fn ($c) => ['workId' => $c->id, 'title' => $c->title, 'penName' => $c->pen_name, 'kind' => $c->kind])->all(),
        ];
    }

    /** Gövde: title, scope (isteğe bağlı), respondBy (DateTimeImmutable), workIds (uuid dizisi). */
    public function create(string $me, string $seasonId, array $b): void
    {
        $role = $this->coord($me);
        $s = $this->admin->season($seasonId);
        $title = Check::text($b['title'] ?? null, 'title', 2, 200);
        $scope = Check::optText($b['scope'] ?? null, 'scope', 2000);
        $due = $b['respondBy'] ?? null;
        if (! $due instanceof DateTimeImmutable) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['respondBy' => t('api.anthologyAdmin.dueField')]);
        }
        if ($due <= Clock::now()) {
            throw ApiError::make(422, 'validation', t('api.anthologyAdmin.duePast'), ['respondBy' => t('api.anthologyAdmin.dueField')]);
        }
        $ids = array_values(array_unique(array_filter((array) ($b['workIds'] ?? []), fn ($v) => is_string($v))));
        if (! $ids || count($ids) > 200 || array_filter($ids, fn ($v) => ! Secrets::isUuid($v))) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['workIds' => t('api.anthologyAdmin.worksField')]);
        }
        $works = $this->awarded($s->id)->join('accounts as ac', 'ac.id', '=', 'w.author_account_id')->whereIn('w.id', $ids)->distinct()
            ->get(['w.id', 'w.title', 'w.author_account_id', 'ac.birth_date']);
        if ($works->count() !== count($ids)) {
            throw ApiError::make(422, 'validation', t('api.anthologyAdmin.notAwarded'), ['workIds' => t('api.anthologyAdmin.worksField')]);
        }
        $notices = [];
        DB::transaction(function () use ($me, $role, $s, $title, $scope, $due, $works, &$notices) {
            $aid = Secrets::uuid();
            DB::table('anthologies')->insert(['id' => $aid, 'season_id' => $s->id, 'title' => $title, 'scope' => $scope, 'status' => 'licensing',
                'respond_by' => Clock::db($due), 'created_by' => $me, 'created_at' => Clock::db()]);
            foreach ($works->values() as $i => $w) {
                $item = Secrets::uuid();
                DB::table('anthology_items')->insert(['id' => $item, 'anthology_id' => $aid, 'work_id' => $w->id, 'status' => 'invited',
                    'sort_order' => $i, 'invited_at' => Clock::db()]);
                if (ReaderBase::age($w->birth_date) < 18) {
                    // 18 yaş altında izni veli verir (V-03)
                    $link = DB::table('guardian_links')->where('child_account_id', $w->author_account_id)->where('status', 'approved')
                        ->orderByDesc('decided_at')->first(['id', 'guardian_account_id']);
                    if ($link) {
                        $req = Secrets::uuid();
                        DB::table('guardian_requests')->insert(['id' => $req, 'link_id' => $link->id, 'kind' => 'anthology', 'subject_type' => 'anthology_item',
                            'subject_id' => $item, 'detail' => $title.': '.$w->title, 'due_at' => Clock::db($due), 'created_at' => Clock::db()]);
                        DB::table('anthology_items')->where('id', $item)->update(['guardian_request_id' => $req]);
                        if ($link->guardian_account_id) {
                            $notices[] = [$link->guardian_account_id, $item, $w->title];
                        }
                    }
                } else {
                    $notices[] = [$w->author_account_id, $item, $w->title];
                }
            }
            AdminBase::audit($me, $role, 'anthology.create', 'anthology', $aid, ['new' => ['title' => $title, 'works' => $works->count(),
                'respondBy' => $due->format(DATE_ATOM)]]);
        });
        foreach ($notices as [$acc, $item, $workTitle]) {
            $this->notify->notifyDecision($acc, 'anthology', ['invitationId' => $item, 'workTitle' => $workTitle, 'anthology' => $title], "anthology:$item:$acc");
        }
    }

    private function book(string $id): object
    {
        return DB::table('anthologies')->where('id', AdminBase::uuid($id))->first() ?? throw ApiError::notFound();
    }

    public function printed(string $me, string $id): void
    {
        $role = $this->coord($me);
        $a = $this->book($id);
        if ($a->status === 'printed') {
            return;
        }
        DB::transaction(function () use ($me, $role, $a) {
            if (! DB::table('anthologies')->where('id', $a->id)->where('status', '!=', 'printed')->update(['status' => 'printed', 'printed_at' => Clock::db()])) {
                return;
            }
            // Baskıdan sonra yanıtlanmamış davet antolojiye girmez.
            DB::table('anthology_items')->where('anthology_id', $a->id)->where('status', 'invited')->update(['status' => 'no_response']);
            AdminBase::audit($me, $role, 'anthology.printed', 'anthology', $a->id);
        });
    }

    /** @return array{filename:string, content:string} */
    public function export(string $me, string $id): array
    {
        $role = $this->coord($me);
        $a = $this->book($id);
        $rows = DB::table('anthology_items as i')->join('works as w', 'w.id', '=', 'i.work_id')
            ->join('work_parts as p', fn ($j) => $j->on('p.work_id', '=', 'w.id')->where('p.status', '=', 'published'))
            ->join('part_revisions as r', 'r.id', '=', 'p.published_revision_id')
            ->where('i.anthology_id', $a->id)->where('i.status', 'licensed')
            // İzinden sonra kaldırılan ya da yarışmadan çıkarılan eser dizgiye girmez.
            ->whereIn('w.status', self::LIVE)->orderBy('i.sort_order')->orderBy('p.part_no')
            ->get(['i.id', 'i.display_name', 'w.title', 'p.part_no', 'p.title as part_title', 'r.body']);
        $out = ['# '.$a->title, ''];
        $current = '';
        foreach ($rows as $r) {
            if ($r->id !== $current) {
                $current = $r->id;
                array_push($out, '## '.$r->title, (string) $r->display_name, '');
            }
            if ($r->part_title) {
                array_push($out, '### '.$r->part_no.'. '.$r->part_title, '');
            }
            array_push($out, DocText::toText(json_decode((string) $r->body, true) ?: null), '');
        }
        DB::transaction(function () use ($me, $role, $a) {
            if ($a->status === 'licensing') {
                DB::table('anthologies')->where('id', $a->id)->update(['status' => 'exported']);
            }
            AdminBase::audit($me, $role, 'anthology.export', 'anthology', $a->id);
        });

        return ['filename' => 'antoloji-'.substr($a->id, 0, 8).'.md', 'content' => implode("\n", $out)];
    }
}
