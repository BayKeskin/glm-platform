<?php

namespace App\Modules\Community;

use App\Modules\Admin\Check;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Atölyede taslak ve özet paylaşımı ile yapılandırılmış geri bildirim (Taslak 4). Yalnızca atölyeye kayıtlı hesaplar
 * paylaşır, okur ve geri bildirim verir; kayıtlar zaman damgalıdır ve dışarı aktarma ya da kopyalama yolu yoktur.
 * Geri bildirim üç alandır: beğenilen yön, geliştirilebilecek yön, öneri. Hesap sahibi kendi taslağına geri bildirim veremez.
 * Çocukların grup atölyeleri zaten kayıt altındadır (WorkshopService); metin yalnızca bu gruba görünür.
 */
class WorkshopFeedbackService
{
    private function member(string $workshopId, string $accountId): void
    {
        $ok = DB::table('workshop_registrations')->where('workshop_id', $workshopId)->where('account_id', $accountId)->where('status', 'registered')->exists();
        if (! $ok) {
            throw ApiError::make(403, 'workshop_not_member', t('api.workshop.notMember'))->withGap('workshop_member');
        }
    }

    /** @return string taslağın numarası */
    public function share(string $me, string $workshopId, mixed $kind, mixed $body): string
    {
        $this->member($workshopId, $me);
        $kind = Check::enum($kind, 'kind', ['draft', 'synopsis']);
        $body = Check::text($body, 'body', 20, 20000);
        $id = Secrets::uuid();
        DB::table('workshop_drafts')->insert(['id' => $id, 'workshop_id' => $workshopId, 'author_account_id' => $me, 'kind' => $kind, 'body' => $body]);

        return $id;
    }

    /** Grubun taslakları; her biri, bu hesabın geri bildirim verip vermediğiyle. */
    public function drafts(string $me, string $workshopId): array
    {
        $this->member($workshopId, $me);

        return DB::table('workshop_drafts as d')->join('profiles as p', 'p.account_id', '=', 'd.author_account_id')
            ->where('d.workshop_id', $workshopId)->orderBy('d.created_at')
            ->get(['d.id', 'd.kind', 'd.body', 'd.created_at', 'd.author_account_id', 'p.pen_name'])
            ->map(fn ($d) => [
                'id' => $d->id, 'kind' => $d->kind, 'body' => $d->body, 'createdAt' => $d->created_at, 'author' => $d->pen_name,
                'mine' => $d->author_account_id === $me,
                'given' => DB::table('workshop_feedback')->where('draft_id', $d->id)->where('reviewer_account_id', $me)->exists(),
            ])->all();
    }

    public function give(string $me, string $draftId, mixed $liked, mixed $improve, mixed $suggestion): string
    {
        $d = DB::table('workshop_drafts')->where('id', $draftId)->first(['workshop_id', 'author_account_id']) ?? throw ApiError::notFound();
        $this->member($d->workshop_id, $me);
        if ($d->author_account_id === $me) {
            throw ApiError::make(403, 'workshop_own_draft', t('api.workshop.ownDraft'));
        }
        $row = ['liked' => Check::text($liked, 'liked', 3, 4000), 'improve' => Check::text($improve, 'improve', 3, 4000), 'suggestion' => Check::text($suggestion, 'suggestion', 3, 4000)];
        $id = Secrets::uuid();
        try {
            DB::table('workshop_feedback')->insert(['id' => $id, 'draft_id' => $draftId, 'reviewer_account_id' => $me] + $row);
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'workshop_feedback_once', t('api.workshop.feedbackOnce'));
        }

        return $id;
    }

    /** Taslağın sahibi, kendi taslağına gelen geri bildirimleri okur. */
    public function received(string $me, string $draftId): array
    {
        $d = DB::table('workshop_drafts')->where('id', $draftId)->where('author_account_id', $me)->exists();
        if (! $d) {
            throw ApiError::notFound();
        }

        return DB::table('workshop_feedback')->where('draft_id', $draftId)->orderBy('created_at')->get(['liked', 'improve', 'suggestion', 'created_at'])
            ->map(fn ($f) => (array) $f)->all();
    }
}
