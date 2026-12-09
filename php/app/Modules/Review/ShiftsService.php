<?php

namespace App\Modules\Review;

use App\Modules\Admin\AdminBase;
use App\Modules\Community\Phase2Rules;
use App\Modules\Notify\NotifyService;
use App\Modules\Works\StudioRules;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Y-11 vardiya çizelgesi (F3, shifts.service.ts). Koordinatör haftalık çizelgeyi girer (sabah, öğle, akşam; saatler
 * sezon kuralında). Boş vardiya uyarıdır; hafta sonu hiç editör yoksa kırmızı uyarı. Editör hasta ya da izinliyse
 * devir talebi yazar; koordinatör yedek çağırır. Vardiyası başlayan editörde belirli süre işlem yoksa koordinatöre
 * bildirim gider (görev). Çizelge kuyruğu kısıtlamaz.
 */
class ShiftsService
{
    public const SLOTS = ['morning', 'noon', 'evening'];

    public function __construct(private readonly ReviewBase $base, private readonly NotifyService $notify) {}

    /** @return array{tz:string, rules:array} */
    private function ctx(): array
    {
        $sid = $this->base->season()['id'];

        return ['tz' => DB::table('programs')->where('slug', config('qlm.default_program'))->value('timezone') ?? 'Europe/Istanbul',
            'rules' => Phase2Rules::of($sid ? DB::table('seasons')->where('id', $sid)->value('rules') : null)];
    }

    /** @return array{0:string, 1:string} */
    public static function slotSpan(array $rules, string $slot): array
    {
        return match ($slot) {
            'morning' => $rules['shiftMorning'], 'noon' => $rules['shiftNoon'], default => $rules['shiftEvening'],
        };
    }

    /** Etkin editörler ve dil kapsamları ('*' bütün diller). @return array<string, array{penName:string, languages:list<string>, specialties:list<string>}> */
    private function editors(): array
    {
        $now = Clock::db();
        $rows = DB::table('staff_roles as r')->join('accounts as a', 'a.id', '=', 'r.account_id')->join('profiles as p', 'p.account_id', '=', 'r.account_id')
            ->where('r.role', 'editor')->whereNull('r.revoked_at')->where('a.status', 'active')
            ->where(fn ($q) => $q->whereNull('r.valid_until')->orWhere('r.valid_until', '>', $now))
            ->orderBy('p.pen_name')->get(['r.account_id', 'r.language_code', 'r.specialties', 'p.pen_name']);
        $by = [];
        foreach ($rows as $r) {
            $e = $by[$r->account_id] ?? ['penName' => $r->pen_name, 'languages' => [], 'specialties' => []];
            $e['languages'][] = $r->language_code ?? '*';
            $e['specialties'] = array_values(array_unique([...$e['specialties'], ...(json_decode((string) $r->specialties, true) ?: [])]));
            $by[$r->account_id] = $e;
        }

        return $by;
    }

    public function page(string $me, ?string $week = null): array
    {
        $has = $this->base->need($me, 'editor', 'coordinator')['has'];
        ['tz' => $tz, 'rules' => $rules] = $this->ctx();
        $week = is_string($week) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $week) && strtotime($week) ? $week : StudioRules::dayIn($tz, Clock::now());
        $start = StudioRules::weekStart($week);
        $end = StudioRules::addDays($start, 6);
        $rows = DB::table('editor_shifts as s')->join('profiles as p', 'p.account_id', '=', 's.account_id')->whereNull('s.cancelled_at')
            ->whereBetween('s.shift_date', [$start, $end])->orderBy('p.pen_name')
            ->get(['s.id', 's.account_id', 's.shift_date', 's.slot', 's.language_code', 's.handover_reason', 's.backup_called_at', 'p.pen_name']);
        $eds = $this->editors();
        $coord = $has('coordinator');
        $empty = 0;
        $weekendEmpty = false;
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = StudioRules::addDays($start, $i);
            $weekend = StudioRules::weekday($date) >= 5;
            $today = $rows->filter(fn ($r) => substr((string) $r->shift_date, 0, 10) === $date);
            if ($weekend && $today->isEmpty()) {
                $weekendEmpty = true;
            }
            $slots = [];
            foreach (self::SLOTS as $slot) {
                $shifts = $today->where('slot', $slot)->map(fn ($r) => ['id' => $r->id, 'penName' => $r->pen_name, 'language' => $r->language_code,
                    'specialties' => $eds[$r->account_id]['specialties'] ?? [],
                    // Devir gerekçesi (hastalık, izin) kişiseldir: yalnızca koordinatör ve vardiyanın sahibi görür.
                    'handoverReason' => $coord || $r->account_id === $me ? $r->handover_reason : null,
                    'backupCalledAt' => Clock::parse($r->backup_called_at), 'mine' => $r->account_id === $me])->values()->all();
                if (! $shifts) {
                    $empty++;
                }
                $slots[] = ['slot' => $slot, 'shifts' => $shifts];
            }
            $days[] = ['date' => $date, 'weekend' => $weekend,
                'noSpecialist' => ! $today->contains(fn ($r) => in_array('pedagogy', $eds[$r->account_id]['specialties'] ?? [], true)), 'slots' => $slots];
        }

        return ['weekStart' => $start, 'canAssign' => $coord,
            'slots' => array_map(fn ($s) => ['slot' => $s, 'from' => self::slotSpan($rules, $s)[0], 'to' => self::slotSpan($rules, $s)[1]], self::SLOTS),
            'days' => $days, 'weekendEmpty' => $weekendEmpty, 'emptySlots' => $empty,
            'editors' => $coord ? array_map(fn ($id, $e) => ['accountId' => $id, 'penName' => $e['penName'], 'languages' => $e['languages']], array_keys($eds), $eds) : []];
    }

    /** Gövde: accountId, date (YYYY-MM-DD), slot, language. */
    public function assign(string $me, array $b): void
    {
        $this->base->need($me, 'coordinator');
        $acc = (string) ($b['accountId'] ?? '');
        $date = (string) ($b['date'] ?? '');
        $slot = (string) ($b['slot'] ?? '');
        $lang = trim((string) ($b['language'] ?? 'tr'));
        $f = [];
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! strtotime($date) || ! in_array($slot, self::SLOTS, true)) {
            $f['dateSlot'] = t('api.admin.fieldChoice');
        }
        if (! preg_match('/^[a-z]{2,3}$/', $lang)) {
            $f['language'] = t('api.shift.languageField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), $f);
        }
        ['tz' => $tz, 'rules' => $rules] = $this->ctx();
        $e = $this->editors()[$acc] ?? null;
        if (! $e || ! (in_array('*', $e['languages'], true) || in_array($lang, $e['languages'], true))) {
            throw ApiError::make(422, 'validation', t('api.shift.notEditor'), ['accountId' => t('api.shift.notEditorField')]);
        }
        [$from, $to] = self::slotSpan($rules, $slot);
        $zone = new DateTimeZone($tz);
        $starts = new DateTimeImmutable("$date $from", $zone);
        $ends = new DateTimeImmutable("$date $to", $zone);
        if ($ends <= $starts) {
            $ends = $ends->modify('+1 day');
        }
        $id = Secrets::uuid();
        try {
            DB::transaction(function () use ($id, $me, $acc, $lang, $date, $slot, $starts, $ends) {
                DB::table('editor_shifts')->insert(['id' => $id, 'account_id' => $acc, 'language_code' => $lang, 'shift_date' => $date, 'slot' => $slot,
                    'starts_at' => Clock::db($starts), 'ends_at' => Clock::db($ends), 'assigned_by' => $me]);
                AdminBase::audit($me, 'coordinator', 'shift.assign', 'editor_shift', $id, ['new' => ['accountId' => $acc, 'date' => $date, 'slot' => $slot, 'language' => $lang]]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ApiError::make(409, 'already_assigned', t('api.shift.already'));
            }
            throw $e;
        }
        $this->notify->notifyDecision($acc, 'shift', ['date' => $date, 'slot' => $slot], "shift:$acc:$date:$slot");
    }

    private function shift(string $id): object
    {
        return (Secrets::isUuid($id) ? DB::table('editor_shifts')->where('id', $id)->whereNull('cancelled_at')->first() : null)
            ?? throw ApiError::notFound();
    }

    public function cancel(string $me, string $id): void
    {
        $this->base->need($me, 'coordinator');
        $s = $this->shift($id);
        DB::transaction(function () use ($me, $s) {
            DB::table('editor_shifts')->where('id', $s->id)->update(['cancelled_at' => Clock::db()]);
            AdminBase::audit($me, 'coordinator', 'shift.cancel', 'editor_shift', $s->id);
        });
    }

    /** @return list<string> */
    private function coordinators(): array
    {
        $now = Clock::db();

        return DB::table('staff_roles')->where('role', 'coordinator')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))->distinct()->pluck('account_id')->all();
    }

    public function handover(string $me, string $id, string $reason): void
    {
        $this->base->need($me, 'editor');
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['reason' => t('api.shift.reasonField')]);
        }
        $s = $this->shift($id);
        if ($s->account_id !== $me) {
            throw ApiError::notFound();
        }
        if (Clock::parse($s->ends_at) <= Clock::now()) {
            throw ApiError::make(409, 'shift_over', t('api.shift.over'));
        }
        DB::table('editor_shifts')->where('id', $s->id)->update(['handover_reason' => $reason, 'handover_requested_at' => Clock::db()]);
        foreach ($this->coordinators() as $c) {
            $this->notify->notifyDecision($c, 'shift', ['change' => 'handover', 'date' => substr((string) $s->shift_date, 0, 10), 'slot' => $s->slot ?? ''],
                "shift:{$s->id}:handover:$c");
        }
    }

    public function backup(string $me, string $id): void
    {
        $this->base->need($me, 'coordinator');
        $s = $this->shift($id);
        DB::table('editor_shifts')->where('id', $s->id)->update(['backup_called_at' => Clock::db()]);
        // Yedek çağrısı: aynı dili kapsayan ve bu vardiyada olmayan editörlere bildirim
        foreach ($this->editors() as $acc => $e) {
            if ($acc !== $s->account_id && (in_array('*', $e['languages'], true) || in_array($s->language_code, $e['languages'], true))) {
                $this->notify->notifyDecision($acc, 'shift', ['change' => 'backup', 'date' => substr((string) $s->shift_date, 0, 10), 'slot' => $s->slot ?? ''],
                    "shift:{$s->id}:backup:$acc");
            }
        }
    }

    /** Görev: vardiyası başlamış ama belirli süredir işlem yapmamış editörü koordinatöre bildirir. */
    public function noShowTick(?DateTimeImmutable $now = null): int
    {
        $now ??= Clock::now();
        $limit = Clock::db($now->modify('-'.(int) $this->ctx()['rules']['shiftNoShowMinutes'].' minutes'));
        $rows = DB::table('editor_shifts as s')->join('profiles as p', 'p.account_id', '=', 's.account_id')
            ->whereNull('s.cancelled_at')->whereNull('s.no_show_notified_at')->where('s.starts_at', '<=', $limit)->where('s.ends_at', '>', Clock::db($now))
            ->whereNotExists(fn ($q) => $q->from('submissions as x')->whereColumn('x.assigned_editor_id', 's.account_id')->whereColumn('x.assigned_at', '>=', 's.starts_at'))
            ->get(['s.id', 's.slot', 'p.pen_name']);
        $coords = $rows->isEmpty() ? [] : $this->coordinators();
        foreach ($rows as $r) {
            DB::table('editor_shifts')->where('id', $r->id)->update(['no_show_notified_at' => Clock::db($now)]);
            foreach ($coords as $c) {
                $this->notify->notifyDecision($c, 'shift', ['change' => 'no_show', 'penName' => $r->pen_name, 'slot' => $r->slot ?? ''], "shift:{$r->id}:noshow:$c");
            }
        }

        return $rows->count();
    }
}
