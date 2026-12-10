<?php

namespace App\Services\Accounting;

use App\Exceptions\BusinessRule;
use App\Models\AccInvoice;
use App\Models\AccTransaction;
use App\Support\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Счёт-фактуры по приходам от клиентов. Налоговая принимает выручку только по счёт-фактуре: в годовой отчёт приход попадает
 * по дате счёт-фактуры, а приход без неё (или со счёт-фактурой следующего года) — аванс.
 */
final class InvoicesService
{
    public static function set(string $id, string $number, string $date): AccTransaction
    {
        return DB::transaction(function () use ($id, $number, $date) {
            $row = self::row($id);
            $before = ['invoice_number' => $row->invoice_number, 'invoice_date' => $row->invoice_date?->toDateString()];
            $row->forceFill(['invoice_number' => $number, 'invoice_date' => $date])->save();
            // Та же принятая счёт-фактура из загруженной выгрузки — связываем с этим приходом
            if (! AccInvoice::where('transaction_id', $row->id)->exists()) {
                AccInvoice::where('state', AccInvoice::ACCEPTED)->whereNull('transaction_id')->where('number', $number)->whereDate('invoice_date', $date)->limit(1)->update(['transaction_id' => $row->id]);
            }
            Audit::log('accounting.operation.invoice', 'acc_transaction', $row->id, Audit::diff($before, ['invoice_number' => $number, 'invoice_date' => $date], ['invoice_number', 'invoice_date']));

            return $row;
        });
    }

    public static function clear(string $id): AccTransaction
    {
        return DB::transaction(function () use ($id) {
            $row = self::row($id);
            $before = ['invoice_number' => $row->invoice_number, 'invoice_date' => $row->invoice_date?->toDateString()];
            $row->forceFill(['invoice_number' => null, 'invoice_date' => null])->save();
            AccInvoice::where('transaction_id', $row->id)->update(['transaction_id' => null]);
            Audit::log('accounting.operation.invoice', 'acc_transaction', $row->id, Audit::diff($before, ['invoice_number' => null, 'invoice_date' => null], ['invoice_number', 'invoice_date']));

            return $row;
        });
    }

    /**
     * Авансы на конец года: приходы от клиентов до конца года включительно без счёт-фактуры или со счёт-фактурой позже.
     *
     * @return Collection<int,AccTransaction>
     */
    public static function advances(int $year): Collection
    {
        $end = $year.'-12-31';

        return AccTransaction::query()->with(['account', 'payment:id,number'])
            ->where('direction', 'IN')->where('category', 'CLIENT_PAYMENT')->whereDate('date', '<=', $end)
            ->where(fn ($w) => $w->whereNull('invoice_date')->orWhereDate('invoice_date', '>', $end))
            ->orderBy('date')->orderBy('created_at')->get();
    }

    /** Итог по валютам счетов. @return array<string,string> */
    public static function totals(Collection $rows): array
    {
        $sum = [];
        foreach ($rows as $r) {
            $cur = $r->account?->currency ?? 'UZS';
            $sum[$cur] = ($sum[$cur] ?? BigDecimal::zero())->plus((string) $r->amount);
        }

        return array_map(fn ($v) => (string) $v->toScale(2), $sum);
    }

    private static function row(string $id): AccTransaction
    {
        $row = AccTransaction::lockForUpdate()->findOrFail($id);
        if ($row->direction !== 'IN' || $row->category !== 'CLIENT_PAYMENT') {
            throw new BusinessRule(t('accounting.invoice.onlyClientPayment'));
        }

        return $row;
    }
}
