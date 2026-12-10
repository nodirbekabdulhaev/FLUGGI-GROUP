<?php

namespace App\Services\Accounting;

use App\Models\AccInvoice;
use App\Models\AccInvoiceLink;
use App\Models\AccTransaction;
use Brick\Math\BigDecimal;

/**
 * Дебиторка и акт сверки с клиентами: подтверждённые счёт-фактуры (долг клиента) минус оплаты клиента на банковские счета (наличные и карты не учитываются, возвраты вычитаются).
 * Клиент определяется по названию покупателя в счёт-фактуре; оплата относится к нему по совпадению названия контрагента или по привязке к его счёт-фактуре.
 * Положительное сальдо — клиент должен нам (счёт-фактура выставлена, оплаты ещё нет), отрицательное — наш долг (аванс клиента).
 */
final class Debtors
{
    /** @return array<string,array{key:string,name:string,inn:?string,invoices:list<AccInvoice>}> */
    private static function clients(string $date): array
    {
        $clients = [];
        foreach (AccInvoice::where('state', AccInvoice::ACCEPTED)->whereNotNull('invoice_date')->whereDate('invoice_date', '<=', $date)->orderBy('invoice_date')->get() as $i) {
            $key = EInvoices::nameKey($i->buyer_name);
            if ($key === '') {
                continue;
            }
            $clients[$key] ??= ['key' => $key, 'name' => (string) $i->buyer_name, 'inn' => $i->buyer_inn, 'invoices' => []];
            $clients[$key]['invoices'][] = $i;
        }

        return $clients;
    }

    private static function clientOf(string $paymentKey, array $clients, ?string $inn = null): ?string
    {
        if ($inn) {
            foreach ($clients as $k => $c) {
                if ($c['inn'] && preg_replace('/\D+/', '', (string) $c['inn']) === $inn) {
                    return $k;
                }
            }
        }
        if (isset($clients[$paymentKey])) {
            return $paymentKey;
        }
        foreach (array_keys($clients) as $k) {
            if (InvoicesService::sameName($k, $paymentKey)) {
                return $k;
            }
        }

        return null;
    }

    /**
     * Оплаты и возвраты клиентов до даты по каждому клиенту: [ключ => список [tx, сумма UZS со знаком]].
     *
     * @return array<string,list<array{tx:AccTransaction,amount:BigDecimal}>>
     */
    private static function payments(array $clients, string $date): array
    {
        $linkedClient = [];
        foreach (AccInvoiceLink::query()->with('invoice')->get() as $l) {
            $k = $l->invoice ? EInvoices::nameKey($l->invoice->buyer_name) : '';
            if ($k !== '' && isset($clients[$k])) {
                $linkedClient[$l->transaction_id] = $k;
            }
        }
        $out = [];
        $txs = AccTransaction::query()->with(['account', 'payment:id,amount_uzs'])->where(fn ($w) => $w->where(fn ($i) => $i->where('direction', 'IN')->where('category', 'CLIENT_PAYMENT'))->orWhere(fn ($o) => InvoicesService::refunds($o)))
            ->whereDate('date', '<=', $date)->whereHas('account', fn ($a) => $a->where('kind', 'BANK'))->orderBy('date')->get();
        foreach ($txs as $t) {
            $k = $linkedClient[$t->id] ?? self::clientOf(EInvoices::nameKey($t->counterparty), $clients, InvoicesService::txInn($t));
            $uzs = InvoicesService::uzs($t);
            if ($k === null || $uzs === null) {
                continue;
            }
            $out[$k][] = ['tx' => $t, 'amount' => $t->direction === 'IN' ? $uzs : $uzs->negated()];
        }

        return $out;
    }

    /** Сальдо по клиентам на конец дня: выставлено, оплачено, долг (только ненулевые), по убыванию долга. */
    public static function list(string $date): array
    {
        $clients = self::clients($date);
        $paid = self::payments($clients, $date);
        $rows = [];
        foreach ($clients as $k => $c) {
            $inv = array_reduce($c['invoices'], fn (BigDecimal $s, $i) => $s->plus((string) $i->amount), BigDecimal::zero());
            $pay = array_reduce($paid[$k] ?? [], fn (BigDecimal $s, $p) => $s->plus($p['amount']), BigDecimal::zero());
            $balance = $inv->minus($pay);
            $rows[] = ['key' => $k, 'name' => $c['name'], 'inn' => $c['inn'], 'count' => count($c['invoices']), 'invoiced' => $inv, 'paid' => $pay, 'balance' => $balance];
        }
        usort($rows, fn ($a, $b) => $b['balance']->compareTo($a['balance']));

        return $rows;
    }

    /**
     * Акт сверки с клиентом за период: входящее сальдо, движения (счёт-фактуры — долг клиента, оплаты — погашение) с нарастающим итогом, исходящее сальдо.
     *
     * @return array{name:string,inn:?string,opening:BigDecimal,rows:list<array>,closing:BigDecimal}|null
     */
    public static function act(string $key, ?string $from, string $to): ?array
    {
        $clients = self::clients($to);
        if (! isset($clients[$key])) {
            return null;
        }
        $paid = self::payments($clients, $to);
        $events = [];
        foreach ($clients[$key]['invoices'] as $i) {
            $events[] = ['date' => $i->invoice_date->toDateString(), 'doc' => t('accounting.act.docInvoice', ['number' => $i->number]), 'debit' => BigDecimal::of((string) $i->amount), 'credit' => BigDecimal::zero()];
        }
        foreach ($paid[$key] ?? [] as $p) {
            $isIn = $p['tx']->direction === 'IN';
            $events[] = ['date' => $p['tx']->date->toDateString(), 'doc' => ($isIn ? t('accounting.act.docPayment') : t('accounting.act.docRefund')).' · '.$p['tx']->account?->name,
                'debit' => $isIn ? BigDecimal::zero() : $p['amount']->negated(), 'credit' => $isIn ? $p['amount'] : BigDecimal::zero()];
        }
        usort($events, fn ($a, $b) => [$a['date'], $a['debit']->isZero() ? 1 : 0] <=> [$b['date'], $b['debit']->isZero() ? 1 : 0]);
        $opening = BigDecimal::zero();
        $rows = [];
        $run = BigDecimal::zero();
        foreach ($events as $e) {
            $run = $run->plus($e['debit'])->minus($e['credit']);
            if ($from !== null && $e['date'] < $from) {
                $opening = $run;

                continue;
            }
            $rows[] = $e + ['balance' => $run];
        }

        return ['name' => $clients[$key]['name'], 'inn' => $clients[$key]['inn'], 'opening' => $opening, 'rows' => $rows, 'closing' => $run];
    }
}
