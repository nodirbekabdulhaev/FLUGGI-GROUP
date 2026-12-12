<?php

namespace App\Services\Shoots;

use App\Exceptions\BusinessRule;
use App\Models\Shoot;
use App\Models\ShootEquipment;
use App\Services\Notifications\Notifier;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Съёмки по слотам дня. Сетка слотов: 08–10, 10–12, 12–14, 14–16, 16–18 (константы ниже); можно выбрать любой диапазон слотов или весь день. SMM предлагает день и слоты и отмечает
 * нужную аппаратуру, проект-менеджер или CEO подтверждает (слоты свободны) или отклоняет. Подтверждённые съёмки не пересекаются.
 * Повтор «каждую неделю» создаёт отдельные съёмки на каждую дату (до 26 недель), каждую можно отменить отдельно.
 */
final class ShootService
{
    public const DAY_START = 8;

    public const DAY_END = 18;

    public const SLOT_MINUTES = 120;

    public const MAX_WEEKS = 26;

    /** @return list<array{index:int,from:string,to:string}> */
    public static function slots(): array
    {
        $out = [];
        for ($m = self::DAY_START * 60, $i = 0; $m + self::SLOT_MINUTES <= self::DAY_END * 60; $m += self::SLOT_MINUTES, $i++) {
            $out[] = ['index' => $i, 'from' => sprintf('%02d:%02d', intdiv($m, 60), $m % 60), 'to' => sprintf('%02d:%02d', intdiv($m + self::SLOT_MINUTES, 60), ($m + self::SLOT_MINUTES) % 60)];
        }

        return $out;
    }

    private static function slotTimes(): array
    {
        $slots = self::slots();

        return array_merge(array_column($slots, 'from'), [$slots[count($slots) - 1]['to']]);
    }

    /** Съёмки месяца (без отклонённых и отменённых) с аппаратурой, по возрастанию даты и времени. */
    public static function month(string $period): Collection
    {
        $from = CarbonImmutable::createFromFormat('!Y-m', $period)->startOfMonth();

        return Shoot::with(['equipment', 'proposedBy:id,full_name', 'decidedBy:id,full_name'])
            ->whereBetween('date', [$from->toDateString(), $from->endOfMonth()->toDateString()])->whereIn('status', ['PROPOSED', 'CONFIRMED', 'DONE'])
            ->orderBy('date')->orderBy('start_time')->get();
    }

    /** Ближайшие заявки и съёмки (для списка): от сегодняшнего дня, до 60 штук. */
    public static function upcoming(): Collection
    {
        return Shoot::with(['equipment', 'proposedBy:id,full_name', 'decidedBy:id,full_name'])->where('date', '>=', now()->toDateString())->whereIn('status', ['PROPOSED', 'CONFIRMED'])
            ->orderBy('date')->orderBy('start_time')->limit(60)->get();
    }

    /** День по слотам: для каждого слота — подтверждённая съёмка (занято) и предложения. */
    public static function day(string $date): array
    {
        $shoots = Shoot::where('date', $date)->whereIn('status', ['PROPOSED', 'CONFIRMED', 'DONE'])->orderBy('start_time')->get();
        $out = [];
        foreach (self::slots() as $s) {
            $inSlot = fn (Shoot $x) => substr((string) $x->start_time, 0, 5) < $s['to'] && substr((string) $x->end_time, 0, 5) > $s['from'];
            $busy = $shoots->first(fn (Shoot $x) => in_array($x->status, ['CONFIRMED', 'DONE'], true) && $inSlot($x));
            $out[] = $s + ['busy' => (bool) $busy, 'title' => $busy?->title, 'proposals' => $shoots->filter(fn (Shoot $x) => $x->status === 'PROPOSED' && $inSlot($x))->count()];
        }

        return $out;
    }

    /** Пересекаются ли времена с подтверждёнными съёмками дня (кроме $exceptId). */
    public static function conflict(string $date, string $start, string $end, ?string $exceptId = null): ?Shoot
    {
        return Shoot::where('date', $date)->whereIn('status', ['CONFIRMED', 'DONE'])->when($exceptId, fn ($q) => $q->where('id', '<>', $exceptId))
            ->where('start_time', '<', $end.':00')->where('end_time', '>', $start.':00')->first();
    }

    /** Аппаратуры не хватает на это время: [название => нужно/всего] (учитываются подтверждённые съёмки, пересекающиеся по времени). */
    public static function equipmentShortage(Shoot $shoot): array
    {
        $out = [];
        foreach ($shoot->equipment as $e) {
            $used = (int) DB::table('shoot_equipment_items as i')->join('shoots as s', 's.id', '=', 'i.shoot_id')->whereNull('s.deleted_at')
                ->where('i.equipment_id', $e->id)->where('s.id', '<>', $shoot->id)->where('s.date', $shoot->date->toDateString())->whereIn('s.status', ['CONFIRMED', 'DONE'])
                ->where('s.start_time', '<', $shoot->end_time)->where('s.end_time', '>', $shoot->start_time)->sum('i.qty');
            $need = (int) $e->pivot->qty;
            if ($used + $need > (int) $e->quantity) {
                $out[$e->name] = $need.' / '.max(0, (int) $e->quantity - $used);
            }
        }

        return $out;
    }

    /**
     * Предложить (SMM, видеограф) или назначить (проект-менеджер, CEO) съёмку; при повторе создаются съёмки на каждую неделю.
     *
     * @param  array{title:string,location?:?string,date:string,from:string,to:string,note?:?string,equipment?:array<string,int|string>,repeat?:?string,until?:?string}  $d
     * @return array{created:int,skipped:int,first:?Shoot}
     */
    public static function propose(array $d): array
    {
        ShootAccess::authorize();
        $approver = ShootAccess::isApprover();
        $times = self::slotTimes();
        if (! in_array($d['from'], $times, true) || ! in_array($d['to'], $times, true) || $d['from'] >= $d['to']) {
            throw new BusinessRule(t('shoots.errors.time'), ['from' => t('shoots.errors.time')]);
        }
        $first = CarbonImmutable::parse($d['date']);
        if ($first->lt(CarbonImmutable::today())) {
            throw new BusinessRule(t('shoots.errors.past'), ['date' => t('shoots.errors.past')]);
        }
        $dates = [$first];
        if (($d['repeat'] ?? 'NONE') === 'WEEKLY') {
            $until = ! empty($d['until']) ? CarbonImmutable::parse($d['until']) : $first->addWeeks(self::MAX_WEEKS);
            if ($until->lt($first)) {
                throw new BusinessRule(t('shoots.errors.until'), ['until' => t('shoots.errors.until')]);
            }
            $until = $until->min($first->addWeeks(self::MAX_WEEKS));
            for ($x = $first->addWeek(); $x->lte($until); $x = $x->addWeek()) {
                $dates[] = $x;
            }
        }
        $equipment = self::cleanEquipment($d['equipment'] ?? []);
        $series = count($dates) > 1 ? (string) Str::uuid() : null;

        return DB::transaction(function () use ($d, $dates, $equipment, $series, $approver) {
            $created = $skipped = 0;
            $firstShoot = null;
            foreach ($dates as $date) {
                if ($approver && self::conflict($date->toDateString(), $d['from'], $d['to'])) {
                    if (count($dates) === 1) {
                        throw new BusinessRule(t('shoots.errors.busy'), ['from' => t('shoots.errors.busy')]);
                    }
                    $skipped++;

                    continue;
                }
                $s = Shoot::create([
                    'title' => trim($d['title']), 'location' => ($d['location'] ?? null) ?: null, 'date' => $date->toDateString(), 'start_time' => $d['from'].':00', 'end_time' => $d['to'].':00',
                    'status' => $approver ? 'CONFIRMED' : 'PROPOSED', 'note' => ($d['note'] ?? null) ?: null, 'proposed_by_id' => access()->id(),
                    'decided_by_id' => $approver ? access()->id() : null, 'decided_at' => $approver ? now() : null,
                    'series_id' => $series, 'recurrence' => $series ? 'WEEKLY' : 'NONE',
                ]);
                foreach ($equipment as $id => $qty) {
                    DB::table('shoot_equipment_items')->insert(['id' => (string) Str::uuid(), 'shoot_id' => $s->id, 'equipment_id' => $id, 'qty' => $qty]);
                }
                $firstShoot ??= $s;
                $created++;
            }
            if ($created === 0 && $skipped > 0) {
                throw new BusinessRule(t('shoots.errors.busy'), ['from' => t('shoots.errors.busy')]);
            }
            if ($firstShoot) {
                Audit::log($approver ? 'shoot.create' : 'shoot.propose', 'shoot', $firstShoot->id, ['title' => ['old' => null, 'new' => $firstShoot->title], 'date' => ['old' => null, 'new' => $firstShoot->date->toDateString().($created > 1 ? ' ×'.$created : '')]]);
                if (! $approver) {
                    $label = implode('.', array_reverse(explode('-', $firstShoot->date->toDateString())));
                    Notifier::notify(ShootAccess::approverIds(), 'shoot.proposed', fn () => [t('shoots.notify.proposed'), $firstShoot->title.' · '.$label.' '.$firstShoot->timeLabel()], '/shoots', access()->id());
                }
            }

            return ['created' => $created, 'skipped' => $skipped, 'first' => $firstShoot];
        });
    }

    /** @return array<string,int> equipment_id => qty (только существующая действующая аппаратура) */
    private static function cleanEquipment(array $input): array
    {
        $out = [];
        $valid = ShootEquipment::where('is_active', true)->pluck('id')->flip();
        foreach ($input as $id => $qty) {
            $qty = (int) $qty;
            if ($qty > 0 && $valid->has((string) $id)) {
                $out[(string) $id] = min($qty, 999);
            }
        }

        return $out;
    }

    /** Подтвердить (слоты должны быть свободны) или отклонить предложение; решает проект-менеджер или CEO. */
    public static function decide(string $id, bool $approve, ?string $note): Shoot
    {
        ShootAccess::authorizeApprover();

        return DB::transaction(function () use ($id, $approve, $note) {
            $s = Shoot::lockForUpdate()->findOrFail($id);
            if ($s->status !== 'PROPOSED') {
                throw new BusinessRule(t('shoots.errors.decided'));
            }
            if ($approve && self::conflict($s->date->toDateString(), substr((string) $s->start_time, 0, 5), substr((string) $s->end_time, 0, 5), $s->id)) {
                throw new BusinessRule(t('shoots.errors.busy'));
            }
            $s->update(['status' => $approve ? 'CONFIRMED' : 'REJECTED', 'decided_by_id' => access()->id(), 'decided_at' => now(), 'decision_note' => $note ? mb_substr(trim($note), 0, 1000) : null]);
            Audit::log($approve ? 'shoot.confirm' : 'shoot.reject', 'shoot', $s->id, ['status' => ['old' => 'PROPOSED', 'new' => $s->status]]);
            if ($s->proposed_by_id) {
                $label = implode('.', array_reverse(explode('-', $s->date->toDateString())));
                Notifier::notify([$s->proposed_by_id], 'shoot.decided', fn () => [t($approve ? 'shoots.notify.confirmed' : 'shoots.notify.rejected'), $s->title.' · '.$label.' '.$s->timeLabel().($note ? ': '.$note : '')], '/shoots', access()->id());
            }

            return $s;
        });
    }

    /** Отменить съёмку (автор предложения или подтверждающий); series — все будущие съёмки повтора. */
    public static function cancel(string $id, bool $series = false): int
    {
        ShootAccess::authorize();

        return DB::transaction(function () use ($id, $series) {
            $s = Shoot::lockForUpdate()->findOrFail($id);
            if (! ShootAccess::isApprover() && $s->proposed_by_id !== access()->id()) {
                abort(403);
            }
            $q = Shoot::query()->whereIn('status', ['PROPOSED', 'CONFIRMED']);
            $q = $series && $s->series_id ? $q->where('series_id', $s->series_id)->where('date', '>=', $s->date->toDateString()) : $q->whereKey($s->id);
            $n = 0;
            foreach ($q->get() as $x) {
                $x->update(['status' => 'CANCELLED']);
                Audit::log('shoot.cancel', 'shoot', $x->id, ['status' => ['old' => 'PROPOSED/CONFIRMED', 'new' => 'CANCELLED']]);
                $n++;
            }

            return $n;
        });
    }

    // ── Инвентаризация ──────────────────────────────────────────────────────

    public static function equipment(): Collection
    {
        return ShootEquipment::orderByDesc('is_active')->orderBy('category')->orderBy('name')->get();
    }

    public static function saveEquipment(?string $id, array $d): ShootEquipment
    {
        ShootAccess::authorizeApprover();
        $data = ['name' => trim($d['name']), 'category' => ($d['category'] ?? null) ?: null, 'quantity' => max(0, (int) ($d['quantity'] ?? 1)), 'note' => ($d['note'] ?? null) ?: null, 'is_active' => (bool) ($d['is_active'] ?? true)];

        return DB::transaction(function () use ($id, $data) {
            $e = $id ? ShootEquipment::lockForUpdate()->findOrFail($id) : new ShootEquipment;
            $e->fill($data)->save();
            Audit::log($id ? 'shoot.equipment.update' : 'shoot.equipment.create', 'shoot_equipment', $e->id, ['name' => ['old' => null, 'new' => $e->name], 'quantity' => ['old' => null, 'new' => $e->quantity]]);

            return $e;
        });
    }

    public static function deleteEquipment(string $id): void
    {
        ShootAccess::authorizeApprover();
        DB::transaction(function () use ($id) {
            $e = ShootEquipment::lockForUpdate()->findOrFail($id);
            $e->delete();
            Audit::log('shoot.equipment.delete', 'shoot_equipment', $e->id, ['name' => ['old' => $e->name, 'new' => null]]);
        });
    }
}
