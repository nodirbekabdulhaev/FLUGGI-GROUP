<?php

namespace App\Services\Crm;

use App\Exceptions\BusinessRule;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\User;
use App\Services\References\ExchangeRates;
use App\Services\Smm\SmmIdeaService;
use App\Support\Audit;
use App\Support\Outbox;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Сделки (ТЗ §7): создание у существующего клиента (повторная продажа, ТЗ §63), изменение суммы
 * с фиксацией курса, смена этапа через ворота (DealStages), закрытие, возврат в работу, удаление.
 */
final class DealService
{
    public const TRACKED = ['title', 'amount', 'currency', 'service_id', 'contact_id', 'expected_close_date', 'probability_override', 'smm_idea_id'];

    public const EDITABLE = ['title', 'contact_id', 'service_id', 'amount', 'currency', 'expected_close_date', 'probability_override'];

    /** Поля фильтра-сумм: нормализуются как деньги («10 000 000»). */
    public const MONEY_FILTERS = ['amount_min', 'amount_max'];

    /** Фильтры списка сделок (и Kanban сделок). */
    public static function filterRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...Crm::DEAL_STATUSES, 'any'])],
            'stage' => ['nullable', Rule::in(DealStages::codes())],
            'owner_id' => ['nullable', 'uuid'],
            'team_id' => ['nullable', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'service_id' => ['nullable', 'uuid'],
            'amount_min' => ['nullable', 'numeric', 'min:0'],
            'amount_max' => ['nullable', 'numeric', 'min:0'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * Применяет фильтры к уже ограниченной по области выборке сделок. Статус по умолчанию — OPEN,
     * «any» — все. source_id — источник клиента (фильтр воронки).
     */
    public static function filtered(Builder $q, array $f): Builder
    {
        $status = $f['status'] ?? 'OPEN';
        if ($s = $f['q'] ?? null) {
            $num = preg_replace('/^D-/i', '', $s);
            $q->where(fn ($w) => $w->where('title', 'like', '%'.$s.'%')
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', '%'.$s.'%'))
                ->when(ctype_digit($num), fn ($w) => $w->orWhere('number', (int) $num)));
        }

        return $q->when($status !== 'any', fn ($q) => $q->where('status', $status))
            ->when($f['stage'] ?? null, fn ($q, $v) => $q->whereHas('stage', fn ($s) => $s->where('code', $v)))
            ->when($f['owner_id'] ?? null, fn ($q, $v) => $q->where('owner_id', $v))
            ->when($f['team_id'] ?? null, fn ($q, $v) => $q->where('team_id', $v))
            ->when($f['client_id'] ?? null, fn ($q, $v) => $q->where('client_id', $v))
            ->when($f['service_id'] ?? null, fn ($q, $v) => $q->where('service_id', $v))
            ->when($f['source_id'] ?? null, fn ($q, $v) => $q->whereHas('client', fn ($c) => $c->where('source_id', $v)))
            ->when(isset($f['amount_min']), fn ($q) => $q->where('amount_uzs', '>=', $f['amount_min']))
            ->when(isset($f['amount_max']), fn ($q) => $q->where('amount_uzs', '<=', $f['amount_max']))
            ->when($f['date_from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Crm::dayStart($v)))
            ->when($f['date_to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Crm::dayStart($v)->addDay()));
    }

    /** Владелец клиента подходит ответственным за новую сделку: активный сотрудник продаж в области права deal.create. */
    private static function clientOwnerUsable(?string $userId): bool
    {
        if (! $userId) {
            return false;
        }
        $user = User::with('role')->where('status', 'ACTIVE')->find($userId);
        if (! $user || ! in_array($user->role?->code, CrmAccess::ASSIGNABLE_ROLES, true)) {
            return false;
        }
        $access = access();
        $scope = $access->permissions['deal.create'] ?? null;

        return $scope === 'ALL' || $userId === $access->id()
            || ($scope === 'TEAM' && $user->team_id && in_array($user->team_id, $access->teamIds(), true));
    }

    public function create(array $input): Deal
    {
        $access = access();
        $client = CrmAccess::client($input['client_id']);
        // Ответственный: выбранный в форме; иначе владелец клиента, если он работает и доступен для назначения;
        // иначе — по общему правилу (сам сотрудник продаж или наименее загруженный менеджер)
        $ownerId = ($input['owner_id'] ?? null) ?: (self::clientOwnerUsable($client->owner_id) ? $client->owner_id : null);
        $owner = CrmAccess::assignableOwner($ownerId, 'deal.create');
        if (! empty($input['contact_id'])) {
            self::assertContact($client->id, $input['contact_id']);
        }
        $currency = $input['currency'] ?? 'UZS';
        ['rate' => $rate, 'amountUzs' => $amountUzs] = ExchangeRates::convert($input['amount'], $currency);
        $stage = Crm::stage('NEED_DEFINED');
        $previous = Deal::where('client_id', $client->id)->exists();

        return DB::transaction(function () use ($input, $access, $client, $owner, $currency, $rate, $amountUzs, $stage, $previous) {
            $deal = Deal::create([
                'title' => $input['title'],
                'client_id' => $client->id,
                'contact_id' => $input['contact_id'] ?? null,
                'owner_id' => $owner->id,
                'team_id' => $owner->team_id,
                'service_id' => $input['service_id'] ?? null,
                'amount' => $input['amount'],
                'currency' => $currency,
                'exchange_rate' => $rate,
                'amount_uzs' => $amountUzs,
                'stage_id' => $stage->id,
                'expected_close_date' => $input['expected_close_date'] ?? null,
                'is_repeat' => $input['is_repeat'] ?? $previous,
                'created_by_id' => $access->id(),
            ]);
            Activities::stageChange(null, $deal->id, null, $stage->id, $access->id());
            Activities::log('deal.created', ['deal_id' => $deal->id, 'client_id' => $client->id], [
                'amount' => $input['amount'], 'currency' => $currency, 'client' => $client->name,
            ]);
            Audit::log('deal.create', 'deal', $deal->id, [
                'amount' => ['old' => null, 'new' => $input['amount']],
                'client_id' => ['old' => null, 'new' => $client->id],
            ]);
            Outbox::publish('deal.created', ['dealId' => $deal->id, 'ownerId' => $owner->id, 'teamId' => $owner->team_id, 'amountUzs' => $amountUzs]);

            return $deal->refresh();
        });
    }

    public function update(Deal $before, array $input): Deal
    {
        $data = array_intersect_key($input, array_flip(self::EDITABLE));
        if (! empty($data['contact_id'])) {
            self::assertContact($before->client_id, $data['contact_id']);
        }
        // Ролик SMM, из которого пришёл клиент: опубликованный (сохранённый ранее можно оставить), пусто — убрать
        if (array_key_exists('smm_idea_id', $input)) {
            $data['smm_idea_id'] = $input['smm_idea_id']
                ? SmmIdeaService::videoFor(SmmIdeaService::LEAD_SOURCE, $input['smm_idea_id'], $before->smm_idea_id)
                : null;
        }
        if (array_key_exists('amount', $data) || array_key_exists('currency', $data)) {
            ['rate' => $data['exchange_rate'], 'amountUzs' => $data['amount_uzs']] = ExchangeRates::convert(
                (string) ($data['amount'] ?? $before->amount),
                $data['currency'] ?? $before->currency,
            );
        }

        return DB::transaction(function () use ($before, $data) {
            $old = $before->getAttributes();
            $before->update($data);
            $after = $before->fresh();
            $changes = Audit::diff($old, $after->getAttributes(), self::TRACKED);
            if ($changes) {
                // «Изменена сумма» — отдельное событие таймлайна (ТЗ §12)
                $type = isset($changes['amount']) || isset($changes['currency']) ? 'deal.amount_changed' : 'deal.updated';
                Activities::log($type, ['deal_id' => $after->id], ['changes' => $changes]);
                Audit::log('deal.update', 'deal', $after->id, $changes);
            }

            return $after;
        });
    }

    /** Передать сделку другому менеджеру может тот, кто распределяет лиды (РОП/CEO). */
    public function assign(Deal $deal, string $ownerId): Deal
    {
        $owner = CrmAccess::assignableOwner($ownerId, 'lead.assign');

        return DB::transaction(function () use ($deal, $owner) {
            $previous = $deal->owner_id;
            $deal->update(['owner_id' => $owner->id, 'team_id' => $owner->team_id]);
            Activities::log('deal.assigned', ['deal_id' => $deal->id], ['to' => $owner->full_name]);
            Audit::log('deal.assign', 'deal', $deal->id, ['owner_id' => ['old' => $previous, 'new' => $owner->id]]);

            return $deal->refresh();
        });
    }

    /**
     * Переход по этапам с проверкой документов (BUSINESS_RULES §3). «Оплачено» ставится только
     * подтверждением оплаты; назад — без проверок.
     */
    public function changeStage(Deal $deal, string $code): Deal
    {
        if (! in_array($code, DealStages::codes(), true)) {
            abort(404);
        }

        return DB::transaction(function () use ($deal, $code) {
            DealStages::move($deal, $code, access()->id());

            return $deal->refresh();
        });
    }

    public function close(Deal $deal, array $input): Deal
    {
        if ($deal->status !== 'OPEN') {
            throw new BusinessRule(t('deals.errors.alreadyClosed'));
        }
        $reason = LeadService::reason($input);

        return DB::transaction(function () use ($deal, $input, $reason) {
            $status = $input['status'];
            $deal->update([
                'status' => $status,
                'loss_reason_id' => $reason?->id,
                'loss_comment' => $input['comment'] ?? null,
                'closed_at' => now(),
            ]);
            Activities::log('deal.closed', ['deal_id' => $deal->id], ['status' => $status, 'reason' => $reason?->name_ru, 'comment' => $input['comment'] ?? null]);
            Audit::log('deal.close', 'deal', $deal->id, [
                'status' => ['old' => 'OPEN', 'new' => $status],
                'loss_reason' => ['old' => null, 'new' => $reason?->code],
            ]);
            if (in_array($status, Crm::REASON_REQUIRED, true)) {
                Outbox::publish('deal.lost', [
                    'dealId' => $deal->id, 'ownerId' => $deal->owner_id, 'teamId' => $deal->team_id,
                    'amountUzs' => (string) $deal->amount_uzs, 'reason' => $reason?->name_ru,
                ]);
            }

            return $deal->refresh();
        });
    }

    public function reopen(Deal $deal): Deal
    {
        if ($deal->status === 'OPEN') {
            return $deal;
        }
        if ($deal->status === 'WON') {
            throw new BusinessRule(t('deals.errors.wonCannotReopen'));
        }

        return DB::transaction(function () use ($deal) {
            $from = $deal->status;
            $deal->update(['status' => 'OPEN', 'loss_reason_id' => null, 'loss_comment' => null, 'closed_at' => null]);
            Activities::log('deal.reopened', ['deal_id' => $deal->id], ['from' => $from]);
            Audit::log('deal.reopen', 'deal', $deal->id, ['status' => ['old' => $from, 'new' => 'OPEN']]);

            return $deal->refresh();
        });
    }

    /** Сделки — критичные данные (ТЗ §66): только мягкое удаление и только без оплаты. */
    public function remove(Deal $deal): void
    {
        if ($deal->status === 'WON') {
            throw new BusinessRule(t('deals.errors.wonCannotDelete'));
        }
        DB::transaction(function () use ($deal) {
            $deal->delete();
            Audit::log('deal.delete', 'deal', $deal->id, ['title' => ['old' => $deal->title, 'new' => null]]);
        });
    }

    private static function assertContact(string $clientId, string $contactId): void
    {
        if (! Contact::where('id', $contactId)->where('client_id', $clientId)->exists()) {
            throw new BusinessRule(t('deals.errors.contactNotOfClient'), ['contact_id' => t('deals.errors.selectClientContact')]);
        }
    }

    /** Сумма по договорам, оплачено, возвраты и проект сделки — только чтение (раздел «Оплаты» ведёт модуль продаж). */
    public static function money(Deal $deal): array
    {
        $contract = (string) (DB::table('contracts')->where('deal_id', $deal->id)->where('status', 'SIGNED')->sum('amount_uzs') ?: '0');
        $paid = (string) (DB::table('payments')->where('deal_id', $deal->id)->where('status', 'PAID')->where('type', '<>', 'REFUND')->sum('amount_uzs') ?: '0');
        $refunded = (string) (DB::table('payments')->where('deal_id', $deal->id)->where('status', 'PAID')->where('type', 'REFUND')->sum('amount_uzs') ?: '0');
        $receivable = BigDecimal::of($contract)->minus($paid)->plus($refunded);
        if ($receivable->isNegative()) {
            $receivable = BigDecimal::zero();
        }
        $project = DB::table('projects')->where('deal_id', $deal->id)->first(['id', 'name', 'number', 'status']);

        return [
            'contract' => $contract,
            'paid' => $paid,
            'refunded' => $refunded,
            'receivable' => (string) $receivable->toScale(2),
            'project' => $project,
        ];
    }

    /** Клиент, если он виден пользователю (для формы новой сделки). */
    public static function visibleClient(?string $id): ?Client
    {
        return $id ? CrmAccess::clients()->whereKey($id)->first() : null;
    }
}
