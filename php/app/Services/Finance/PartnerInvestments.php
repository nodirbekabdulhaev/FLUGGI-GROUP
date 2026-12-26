<?php

namespace App\Services\Finance;

use App\Models\AccAccount;
use App\Models\AccTransaction;
use App\Models\PartnerSpending;
use App\Services\Accounting\Accounting;
use App\Services\Accounting\OperationsService;
use App\Support\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Инвестиции партнёра: что он дал (приходы бухгалтерии с категорией «Взнос партнёра» — наличными, на карту, на счёт),
 * на что это потрачено (вещи в офис, зарплата) и сколько осталось. Только для партнёра и CEO (проверка — PartnerService).
 * Взносы попадают на счета в «Кошельки», но не в выручку, не в базу IT Park и не в отчёты для налоговой.
 */
final class PartnerInvestments
{
    public const KINDS = ['PURCHASE', 'SALARY', 'OTHER'];

    public static function overview(): array
    {
        $in = BigDecimal::zero();
        $contributions = AccTransaction::query()->with('account:id,name,kind,currency')->where('category', 'PARTNER_INVEST')->where('direction', 'IN')->orderByDesc('date')->orderByDesc('created_at')->get();
        foreach ($contributions as $c) {
            $c->setAttribute('amount_uzs', self::uzs((string) $c->amount, $c->account?->currency ?? 'UZS', $c->date->toDateString()));
            $in = $in->plus($c->amount_uzs);
        }
        $repaid = BigDecimal::zero();
        $repayments = AccTransaction::query()->with('account:id,name,kind,currency')->where('category', 'PARTNER_REPAY')->where('direction', 'OUT')->orderByDesc('date')->orderByDesc('created_at')->get();
        foreach ($repayments as $r) {
            $r->setAttribute('amount_uzs', self::uzs((string) $r->amount, $r->account?->currency ?? 'UZS', $r->date->toDateString()));
            $repaid = $repaid->plus($r->amount_uzs);
        }
        $spent = array_fill_keys(self::KINDS, BigDecimal::zero());
        $spendings = PartnerSpending::with('account:id,name,kind,currency')->orderByDesc('date')->orderByDesc('created_at')->get();
        foreach ($spendings as $s) {
            $s->setAttribute('amount_uzs', self::uzs((string) $s->amount, $s->currency, $s->date->toDateString()));
            $spent[$s->kind] = $spent[$s->kind]->plus($s->amount_uzs);
        }
        $spentTotal = array_reduce($spent, fn (BigDecimal $c, BigDecimal $v) => $c->plus($v), BigDecimal::zero());

        return [
            'contributions' => $contributions, 'spendings' => $spendings, 'repayments' => $repayments,
            // Деньги инвестора — долг компании: получено минус возвращено (минус — переплата инвестору)
            'totals' => ['received' => $in, 'repaid' => $repaid, 'debt' => $in->minus($repaid), 'spent' => $spentTotal, 'left' => $in->minus($repaid)->minus($spentTotal), 'byKind' => $spent],
        ];
    }

    private static function uzs(string $amount, string $currency, string $date): BigDecimal
    {
        return Accounting::toUzs($amount, $currency, $date) ?? BigDecimal::zero();
    }

    /** Взнос: приход в бухгалтерию на выбранный счёт (касса, карта или банк) с категорией «Взнос партнёра». */
    public static function addContribution(string $accountId, string $amount, string $date, ?string $comment): AccTransaction
    {
        $partner = PartnerService::partner();

        return OperationsService::create([
            'account_id' => $accountId, 'direction' => 'IN', 'category' => 'PARTNER_INVEST', 'amount' => $amount, 'date' => $date, 'period' => null,
            'counterparty' => $partner?->full_name, 'description' => $comment, 'person_id' => null,
        ]);
    }

    /** Возврат денег инвестору: расход бухгалтерии с выбранного счёта («Возврат инвестору», вне отчётов для налоговой); долг уменьшается. */
    public static function addRepayment(string $accountId, string $amount, string $date, ?string $comment): AccTransaction
    {
        $partner = PartnerService::partner();

        return OperationsService::create([
            'account_id' => $accountId, 'direction' => 'OUT', 'category' => 'PARTNER_REPAY', 'amount' => $amount, 'date' => $date, 'period' => null,
            'counterparty' => $partner?->full_name, 'description' => $comment ?: t('partner.invest.repayNote'), 'person_id' => null,
        ]);
    }

    public static function deleteRepayment(string $id): void
    {
        $row = AccTransaction::where('category', 'PARTNER_REPAY')->findOrFail($id);
        OperationsService::delete($row->id, 'Отменён возврат инвестору');
    }

    public static function accounts(): Collection
    {
        return AccAccount::where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'kind', 'currency']);
    }

    /** Расход из денег партнёра; с выбранным кошельком в бухгалтерии создаётся расход (категория «Расход из денег партнёра») с этого счёта. */
    public static function addSpending(array $d): PartnerSpending
    {
        return DB::transaction(function () use ($d) {
            $s = new PartnerSpending(['created_by_id' => access()->id()]);
            self::fill($s, $d);
            self::syncOperation($s, $d['account_id'] ?? null);
            $s->save();
            Audit::log('partner.spending.create', 'partner_spending', $s->id, ['title' => ['old' => null, 'new' => $s->title], 'amount' => ['old' => null, 'new' => (string) $s->amount.' '.$s->currency]]);

            return $s;
        });
    }

    public static function updateSpending(string $id, array $d): PartnerSpending
    {
        return DB::transaction(function () use ($id, $d) {
            $s = PartnerSpending::lockForUpdate()->findOrFail($id);
            $before = ['title' => $s->title, 'amount' => (string) $s->amount, 'account' => $s->account_id];
            self::fill($s, $d);
            self::syncOperation($s, $d['account_id'] ?? null);
            $s->save();
            Audit::log('partner.spending.update', 'partner_spending', $s->id, Audit::diff($before, ['title' => $s->title, 'amount' => (string) $s->amount, 'account' => $s->account_id], ['title', 'amount', 'account']));

            return $s;
        });
    }

    /** Записать в бухгалтерию все расходы без кошелька: с выбранного счёта. @return int сколько записано */
    public static function assignAccount(string $accountId): int
    {
        return DB::transaction(function () use ($accountId) {
            $n = 0;
            foreach (PartnerSpending::whereNull('account_id')->orderBy('date')->lockForUpdate()->get() as $s) {
                self::syncOperation($s, $accountId);
                $s->save();
                $n++;
            }
            Audit::log('partner.spending.assign', 'partner_spending', null, ['spendings' => ['old' => null, 'new' => $n.' → '.$accountId]]);

            return $n;
        });
    }

    private static function fill(PartnerSpending $s, array $d): void
    {
        $s->fill([
            'kind' => in_array($d['kind'], self::KINDS, true) ? $d['kind'] : 'PURCHASE', 'title' => trim($d['title']), 'quantity' => $d['quantity'] ?? 1,
            'amount' => $d['amount'], 'currency' => in_array($d['currency'] ?? 'UZS', Accounting::CURRENCIES, true) ? $d['currency'] : 'UZS',
            'date' => $d['date'], 'note' => ($d['note'] ?? null) ?: null,
            'period' => ($d['kind'] ?? null) === 'SALARY' && ! empty($d['period']) ? $d['period'] : null,
        ]);
    }

    /** Связанный расход бухгалтерии: старый удаляется, новый создаётся с выбранного счёта (валюта расхода — валюта счёта). */
    private static function syncOperation(PartnerSpending $s, ?string $accountId): void
    {
        if ($s->transaction_id) {
            OperationsService::delete($s->transaction_id, 'Изменён расход из денег партнёра');
            $s->transaction_id = null;
        }
        if (! $accountId) {
            $s->account_id = null;

            return;
        }
        $account = AccAccount::findOrFail($accountId);
        $s->currency = $account->currency;
        $op = OperationsService::create([
            'account_id' => $account->id, 'direction' => 'OUT', 'category' => 'PARTNER_SPEND', 'amount' => (string) $s->amount, 'date' => $s->date instanceof \DateTimeInterface ? $s->date->format('Y-m-d') : (string) $s->date,
            'period' => null, 'counterparty' => $s->title, 'description' => trim(($s->period ? t('partner.invest.salaryFor', ['month' => substr($s->period, 5, 2).'.'.substr($s->period, 0, 4)]).'. ' : '').($s->note ?: t('partner.invest.opNote'))), 'person_id' => null,
        ]);
        $s->account_id = $account->id;
        $s->transaction_id = $op->id;
    }

    public static function deleteSpending(string $id): void
    {
        DB::transaction(function () use ($id) {
            $s = PartnerSpending::lockForUpdate()->findOrFail($id);
            if ($s->transaction_id) {
                OperationsService::delete($s->transaction_id, 'Удалён расход из денег партнёра');
            }
            $s->delete();
            Audit::log('partner.spending.delete', 'partner_spending', $s->id, ['title' => ['old' => $s->title, 'new' => null]]);
        });
    }
}
