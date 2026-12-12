<?php

namespace App\Services\Crm;

use App\Exceptions\BusinessRule;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\DealStage;
use App\Models\Proposal;
use App\Support\Audit;
use App\Support\Outbox;
use Brick\Math\BigDecimal;

/**
 * Этапы сделки (ТЗ §7). Вперёд — только через «ворота»: КП отправлено, договор создан,
 * договор подписан. «Оплачено» ставится автоматически при подтверждении оплаты.
 * Вызывать внутри транзакции.
 */
final class DealStages
{
    /** Системные этапы: на них держатся «ворота» и автоматика. Между ними можно добавлять свои этапы (Настройки → Справочники). */
    public const CODES = ['NEED_DEFINED', 'PROPOSAL_SENT', 'NEGOTIATION', 'CONTRACT', 'AWAITING_PAYMENT', 'PAID'];

    /** Коды всех действующих этапов сделок по порядку воронки (системные и добавленные). @return list<string> */
    public static function codes(): array
    {
        return Crm::stages('DEAL')->pluck('code')->all();
    }

    public static function move(Deal $deal, string $code, string $actorId, bool $audit = true, bool $auto = false): void
    {
        if ($deal->status !== 'OPEN' && ! ($auto && $code === 'PAID')) {
            throw new BusinessRule(t('deals.errors.closed'));
        }
        if ($code === 'PAID' && ! $auto) {
            throw new BusinessRule(t('deals.errors.paidIsAuto'));
        }
        $target = DealStage::where('code', $code)->firstOrFail();
        if ($target->id === $deal->stage_id) {
            return;
        }
        $from = DealStage::findOrFail($deal->stage_id);
        $codes = self::codes();
        $forward = array_search($code, $codes, true) > array_search($from->code, $codes, true);
        if ($forward && ! $auto) {
            self::checkGate($deal, $code, $codes);
        }

        $deal->update(['stage_id' => $target->id]);
        Activities::stageChange(null, $deal->id, $from->id, $target->id, $actorId);
        Activities::log('deal.stage_changed', ['deal_id' => $deal->id], ['from' => $from->name_ru, 'to' => $target->name_ru, 'auto' => $auto], $actorId);
        if ($audit) {
            Audit::log('deal.stage_change', 'deal', $deal->id, ['stage' => ['old' => $from->code, 'new' => $target->code]], $actorId);
        }
        Outbox::publish('deal.stage_changed', ['dealId' => $deal->id, 'from' => $from->code, 'to' => $target->code], $actorId);
    }

    /** Двигает сделку вперёд (не назад) — автоматические переходы от КП, договоров и оплат. */
    public static function advanceTo(string $dealId, string $code, string $actorId): void
    {
        $deal = Deal::with('stage')->findOrFail($dealId);
        if ($deal->status !== 'OPEN' && $code !== 'PAID') {
            return;
        }
        $codes = self::codes();
        if (array_search($deal->stage->code, $codes, true) >= array_search($code, $codes, true)) {
            return;
        }
        self::move($deal, $code, $actorId, audit: false, auto: true);
    }

    private static function checkGate(Deal $deal, string $code, array $codes): void
    {
        $idx = array_search($code, $codes, true);
        if ($idx >= array_search('PROPOSAL_SENT', $codes, true)) {
            if (BigDecimal::of((string) $deal->amount)->isLessThanOrEqualTo(0)) {
                throw new BusinessRule(t('deals.errors.amountRequired'), ['amount' => t('deals.errors.amountPositive')]);
            }
            if (! Proposal::where('deal_id', $deal->id)->whereIn('status', ['SENT', 'VIEWED', 'ACCEPTED'])->exists()) {
                throw new BusinessRule(t(self::canManage('proposal.send') ? 'deals.errors.sendProposalFirst' : 'deals.errors.proposalByRop'));
            }
        }
        if ($idx >= array_search('CONTRACT', $codes, true)
            && ! Contract::where('deal_id', $deal->id)->where('status', '<>', 'CANCELLED')->exists()) {
            throw new BusinessRule(t(self::canManage('contract.create') ? 'deals.errors.createContractFirst' : 'deals.errors.contractByRop'));
        }
        if ($idx >= array_search('AWAITING_PAYMENT', $codes, true)
            && ! Contract::where('deal_id', $deal->id)->where('status', 'SIGNED')->exists()) {
            throw new BusinessRule(t(self::canManage('contract.update') ? 'deals.errors.contractNotSigned' : 'deals.errors.contractSignByRop'));
        }
    }

    /**
     * Может ли текущий пользователь сам пройти «ворота» этапа. КП и договоры оформляет РОП:
     * менеджеру вместо «отправьте КП» объясняем, что это делает РОП.
     */
    private static function canManage(string $permission): bool
    {
        $access = access(false);

        return $access === null || $access->can($permission);
    }
}
