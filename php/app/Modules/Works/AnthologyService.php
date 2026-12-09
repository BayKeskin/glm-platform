<?php

namespace App\Modules\Works;

use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * S-14 antoloji izni (E7, anthology.service.ts). İzin münhasır değildir ve yalnızca bu baskı içindir; baskıdan önce
 * geri alınabilir, basılmış antoloji kapsam dışıdır. 18 yaş altında yanıtı veli verir (V-03); çocuğun kitaptaki adı
 * rumuzudur. Yanıtlanmayan davet süre dolunca "yanıt alınamadı" olur; platformdaki yayın etkilenmez.
 */
class AnthologyService
{
    private function load(string $me, string $id): object
    {
        if (! Secrets::isUuid($id)) {
            throw ApiError::notFound();
        }
        Anthology::expireInvites();
        $r = DB::table('anthology_items as i')->join('anthologies as a', 'a.id', '=', 'i.anthology_id')
            ->join('works as w', 'w.id', '=', 'i.work_id')->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
            ->join('accounts as ac', 'ac.id', '=', 'w.author_account_id')
            ->where('i.id', $id)->where('w.author_account_id', $me)->whereNotNull('i.invited_at')
            ->first(['i.id', 'i.status', 'i.display_name', 'i.work_id', 'i.license_id', 'i.anthology_id', 'a.title as anthology_title', 'a.scope',
                'a.status as anthology_status', 'a.respond_by', 'w.title as work_title', 'p.pen_name', 'p.real_name', 'ac.birth_date'])
            ?? throw ApiError::notFound();
        $r->minor = ReaderBase::age($r->birth_date) < 18;

        return $r;
    }

    public function invitation(string $me, string $id): array
    {
        $r = $this->load($me, $id);

        return ['id' => $r->id, 'anthologyTitle' => $r->anthology_title, 'scope' => $r->scope, 'workTitle' => $r->work_title,
            'respondBy' => Clock::parse($r->respond_by), 'status' => $r->status, 'expired' => $r->status === 'no_response', 'minor' => $r->minor,
            'printed' => $r->anthology_status === 'printed', 'penName' => $r->pen_name,
            'realName' => $r->minor ? null : FieldCrypto::decryptNullable($r->real_name, $me), 'displayName' => $r->display_name];
    }

    /** Gövde: consent (bool), displayName (pen_name|real_name), contact (isteğe bağlı). */
    public function respond(string $me, string $id, array $b): void
    {
        $consent = $b['consent'] ?? null;
        if (! is_bool($consent)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['consent' => t('api.admin.fieldChoice')]);
        }
        $display = (string) ($b['displayName'] ?? 'pen_name');
        if (! in_array($display, ['pen_name', 'real_name'], true)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['displayName' => t('api.admin.fieldChoice')]);
        }
        $contact = trim((string) ($b['contact'] ?? ''));
        if (mb_strlen($contact) > 200) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['contact' => t('api.anthology.contactField')]);
        }
        $r = $this->load($me, $id);
        if ($r->minor) {
            throw ApiError::make(403, 'guardian_responds', t('api.anthology.guardianResponds'));
        }
        if ($r->status !== 'invited') {
            throw $r->status === 'no_response' ? ApiError::make(409, 'expired', t('api.anthology.expired'))
                : ApiError::make(409, 'already_answered', t('api.anthology.alreadyAnswered'));
        }
        if ($r->anthology_status === 'printed') {
            throw ApiError::make(409, 'printed', t('api.anthology.printedNoResponse'));
        }
        DB::transaction(function () use ($me, $r, $consent, $display, $contact) {
            $book = Anthology::lock($r->anthology_id);
            if ($book->respond_by && Clock::parse($book->respond_by) <= Clock::now()) {
                throw ApiError::make(409, 'expired', t('api.anthology.expired'));
            }
            $st = DB::table('anthology_items')->where('id', $r->id)->lockForUpdate()->value('status');
            if ($st !== 'invited') {
                throw ApiError::make(409, 'already_answered', t('api.anthology.alreadyAnsweredRefresh'));
            }
            if (! $consent) {
                DB::table('anthology_items')->where('id', $r->id)->update(['status' => 'declined', 'responded_at' => Clock::db(), 'responded_by' => $me]);

                return;
            }
            $real = FieldCrypto::decryptNullable($r->real_name, $me);
            if ($display === 'real_name' && ! $real) {
                throw ApiError::make(422, 'validation', t('api.anthology.realNameMissing'), ['displayName' => t('api.anthology.realNameField')]);
            }
            Anthology::grant(['itemId' => $r->id, 'workId' => $r->work_id, 'accountId' => $me, 'grantedBy' => $me,
                'displayName' => $display === 'real_name' ? $real : $r->pen_name, 'contact' => $contact !== '' ? $contact : null]);
        });
    }

    public function withdraw(string $me, string $id): void
    {
        $r = $this->load($me, $id);
        if ($r->status !== 'licensed') {
            throw ApiError::make(409, 'not_licensed', t('api.anthology.notLicensed'));
        }
        if ($r->anthology_status === 'printed') {
            throw ApiError::make(409, 'printed', t('api.anthology.printed'));
        }
        DB::transaction(function () use ($r) {
            Anthology::lock($r->anthology_id);
            $now = Clock::db();
            $n = DB::table('anthology_items')->where('id', $r->id)->where('status', 'licensed')->update(['status' => 'declined', 'withdrawn_at' => $now]);
            if (! $n) {
                throw ApiError::make(409, 'not_licensed', t('api.anthology.notLicensed'));
            }
            if ($r->license_id) {
                $consent = DB::table('content_licenses')->where('id', $r->license_id)->whereNull('revoked_at')->lockForUpdate()->value('consent_id');
                if ($consent) {
                    DB::table('content_licenses')->where('id', $r->license_id)->update(['revoked_at' => $now]);
                    DB::table('consents')->where('id', $consent)->update(['revoked_at' => $now]);
                }
            }
        });
    }
}
