<?php

namespace App\Modules\Works;

use App\Mail\Mailer;
use App\Modules\Admin\AdminBase;
use App\Modules\Community\Phase2Rules;
use App\Modules\Identity\IdentityUtil;
use App\Modules\Notify\NotifyService;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DefaultLanguage;
use App\Support\DocText;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * V-05 Küçük Kalemler gönderimi (B9; little-pens.service.ts). 10 yaşından küçük çocuğun hesabı yoktur: eser gönderenin
 * (doğrulanmış öğretmen ya da kendi çocuğu için onaylı veli) hesabında durur, okura yalnızca çocuğun rumuzu ve yaşı
 * görünür (reader_little_pens). Öğretmen gönderirse veliye onay bağlantısı gider; onay gelmeden eser denetime girmez.
 * Denetim pedagoji uzmanlığı olan editördedir.
 */
class LittlePensService
{
    public const GENRES = ['story', 'poem', 'letter', 'essay'];

    public function __construct(private readonly WorksBase $base, private readonly NotifyService $notify, private readonly Mailer $mailer) {}

    private function teacherOf(string $me): ?object
    {
        return DB::table('institution_members')->where('account_id', $me)->where('member_role', 'teacher')
            ->whereNotNull('approved_at')->whereNull('ended_at')->first(['institution_id']);
    }

    /** Hesap en az bir çocuk hesabı için onaylanmış veli mi (V-01). */
    private function provenGuardian(string $me): bool
    {
        return DB::table('guardian_links')->where('guardian_account_id', $me)->where('status', 'approved')->exists();
    }

    private function maxAge(string $me): int
    {
        return (int) DB::table('accounts')->join('regions', 'regions.code', '=', 'accounts.region_code')
            ->where('accounts.id', $me)->value('regions.min_account_age') - 1;
    }

    /** Velinin adresi hesaplardaki biçimle saklanır; gönderenin kendi adresi olamaz (onayı kendine gönderemez). */
    private function guardianContact(string $me, mixed $raw): string
    {
        $a = DB::table('accounts')->where('id', $me)->first(['email', 'phone', 'region_code']);
        $t = trim((string) $raw);
        $c = $t === '' ? null : (str_contains($t, '@') ? (IdentityUtil::isEmail($t) ? IdentityUtil::normalizeEmail($t) : null)
            : IdentityUtil::normalizePhone($t, $a->region_code));
        if (! $c) {
            throw ApiError::make(422, 'validation', t('api.littlePens.contact'), ['guardianContact' => t('api.littlePens.contactField')]);
        }
        if ($c === $a->email || $c === $a->phone) {
            throw ApiError::make(422, 'validation', t('api.littlePens.ownContact'), ['guardianContact' => t('api.littlePens.ownContactField')]);
        }

        return $c;
    }

    /** Süresi dolan veli onayları: eser denetime girmez, gönderene bildirilir. */
    public function expireStale(): void
    {
        $now = Clock::db();
        $rows = DB::table('little_pen_entries')->where('guardian_status', 'pending')->where('guardian_due_at', '<', $now)->get(['id', 'submitted_by', 'work_id']);
        foreach ($rows as $r) {
            $n = DB::table('little_pen_entries')->where('id', $r->id)->where('guardian_status', 'pending')
                ->update(['guardian_status' => 'expired', 'guardian_token_hash' => null]);
            if ($n) {
                $this->notify->notifyDecision($r->submitted_by, 'little_pens', ['change' => 'guardian_expired'], "little_pens:{$r->work_id}:expired");
            }
        }
    }

    public function page(string $me): array
    {
        $this->expireStale();
        $author = $this->base->author($me);
        $rows = DB::table('little_pen_entries as e')->join('works as w', 'w.id', '=', 'e.work_id')
            ->join('work_parts as p', fn ($j) => $j->on('p.work_id', '=', 'w.id')->where('p.part_no', 1))
            ->where('e.submitted_by', $me)->orderByDesc('e.created_at')->limit(100)
            ->get(['w.id', 'w.title', 'e.child_pen_name', 'e.child_age', 'e.guardian_status', 'e.withdrawn_at', 'e.created_at',
                'p.id as part_id', 'p.status as part_status']);
        $entries = [];
        foreach ($rows as $r) {
            $note = null;
            $text = null;
            $status = match (true) {
                $r->withdrawn_at !== null => 'withdrawn',
                $r->guardian_status === 'pending' => 'awaiting_guardian',
                $r->guardian_status !== 'approved' => 'guardian_declined',
                $r->part_status === 'published' => 'published',
                $r->part_status === 'rejected' => 'rejected',
                $r->part_status === 'changes_requested' => 'changes_requested',
                default => 'in_review',
            };
            if (in_array($status, ['rejected', 'changes_requested'], true)) {
                $d = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
                    ->join('part_revisions as v', 'v.id', '=', 's.revision_id')->where('s.part_id', $r->part_id)
                    ->orderByDesc('d.created_at')->first(['d.note_to_author', 'v.body']);
                $note = $d?->note_to_author;
                if ($status === 'changes_requested' && $d) {
                    $text = DocText::toText(json_decode($d->body, true));
                }
            }
            $entries[] = ['workId' => $r->id, 'title' => $r->title, 'childPenName' => $r->child_pen_name, 'childAge' => (int) $r->child_age,
                'status' => $status, 'note' => $note, 'createdAt' => Clock::parse($r->created_at), 'text' => $text];
        }
        $adult = $author['age'] >= 18;

        return ['teacher' => (bool) $this->teacherOf($me), 'adult' => $adult, 'guardian' => $adult && $this->provenGuardian($me),
            'maxAge' => $this->maxAge($me), 'genres' => self::GENRES, 'entries' => $entries];
    }

    /** Gövde: as (teacher|guardian), title, childPenName, childAge, genre, text, guardianContact?, ownWork. */
    public function submit(string $me, array $b): void
    {
        $author = $this->base->author($me);
        if ($author['status'] !== 'active' || $author['age'] < 18) {
            throw ApiError::make(403, 'forbidden', t('api.littlePens.adultOnly'));
        }
        $as = in_array($b['as'] ?? null, ['teacher', 'guardian'], true) ? $b['as'] : throw ApiError::make(422, 'validation',
            t('api.admin.validation'), ['as' => t('api.admin.fieldChoice')]);
        $title = trim((string) ($b['title'] ?? ''));
        $pen = trim((string) ($b['childPenName'] ?? ''));
        $text = trim((string) ($b['text'] ?? ''));
        $f = [];
        if (mb_strlen($title) < 1 || mb_strlen($title) > 120) {
            $f['title'] = t('api.admin.fieldLength', ['min' => 1, 'max' => 120]);
        }
        if (mb_strlen($pen) < 2 || mb_strlen($pen) > 40) {
            $f['childPenName'] = t('api.admin.fieldLength', ['min' => 2, 'max' => 40]);
        }
        if (mb_strlen($text) < 20 || mb_strlen($text) > 20000) {
            $f['text'] = t('api.admin.fieldLength', ['min' => 20, 'max' => 20000]);
        }
        if (! ctype_digit((string) ($b['childAge'] ?? '')) || (int) $b['childAge'] < 3) {
            $f['childAge'] = t('api.littlePens.ageField', ['max' => $this->maxAge($me)]);
        }
        if (($b['ownWork'] ?? false) !== true) {
            $f['ownWork'] = t('api.littlePens.ownWorkField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), $f);
        }
        $age = (int) $b['childAge'];
        // Velilik beyanla değil, platformda onaylanmış bir veli bağıyla kanıtlanır (Hocam'ın kararı)
        if ($as === 'guardian' && ! $this->provenGuardian($me)) {
            throw ApiError::make(403, 'guardian_unverified', t('api.littlePens.guardianUnverified'));
        }
        $teacher = $as === 'teacher' ? $this->teacherOf($me) : null;
        if ($as === 'teacher' && ! $teacher) {
            throw ApiError::make(403, 'teacher_unverified', t('api.littlePens.teacherUnverified'))->withGap('teacher_unverified');
        }
        $max = $this->maxAge($me);
        if ($age > $max) {
            throw ApiError::make(422, 'validation', t('api.littlePens.tooOld', ['min' => $max + 1]), ['childAge' => t('api.littlePens.ageField', ['max' => $max])]);
        }
        $genre = in_array($b['genre'] ?? null, self::GENRES, true) ? $b['genre']
            : throw ApiError::make(422, 'validation', t('api.littlePens.genre'), ['genre' => t('api.admin.fieldChoice')]);
        $contact = $as === 'teacher' ? $this->guardianContact($me, $b['guardianContact'] ?? null) : null;
        $doc = DocText::toDoc($text, $genre === 'poem' ? 'poetry' : 'prose');
        $token = $as === 'teacher' ? Secrets::newToken() : null;
        $days = Phase2Rules::of($this->base->currentSeason()['season']->rules ?? null)['littlePenGuardianDays'];
        $workId = DB::transaction(function () use ($me, $as, $teacher, $genre, $title, $pen, $age, $doc, $token, $days, $contact) {
            $workId = Secrets::uuid();
            DB::table('works')->insert(['id' => $workId, 'author_account_id' => $me, 'submitted_by_account_id' => $me,
                'institution_id' => $teacher?->institution_id, 'season_id' => null, 'category_id' => null, 'genre_code' => $genre,
                'level_code' => 'primary', 'section' => 'little_pens', 'language_code' => DefaultLanguage::code(), 'is_serial' => false,
                'title' => $title, 'is_noncompeting' => true, 'listed' => false]);
            $partId = Secrets::uuid();
            DB::table('work_parts')->insert(['id' => $partId, 'work_id' => $workId, 'part_no' => 1, 'is_final' => true,
                'draft_body' => json_encode($doc, JSON_UNESCAPED_UNICODE), 'draft_saved_at' => Clock::db()]);
            // Adres satır kimliğiyle şifrelenir; kimlik önceden üretilir ki kayıt tek adımda (CHECK ile) yazılsın
            $entryId = Secrets::uuid();
            DB::table('little_pen_entries')->insert(['id' => $entryId, 'work_id' => $workId, 'child_pen_name' => $pen, 'child_age' => $age,
                'submitted_by' => $me, 'submitter_kind' => $as, 'institution_id' => $teacher?->institution_id,
                'guardian_token_hash' => $token ? Secrets::sha256($token) : null, 'guardian_status' => $as === 'guardian' ? 'approved' : 'pending',
                'guardian_due_at' => $token ? Clock::db(Clock::now()->modify("+{$days} days")) : null,
                'guardian_decided_at' => $as === 'guardian' ? Clock::db() : null, 'own_work_declared_at' => Clock::db(),
                'guardian_contact_enc' => $contact ? FieldCrypto::encrypt($contact, $entryId) : null]);
            // Veli kendi çocuğu için gönderdiyse onay beyanla verilmiştir; eser hemen denetime girer
            if ($as === 'guardian') {
                $this->enqueue($partId, $doc, $me, 'new');
            }

            return $workId;
        });
        if ($token && $contact) {
            $link = rtrim((string) config('app.url'), '/').href('O-18').'/onay/'.$token;
            try {
                $this->mailer->send(str_contains($contact, '@') ? 'email' : 'phone', $contact, t('api.littlePens.mailSubject'),
                    t('api.littlePens.mailBody', ['title' => $title, 'link' => $link]));
            } catch (\Throwable $e) {
                Log::error("Veli onay bağlantısı gönderilemedi ({$workId}): ".$e->getMessage());
            }
        }
    }

    /** Gönderilen sürüm değişmez kayıttır; gönderim ön taramaya ve pedagoji uzmanı editöre gider. */
    private function enqueue(string $partId, array $doc, string $me, string $kind): void
    {
        $last = (int) DB::table('part_revisions')->where('part_id', $partId)->max('revision_no');
        $rev = Secrets::uuid();
        DB::table('part_revisions')->insert(['id' => $rev, 'part_id' => $partId, 'revision_no' => $last + 1,
            'kind' => $kind === 'new' ? 'original' : 'resubmission', 'body' => json_encode($doc, JSON_UNESCAPED_UNICODE),
            'body_text' => DocText::plain($doc), 'word_count' => DocText::words($doc), 'content_hash' => DocText::hash($doc), 'created_by' => $me,
            'created_at' => Clock::db()]);
        $rules = $this->base->currentSeason()['rules'] ?? [];
        $at = Clock::now();
        DB::table('submissions')->insert(['id' => Secrets::uuid(), 'part_id' => $partId, 'revision_id' => $rev, 'kind' => $kind,
            'language_code' => DefaultLanguage::code(), 'required_specialty' => 'pedagogy', 'submitted_at' => Clock::db($at),
            'target_at' => Clock::db($at->modify('+'.(int) ($rules['reviewTargetHours'] ?? 6).' hours')),
            'due_at' => Clock::db($at->modify('+'.(int) ($rules['reviewDueHours'] ?? 24).' hours'))]);
        DB::table('work_parts')->where('id', $partId)->update(['status' => 'submitted', 'first_submitted_at' => Clock::db($at), 'draft_body' => null]);
    }

    public function resubmit(string $me, string $workId, mixed $text): void
    {
        $text = trim((string) $text);
        if (mb_strlen($text) < 20 || mb_strlen($text) > 20000) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['text' => t('api.admin.fieldLength', ['min' => 20, 'max' => 20000])]);
        }
        DB::transaction(function () use ($me, $workId, $text) {
            $r = DB::table('little_pen_entries as e')->join('works as w', 'w.id', '=', 'e.work_id')
                ->join('work_parts as p', fn ($j) => $j->on('p.work_id', '=', 'w.id')->where('p.part_no', 1))
                ->where('e.work_id', Secrets::isUuid($workId) ? $workId : '')->where('e.submitted_by', $me)
                ->lockForUpdate()->first(['p.id as part_id', 'p.status', 'w.genre_code']) ?? throw ApiError::notFound();
            if ($r->status !== 'changes_requested') {
                throw ApiError::make(409, 'not_editable', t('api.littlePens.notEditable'));
            }
            $doc = DocText::toDoc($text, $r->genre_code === 'poem' ? 'poetry' : 'prose');
            $prev = DB::table('part_revisions')->where('part_id', $r->part_id)->orderByDesc('revision_no')->value('content_hash');
            if ($prev === DocText::hash($doc)) {
                throw ApiError::make(409, 'same_content', t('api.littlePens.sameContent'));
            }
            $this->enqueue($r->part_id, $doc, $me, 'resubmission');
        });
    }

    // ---------------------------------------------------------------- velinin onay sayfası
    private function byToken(string $token): object
    {
        $this->expireStale();
        if (! preg_match('/^[A-Za-z0-9_-]{20,64}$/', $token)) {
            throw ApiError::notFound();
        }

        return DB::table('little_pen_entries as e')->join('works as w', 'w.id', '=', 'e.work_id')
            ->join('work_parts as p', fn ($j) => $j->on('p.work_id', '=', 'w.id')->where('p.part_no', 1))
            ->leftJoin('institutions as i', 'i.id', '=', 'e.institution_id')->where('e.guardian_token_hash', Secrets::sha256($token))
            ->first(['e.id', 'e.work_id', 'e.child_pen_name', 'e.child_age', 'e.guardian_status', 'e.guardian_due_at', 'e.submitted_by',
                'e.guardian_contact_enc', 'e.guardian_account_id', 'e.withdrawn_at', 'w.title', 'i.name as institution', 'p.id as part_id', 'p.draft_body'])
            ?? throw ApiError::notFound();
    }

    public function consentPage(string $token, ?string $viewerId): array
    {
        $r = $this->byToken($token);
        $can = $viewerId && ! $r->withdrawn_at && $r->guardian_status === 'approved' && $r->guardian_account_id === $viewerId;
        $body = $r->draft_body ? json_decode($r->draft_body, true) : null;
        if (! $body) {
            // Onaydan sonra taslak gönderilmiş sürüme taşınır; sayfa ilk sürümü gösterir
            $body = json_decode((string) DB::table('part_revisions')->where('part_id', $r->part_id)->orderBy('revision_no')->value('body'), true);
        }

        return ['title' => $r->title, 'childPenName' => $r->child_pen_name, 'childAge' => (int) $r->child_age, 'institutionName' => $r->institution,
            'text' => DocText::toText($body ?: null), 'status' => $r->withdrawn_at ? 'withdrawn' : $r->guardian_status,
            'dueOn' => $r->guardian_due_at ? substr($r->guardian_due_at, 0, 10) : null, 'canWithdraw' => (bool) $can, 'workId' => $can ? $r->work_id : null];
    }

    /**
     * Onay bölgenin guardian_verification yöntemiyle: adult_account bölgede yalnızca bağlantının gittiği adresin sahibi
     * etkin yetişkin hesapla. Gönderen (öğretmen) hiçbir yöntemde onay veremez. Reddetmek oturumsuz da olur.
     */
    private function canApprove(object $r, ?string $viewerId): void
    {
        if ($viewerId === $r->submitted_by) {
            throw ApiError::make(403, 'forbidden', t('api.littlePens.submitterCannot'));
        }
        $method = DB::table('accounts')->join('regions', 'regions.code', '=', 'accounts.region_code')->where('accounts.id', $r->submitted_by)
            ->value('regions.guardian_verification');
        if ($method !== 'adult_account') {
            return;
        }
        $contact = FieldCrypto::decryptNullable($r->guardian_contact_enc, $r->id);
        $a = $viewerId ? DB::table('accounts')->where('id', $viewerId)->where('status', 'active')->first(['birth_date', 'email', 'phone']) : null;
        $ok = $a && $contact && ReaderBase::age($a->birth_date) >= 18 && ($a->email === $contact || $a->phone === $contact);
        if (! $ok) {
            throw ApiError::make(403, 'guardian_account_needed', t('api.littlePens.accountNeeded'));
        }
    }

    public function decide(string $token, bool $approve, ?string $viewerId): void
    {
        $r = $this->byToken($token);
        if ($approve) {
            $this->canApprove($r, $viewerId);
        }
        DB::transaction(function () use ($r, $approve, $viewerId, $token) {
            // Onayda bağlantı geçerli kalır: veli aynı sayfadan eseri sonradan yayından kaldırabilir
            $n = DB::table('little_pen_entries')->where('id', $r->id)->where('guardian_status', 'pending')
                ->update(['guardian_status' => $approve ? 'approved' : 'rejected', 'guardian_decided_at' => Clock::db(),
                    'guardian_token_hash' => $approve ? Secrets::sha256($token) : null, 'guardian_account_id' => $approve ? $viewerId : null]);
            if (! $n) {
                throw ApiError::make(409, 'already_answered', t('api.littlePens.alreadyAnswered'));
            }
            if ($approve) {
                $doc = $r->draft_body ? json_decode($r->draft_body, true) : null;
                if (! is_array($doc)) {
                    throw ApiError::make(409, 'missing_text', t('api.littlePens.missingText'));
                }
                $this->enqueue($r->part_id, $doc, $r->submitted_by, 'new');
            }
        });
        $this->notify->notifyDecision($r->submitted_by, 'little_pens', ['change' => $approve ? 'guardian_approved' : 'guardian_rejected', 'title' => $r->title],
            "little_pens:{$r->work_id}:guardian");
    }

    /**
     * Yayından kaldırma: eseri gönderen ya da onayı veren veli eseri sergiden kaldırır. Bekleyen gönderim iptal olur;
     * eser okunamaz, kayıtlar (sürümler, kararlar) değişmeden kalır.
     */
    public function withdraw(string $me, string $workId): void
    {
        if (! Secrets::isUuid($workId)) {
            throw ApiError::notFound();
        }
        DB::transaction(function () use ($me, $workId) {
            $e = DB::table('little_pen_entries as e')->join('works as w', 'w.id', '=', 'e.work_id')->where('e.work_id', $workId)
                ->lockForUpdate()->first(['e.id', 'e.submitted_by', 'e.guardian_account_id', 'e.withdrawn_at', 'w.status']);
            if (! $e || ($e->submitted_by !== $me && $e->guardian_account_id !== $me)) {
                throw ApiError::notFound();
            }
            if ($e->withdrawn_at || in_array($e->status, RetireService::GONE, true)) {
                throw ApiError::make(409, 'already_gone', t('api.littlePens.alreadyGone'));
            }
            $now = Clock::db();
            DB::table('little_pen_entries')->where('id', $e->id)->update(['withdrawn_at' => $now, 'withdrawn_by' => $me]);
            DB::table('works')->where('id', $workId)->update(['status' => 'withdrawn', 'withdrawn_at' => $now,
                'withdraw_reason' => t('api.littlePens.withdrawReason')]);
            DB::table('submissions')->whereIn('part_id', fn ($q) => $q->from('work_parts')->select('id')->where('work_id', $workId))
                ->whereIn('status', RetireService::OPEN_SUBMISSIONS)->update(['status' => 'cancelled']);
            DB::table('work_parts')->where('work_id', $workId)->whereIn('status', ['scheduled', 'submitted', 'screening', 'in_review', 'at_board'])
                ->update(['status' => 'draft', 'scheduled_for' => null]);
            AdminBase::audit($me, $e->submitted_by === $me ? 'author' : 'guardian', 'little_pens.withdraw', 'work', $workId);
        });
    }
}
