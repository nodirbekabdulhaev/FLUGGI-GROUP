<?php

namespace App\Services\Crm;

use App\Exceptions\BusinessRule;
use App\Models\DealStage;
use App\Models\Direction;
use App\Models\ExchangeRate;
use App\Models\LeadSource;
use App\Models\LossReason;
use App\Models\Service;
use App\Support\Audit;
use App\Support\Format;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Справочники CRM: услуги, направления, источники, причины потерь, этапы, курс USD. */
final class ReferenceService
{
    public const KINDS = ['sources' => LeadSource::class, 'loss-reasons' => LossReason::class];

    public function saveService(?Service $before, array $input): Service
    {
        $data = [
            'code' => $input['code'],
            'name_ru' => $input['name'],
            'name_uz' => $input['name_uz'] ?? null,
            'name_en' => $input['name_en'] ?? null,
            'description' => $input['description'] ?? null,
            'base_price' => $input['base_price'] ?? null,
            'min_price' => $input['min_price'] ?? null,
            'currency' => $input['currency'] ?? 'UZS',
            'pricing_type' => $input['pricing_type'] ?? 'FIXED',
            'direction_id' => $input['direction_id'] ?? null,
            'is_active' => (bool) ($input['is_active'] ?? false),
            'sort' => (int) ($input['sort'] ?? 0),
        ];

        return DB::transaction(function () use ($before, $data) {
            $old = $before?->getAttributes();
            $saved = $before ? tap($before)->update($data)->fresh() : Service::create($data);
            Audit::log($before ? 'service.update' : 'service.create', 'service', $saved->id, $before
                ? Audit::diff($old, $saved->getAttributes(), ['name_ru', 'base_price', 'min_price', 'currency', 'pricing_type', 'is_active'])
                : ['name' => ['old' => null, 'new' => $saved->name_ru]]);

            return $saved;
        });
    }

    public function saveItem(string $kind, ?string $id, array $input): LeadSource|LossReason
    {
        $model = self::KINDS[$kind] ?? abort(404);
        $data = [
            'code' => $input['code'],
            'name_ru' => $input['name'],
            'name_uz' => $input['name_uz'] ?? null,
            'name_en' => $input['name_en'] ?? null,
            'is_active' => (bool) ($input['is_active'] ?? false),
            'sort' => (int) ($input['sort'] ?? 0),
        ];
        if ($kind === 'loss-reasons') {
            $data['requires_comment'] = (bool) ($input['requires_comment'] ?? false);
        }

        return DB::transaction(function () use ($model, $kind, $id, $data) {
            $saved = $id ? tap($model::findOrFail($id))->update($data) : $model::create($data);
            Audit::log($kind.'.'.($id ? 'update' : 'create'), $kind, $saved->id, [
                'name' => ['old' => null, 'new' => $saved->name_ru],
                'isActive' => ['old' => null, 'new' => $saved->is_active],
            ]);

            return $saved;
        });
    }

    public function updateStage(DealStage $stage, array $input): DealStage
    {
        $data = array_filter([
            'name_ru' => $input['name'] ?? null,
            'name_uz' => $input['name_uz'] ?? null,
            'name_en' => $input['name_en'] ?? null,
            'probability' => $input['probability'] ?? null,
            'color' => $input['color'] ?? null,
        ], fn ($v) => $v !== null);

        return DB::transaction(function () use ($stage, $data) {
            $old = $stage->getAttributes();
            $stage->update($data);
            $after = $stage->fresh();
            $changes = Audit::diff($old, $after->getAttributes(), ['name_ru', 'name_uz', 'name_en', 'probability', 'color']);
            if ($changes) {
                Audit::log('stage.update', 'stage', $stage->id, $changes);
            }

            return $after;
        });
    }

    /** Порядок и допустимые места для добавленных этапов: первый этап и «Оплачено» остаются на своих местах. */
    private const LAST_FIXED = ['LEAD' => null, 'DEAL' => 'PAID'];

    /** @return list<DealStage> действующие этапы направления по порядку */
    private function ordered(string $entity): array
    {
        return DealStage::where('entity', $entity)->where('is_active', true)->orderBy('sort')->get()->all();
    }

    /** Нумерует этапы подряд: лиды, затем сделки (на этом порядке держатся доски и «ворота»). */
    private function renumber(array $lead, array $deal): void
    {
        $n = 1;
        foreach ([...$lead, ...$deal] as $stage) {
            if ($stage->sort !== $n) {
                $stage->update(['sort' => $n]);
            }
            $n++;
        }
        // Скрытые этапы не мешают порядку: уходят в конец
        foreach (DealStage::where('is_active', false)->get() as $hidden) {
            $hidden->update(['sort' => $n++]);
        }
    }

    /**
     * Новый этап воронки: entity LEAD | DEAL, после этапа after (код). Добавлять можно в любое место, кроме «после Оплачено» у сделок
     * (оплата — последний этап). «Ворота» сделки (КП, договор, подпись, оплата) действуют по системным этапам: свой этап между ними
     * требует всего, что требует предыдущий системный.
     *
     * @param  array{entity:string,name:string,name_uz?:?string,name_en?:?string,probability?:?int,color?:?string,after:string}  $d
     */
    public function addStage(array $d): DealStage
    {
        return DB::transaction(function () use ($d) {
            $entity = $d['entity'];
            $lead = $this->ordered('LEAD');
            $deal = $this->ordered('DEAL');
            $list = $entity === 'LEAD' ? $lead : $deal;
            $pos = null;
            foreach ($list as $i => $s) {
                if ($s->code === $d['after']) {
                    $pos = $i;
                }
            }
            if ($pos === null) {
                throw new BusinessRule(t('references.stageErrors.after'), ['after' => t('references.stageErrors.after')]);
            }
            if ($d['after'] === self::LAST_FIXED[$entity]) {
                throw new BusinessRule(t('references.stageErrors.afterPaid'), ['after' => t('references.stageErrors.afterPaid')]);
            }
            $stage = DealStage::create([
                'code' => 'CUSTOM_'.strtoupper(Str::random(8)), 'entity' => $entity, 'name_ru' => trim($d['name']),
                'name_uz' => ($d['name_uz'] ?? null) ?: null, 'name_en' => ($d['name_en'] ?? null) ?: null,
                'sort' => 0, 'probability' => (int) ($d['probability'] ?? 0), 'color' => ($d['color'] ?? null) ?: '#71717a', 'is_active' => true,
            ]);
            array_splice($list, $pos + 1, 0, [$stage]);
            $entity === 'LEAD' ? $this->renumber($list, $deal) : $this->renumber($lead, $list);
            Audit::log('stage.create', 'stage', $stage->id, ['name' => ['old' => null, 'new' => $stage->name_ru], 'entity' => ['old' => null, 'new' => $entity]]);

            return $stage->refresh();
        });
    }

    private function custom(DealStage $s): void
    {
        if (! str_starts_with($s->code, 'CUSTOM_')) {
            throw new BusinessRule(t('references.stageErrors.system'));
        }
    }

    /** Сдвинуть добавленный этап на одно место вверх (dir = -1) или вниз (+1); системные этапы и границы воронки не сдвигаются. */
    public function moveStage(DealStage $stage, int $dir): void
    {
        $this->custom($stage);
        DB::transaction(function () use ($stage, $dir) {
            $lead = $this->ordered('LEAD');
            $deal = $this->ordered('DEAL');
            $list = $stage->entity === 'LEAD' ? $lead : $deal;
            $i = array_search($stage->id, array_map(fn ($s) => $s->id, $list), true);
            $j = $i + ($dir < 0 ? -1 : 1);
            // Первый этап и «Оплачено» остаются на местах
            $limitLow = 1;
            $limitHigh = count($list) - 1 - (self::LAST_FIXED[$stage->entity] ? 1 : 0);
            if ($i === false || $j < $limitLow || $j > $limitHigh) {
                throw new BusinessRule(t('references.stageErrors.edge'));
            }
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
            $stage->entity === 'LEAD' ? $this->renumber($list, $deal) : $this->renumber($lead, $list);
            Audit::log('stage.move', 'stage', $stage->id, ['position' => ['old' => $i + 1, 'new' => $j + 1]]);
        });
    }

    /** Удалить добавленный этап: пока в нём есть лиды или сделки — нельзя; этап скрывается (история переходов сохраняется). */
    public function removeStage(DealStage $stage): void
    {
        $this->custom($stage);
        DB::transaction(function () use ($stage) {
            if ($stage->leads()->exists() || $stage->deals()->exists()) {
                throw new BusinessRule(t('references.stageErrors.notEmpty'));
            }
            $stage->update(['is_active' => false]);
            $this->renumber($this->ordered('LEAD'), $this->ordered('DEAL'));
            Audit::log('stage.delete', 'stage', $stage->id, ['name' => ['old' => $stage->name_ru, 'new' => null]]);
        });
    }

    /** Курс на дату (по умолчанию — сегодня по Ташкенту); на одну дату — одна запись. */
    public function setRate(string $rate, ?string $date): ExchangeRate
    {
        $date ??= Format::today()->toDateString();

        return DB::transaction(function () use ($rate, $date) {
            $before = ExchangeRate::where('currency', 'USD')->whereDate('date', $date)->first();
            $old = $before ? (string) $before->rate_to_uzs : null;
            if ($before) {
                $before->update(['rate_to_uzs' => $rate, 'set_by_id' => access()->id()]);
                $saved = $before->fresh();
            } else {
                $saved = ExchangeRate::create(['date' => $date, 'currency' => 'USD', 'rate_to_uzs' => $rate, 'set_by_id' => access()->id()]);
            }
            Audit::log('exchange_rate.set', 'exchange_rate', $saved->id, ["USD $date" => ['old' => $old, 'new' => (string) $saved->rate_to_uzs]]);

            return $saved;
        });
    }

    /** Направление бизнеса: создать или переименовать (код генерируется). */
    public function saveDirection(?Direction $before, array $input): Direction
    {
        $data = ['name' => $input['name'], 'sort' => (int) ($input['sort'] ?? 100), 'is_active' => (bool) ($input['is_active'] ?? false)];

        return DB::transaction(function () use ($before, $data) {
            $oldName = $before?->name;
            $d = $before ? tap($before)->update($data) : Direction::create($data + ['code' => 'D_'.Str::upper(bin2hex(random_bytes(4)))]);
            Audit::log($before ? 'direction.update' : 'direction.create', 'direction', $d->id, ['name' => ['old' => $oldName, 'new' => $d->name]]);

            return $d;
        });
    }
}
