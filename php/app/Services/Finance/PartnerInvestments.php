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
        $spent = array_fill_keys(self::KINDS, BigDecimal::zero());
        $spendings = PartnerSpending::orderByDesc('date')->orderByDesc('created_at')->get();
        foreach ($spendings as $s) {
            $s->setAttribute('amount_uzs', self::uzs((string) $s->amount, $s->currency, $s->date->toDateString()));
            $spent[$s->kind] = $spent[$s->kind]->plus($s->amount_uzs);
        }
        $spentTotal = array_reduce($spent, fn (BigDecimal $c, BigDecimal $v) => $c->plus($v), BigDecimal::zero());

        return [
            'contributions' => $contributions, 'spendings' => $spendings,
            'totals' => ['received' => $in, 'spent' => $spentTotal, 'left' => $in->minus($spentTotal), 'byKind' => $spent],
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

    public static function accounts(): Collection
    {
        return AccAccount::where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'kind', 'currency']);
    }

    public static function addSpending(array $d): PartnerSpending
    {
        return DB::transaction(function () use ($d) {
            $s = PartnerSpending::create([
                'kind' => in_array($d['kind'], self::KINDS, true) ? $d['kind'] : 'PURCHASE', 'title' => trim($d['title']), 'quantity' => $d['quantity'] ?? 1,
                'amount' => $d['amount'], 'currency' => in_array($d['currency'] ?? 'UZS', Accounting::CURRENCIES, true) ? $d['currency'] : 'UZS',
                'date' => $d['date'], 'note' => ($d['note'] ?? null) ?: null, 'created_by_id' => access()->id(),
            ]);
            Audit::log('partner.spending.create', 'partner_spending', $s->id, ['title' => ['old' => null, 'new' => $s->title], 'amount' => ['old' => null, 'new' => (string) $s->amount.' '.$s->currency]]);

            return $s;
        });
    }

    public static function deleteSpending(string $id): void
    {
        DB::transaction(function () use ($id) {
            $s = PartnerSpending::lockForUpdate()->findOrFail($id);
            $s->delete();
            Audit::log('partner.spending.delete', 'partner_spending', $s->id, ['title' => ['old' => $s->title, 'new' => null]]);
        });
    }
}
