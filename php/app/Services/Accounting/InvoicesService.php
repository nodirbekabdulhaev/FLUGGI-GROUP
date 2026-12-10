<?php

namespace App\Services\Accounting;

use App\Exceptions\BusinessRule;
use App\Models\AccInvoice;
use App\Models\AccInvoiceLink;
use App\Models\AccTransaction;
use App\Support\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Связь счёт-фактур с приходами от клиентов. Налоговая принимает выручку только по счёт-фактуре: приход попадает в годовой отчёт и в базу
 * IT Park по дате счёт-фактуры, которой он покрыт. Одна оплата может покрывать несколько счёт-фактур (сумма в UZS), одна счёт-фактура — оплачиваться
 * частями. Часть оплаты, не покрытая счёт-фактурами, — аванс. Только банковские счета: у наличных и карт счёт-фактур нет.
 */
final class InvoicesService
{
    /**
     * Условие «возврат клиенту»: расход со статьёй «Оплата клиента» либо прочий расход, в назначении которого сказано «возврат/қайтариш»
     * (так выписка часто попадает в «Прочий расход»).
     */
    public static function refunds($q)
    {
        return $q->where('direction', 'OUT')->where(fn ($w) => $w->where('category', 'CLIENT_PAYMENT')->orWhere(fn ($o) => $o->where('category', 'OTHER')->where(function ($d) {
            foreach (BankRules::REFUND as $word) {
                $d->orWhereRaw('LOWER(description) LIKE ?', ['%'.mb_strtolower($word).'%']);
            }
        })));
    }

    /** Приход от клиента на банковский счёт: единственный вид операций, к которым привязываются счёт-фактуры. */
    public static function eligible(AccTransaction $t): bool
    {
        return $t->direction === 'IN' && $t->category === 'CLIENT_PAYMENT' && $t->account && $t->account->kind === 'BANK';
    }

    /** Сумма операции в UZS (null — нет курса). */
    public static function uzs(AccTransaction $t): ?BigDecimal
    {
        $t->loadMissing(['account', 'payment:id,amount_uzs']);

        return Accounting::toUzs((string) $t->amount, $t->account?->currency ?? 'UZS', $t->date->toDateString(), $t->payment?->amount_uzs === null ? null : (string) $t->payment->amount_uzs);
    }

    private static function dec(string $v): BigDecimal
    {
        return BigDecimal::of($v);
    }

    /** Покрыто счёт-фактурами по операциям: [id операции => сумма]. */
    private static function coveredByTx(array $txIds): array
    {
        if (! $txIds) {
            return [];
        }

        return AccInvoiceLink::query()->whereIn('transaction_id', $txIds)->selectRaw('transaction_id, SUM(amount) AS s')->groupBy('transaction_id')->pluck('s', 'transaction_id')->map(fn ($v) => self::dec((string) $v))->all();
    }

    private static function paidByInvoice(array $invIds): array
    {
        if (! $invIds) {
            return [];
        }

        return AccInvoiceLink::query()->whereIn('invoice_id', $invIds)->selectRaw('invoice_id, SUM(amount) AS s')->groupBy('invoice_id')->pluck('s', 'invoice_id')->map(fn ($v) => self::dec((string) $v))->all();
    }

    public static function remainingTx(AccTransaction $t): BigDecimal
    {
        $total = self::uzs($t) ?? BigDecimal::zero();

        return BigDecimal::max($total->minus(self::coveredByTx([$t->id])[$t->id] ?? BigDecimal::zero()), BigDecimal::zero());
    }

    public static function remainingInvoice(AccInvoice $i): BigDecimal
    {
        return BigDecimal::max(self::dec((string) $i->amount)->minus(self::paidByInvoice([$i->id])[$i->id] ?? BigDecimal::zero()), BigDecimal::zero());
    }

    /** Покрыть часть счёт-фактуры оплатой: сумма в UZS не больше остатка ни у оплаты, ни у счёт-фактуры. */
    public static function allocate(string $invoiceId, string $txId, string $amount): AccInvoiceLink
    {
        return DB::transaction(function () use ($invoiceId, $txId, $amount) {
            $inv = AccInvoice::lockForUpdate()->findOrFail($invoiceId);
            $tx = AccTransaction::lockForUpdate()->findOrFail($txId);
            $amount = self::dec($amount)->toScale(2);
            if (! $amount->isPositive()) {
                throw new BusinessRule(t('accounting.invoice.amountRequired'));
            }
            if ($inv->state !== AccInvoice::ACCEPTED) {
                throw new BusinessRule(t('accounting.invoice.notAccepted'));
            }
            if (! self::eligible($tx)) {
                throw new BusinessRule(t('accounting.invoice.onlyClientPayment'));
            }
            if (self::uzs($tx) === null) {
                throw new BusinessRule(t('accounting.invoice.noRate'));
            }
            if ($amount->isGreaterThan(self::remainingTx($tx))) {
                throw new BusinessRule(t('accounting.invoice.overPayment', ['left' => money((string) self::remainingTx($tx)->toScale(2))]));
            }
            if ($amount->isGreaterThan(self::remainingInvoice($inv))) {
                throw new BusinessRule(t('accounting.invoice.overInvoice', ['left' => money((string) self::remainingInvoice($inv)->toScale(2))]));
            }
            $link = AccInvoiceLink::where('invoice_id', $inv->id)->where('transaction_id', $tx->id)->first();
            $old = $link ? (string) $link->amount : null;
            if ($link) {
                $link->forceFill(['amount' => (string) self::dec((string) $link->amount)->plus($amount)->toScale(2)])->save();
            } else {
                $link = AccInvoiceLink::create(['invoice_id' => $inv->id, 'transaction_id' => $tx->id, 'amount' => (string) $amount, 'created_by_id' => access()->id()]);
            }
            Audit::log('accounting.invoice.link', 'acc_transaction', $tx->id, ['invoice' => ['old' => $old, 'new' => $inv->number.' · '.$link->amount]]);

            return $link;
        });
    }

    public static function unlink(string $linkId): void
    {
        DB::transaction(function () use ($linkId) {
            $link = AccInvoiceLink::lockForUpdate()->findOrFail($linkId);
            $inv = AccInvoice::find($link->invoice_id);
            Audit::log('accounting.invoice.unlink', 'acc_transaction', $link->transaction_id, ['invoice' => ['old' => ($inv?->number ?? '').' · '.$link->amount, 'new' => null]]);
            $link->delete();
            if ($inv && str_starts_with($inv->external_id, 'manual:')) {
                $inv->delete();   // введённая вручную счёт-фактура без оплат не нужна
            }
        });
    }

    /** Вручную отметить статус выгруженной счёт-фактуры (следующий импорт выгрузки уточнит его). Не подтверждённая — без оплат; ручная копия объединяется с настоящей. */
    public static function setState(string $id, string $state): AccInvoice
    {
        return DB::transaction(function () use ($id, $state) {
            $inv = AccInvoice::lockForUpdate()->findOrFail($id);
            if (str_starts_with($inv->external_id, 'manual:')) {
                throw new BusinessRule(t('accounting.einvoice.manualState'));
            }
            if (! in_array($state, [AccInvoice::ACCEPTED, AccInvoice::PENDING, AccInvoice::CANCELLED], true)) {
                throw new BusinessRule(t('accounting.einvoice.badState'));
            }
            $old = $inv->state;
            $label = ['ACCEPTED' => 'Подтверждён', 'PENDING' => 'Ожидает подписи', 'CANCELLED' => 'Отменён'][$state];
            $inv->update(['state' => $state, 'status' => $label]);
            if ($state !== AccInvoice::ACCEPTED) {
                AccInvoiceLink::where('invoice_id', $inv->id)->delete();
            }
            Audit::log('accounting.invoice.state', 'acc_invoice', $inv->id, ['state' => ['old' => $old, 'new' => $state]]);
            if ($state === AccInvoice::ACCEPTED) {
                self::mergeManual();
            }

            return $inv;
        });
    }

    /** Удалить счёт-фактуру, введённую вручную (выгруженные из платформы не удаляются — они вернутся при импорте). */
    public static function destroyManual(string $id): void
    {
        DB::transaction(function () use ($id) {
            $inv = AccInvoice::lockForUpdate()->findOrFail($id);
            if (! str_starts_with($inv->external_id, 'manual:')) {
                throw new BusinessRule(t('accounting.einvoice.onlyManual'));
            }
            Audit::log('accounting.invoice.delete', 'acc_invoice', $inv->id, ['invoice' => ['old' => $inv->number.' · '.$inv->amount, 'new' => null]]);
            AccInvoiceLink::withoutGlobalScopes()->where('invoice_id', $inv->id)->delete();
            $inv->delete();
        });
    }

    /** Счёт-фактура, которой нет в выгрузке: вводится по номеру, дате и сумме; сразу покрывается этой оплатой. */
    public static function manual(string $txId, string $number, string $date, ?string $amount): AccInvoiceLink
    {
        return DB::transaction(function () use ($txId, $number, $date, $amount) {
            $tx = AccTransaction::with('account')->lockForUpdate()->findOrFail($txId);
            if (! self::eligible($tx)) {
                throw new BusinessRule(t('accounting.invoice.onlyClientPayment'));
            }
            $left = self::remainingTx($tx);
            $sum = $amount === null || trim($amount) === '' ? $left : self::dec($amount)->toScale(2);
            if (! $sum->isPositive() || $sum->isGreaterThan($left)) {
                throw new BusinessRule(t('accounting.invoice.overPayment', ['left' => money((string) $left->toScale(2))]));
            }
            $twin = self::realTwin(new AccInvoice(['number' => $number, 'buyer_name' => $tx->counterparty]));
            if ($twin) {   // такая счёт-фактура уже есть в выгрузке — прикрепляем к ней, сколько она ещё не оплачена
                $take = BigDecimal::min($sum, self::remainingInvoice($twin));
                if (! $take->isPositive()) {
                    throw new BusinessRule(t('accounting.invoice.overInvoice', ['left' => money('0')]));
                }

                return self::allocate($twin->id, $tx->id, (string) $take->toScale(2));
            }
            $inv = AccInvoice::create(['external_id' => 'manual:'.Str::uuid(), 'number' => $number, 'invoice_date' => $date, 'status' => t('accounting.einvoice.manual'), 'state' => AccInvoice::ACCEPTED,
                'buyer_name' => $tx->counterparty, 'amount' => (string) $sum]);

            return self::allocate($inv->id, $tx->id, (string) $sum);
        });
    }

    /** Оплаты, куда можно отнести счёт-фактуру, ближайшие по названию клиента и дате первыми. */
    public static function candidatesForInvoice(AccInvoice $inv): Collection
    {
        $key = EInvoices::nameKey($inv->buyer_name);
        $txs = AccTransaction::query()->with(['account', 'payment:id,amount_uzs'])->where('direction', 'IN')->where('category', 'CLIENT_PAYMENT')
            ->whereHas('account', fn ($a) => $a->where('kind', 'BANK'))->orderByDesc('date')->limit(500)->get();
        $covered = self::coveredByTx($txs->pluck('id')->all());

        return $txs->map(function ($t) use ($covered, $key, $inv) {
            $total = self::uzs($t);
            $left = $total ? BigDecimal::max($total->minus($covered[$t->id] ?? BigDecimal::zero()), BigDecimal::zero()) : BigDecimal::zero();

            return ['id' => $t->id, 'date' => $t->date->format('d.m.Y'), 'who' => (string) $t->counterparty, 'account' => $t->account?->name, 'total' => $total ? (string) $total->toScale(2) : null, 'left' => (string) $left->toScale(2),
                'match' => self::sameParty($inv->buyer_inn, $key, self::txInn($t), EInvoices::nameKey($t->counterparty)), 'diff' => $inv->invoice_date ? abs($t->date->diffInDays($inv->invoice_date)) : 9999];
        })->filter(fn ($c) => BigDecimal::of($c['left'])->isPositive())
            ->sortBy([['match', 'desc'], ['diff', 'asc']])->take(60)->values();
    }

    /** Принятые счёт-фактуры с остатком, куда можно отнести оплату. */
    public static function candidatesForTx(AccTransaction $t): Collection
    {
        $key = EInvoices::nameKey($t->counterparty);
        $invs = AccInvoice::query()->where('state', AccInvoice::ACCEPTED)->orderByDesc('invoice_date')->limit(500)->get();
        $paid = self::paidByInvoice($invs->pluck('id')->all());

        return $invs->map(function ($i) use ($paid, $key, $t) {
            $left = BigDecimal::max(self::dec((string) $i->amount)->minus($paid[$i->id] ?? BigDecimal::zero()), BigDecimal::zero());

            return ['id' => $i->id, 'date' => $i->invoice_date?->format('d.m.Y'), 'number' => $i->number, 'who' => (string) $i->buyer_name, 'total' => (string) $i->amount, 'left' => (string) $left->toScale(2),
                'match' => self::sameParty(self::txInn($t), $key, $i->buyer_inn, EInvoices::nameKey($i->buyer_name)), 'diff' => $i->invoice_date ? abs($t->date->diffInDays($i->invoice_date)) : 9999];
        })->filter(fn ($c) => BigDecimal::of($c['left'])->isPositive())
            ->sortBy([['match', 'desc'], ['diff', 'asc']])->take(60)->values();
    }

    /** ИНН контрагента из назначения платежа банковской выписки («ИНН: 206727144»). */
    public static function txInn(AccTransaction $t): ?string
    {
        return preg_match('/(?:ИНН|INN|STIR)\s*[:№]?\s*(\d{9}|\d{14})/ui', (string) $t->description, $m) ? $m[1] : null;
    }

    /** Тот же клиент: если ИНН известны с обеих сторон — по ИНН, иначе по названию. */
    public static function sameParty(?string $innA, string $keyA, ?string $innB, string $keyB): bool
    {
        $a = preg_replace('/\D+/', '', (string) $innA);
        $b = preg_replace('/\D+/', '', (string) $innB);

        return $a !== '' && $b !== '' ? $a === $b : self::sameName($keyA, $keyB);
    }

    public static function sameName(string $a, string $b): bool
    {
        return strlen($a) >= 3 && strlen($b) >= 3 && ($a === $b || str_contains($a, $b) || str_contains($b, $a));
    }

    /**
     * Авансы на конец дня $date: банковские приходы от клиентов до даты включительно и часть, не покрытая счёт-фактурами, датированными до даты включительно.
     *
     * @return list<array{tx:AccTransaction,total:BigDecimal,covered:BigDecimal,remaining:BigDecimal}>
     */
    public static function advanceRows(string $date): array
    {
        $txs = AccTransaction::query()->with(['account', 'payment:id,amount_uzs', 'invoiceLinks'])->where('direction', 'IN')->where('category', 'CLIENT_PAYMENT')
            ->whereDate('date', '<=', $date)->whereHas('account', fn ($a) => $a->where('kind', 'BANK'))->orderBy('date')->orderBy('created_at')->get();
        $refunds = self::refunds(AccTransaction::query()->with(['account', 'payment:id,amount_uzs']))->whereDate('date', '<=', $date)->whereHas('account', fn ($a) => $a->where('kind', 'BANK'))->get();
        $out = [];
        foreach ($txs as $t) {
            $total = self::uzs($t);
            if ($total === null) {
                continue;
            }
            $covered = BigDecimal::zero();
            foreach ($t->invoiceLinks as $l) {
                if ($l->invoice && $l->invoice->state === AccInvoice::ACCEPTED && $l->invoice->invoice_date && $l->invoice->invoice_date->toDateString() <= $date) {
                    $covered = $covered->plus((string) $l->amount);
                }
            }
            $rest = BigDecimal::max($total->minus($covered), BigDecimal::zero());
            if ($rest->isPositive()) {
                $out[] = ['tx' => $t, 'total' => $total, 'covered' => $covered, 'remaining' => $rest];
            }
        }
        // Возврат клиенту уменьшает его авансы — сначала самые поздние оплаты (ошибочная оплата обычно последняя)
        foreach ($refunds as $r) {
            $left = self::uzs($r) ?? BigDecimal::zero();
            $key = EInvoices::nameKey($r->counterparty);
            for ($i = count($out) - 1; $i >= 0 && $left->isPositive(); $i--) {
                if (! self::sameName($key, EInvoices::nameKey($out[$i]['tx']->counterparty))) {
                    continue;
                }
                $cut = BigDecimal::min($left, $out[$i]['remaining']);
                $out[$i]['remaining'] = $out[$i]['remaining']->minus($cut);
                $left = $left->minus($cut);
            }
        }

        return array_values(array_filter($out, fn ($r) => $r['remaining']->isPositive()));
    }

    public static function advances(int $year): array
    {
        return self::advanceRows($year.'-12-31');
    }

    /** Итог авансов, UZS. */
    public static function advanceTotal(string $date): BigDecimal
    {
        return array_reduce(self::advanceRows($date), fn (BigDecimal $s, $r) => $s->plus($r['remaining']), BigDecimal::zero());
    }

    /** Реальная (из выгрузки) подтверждённая счёт-фактура с тем же номером и клиентом, что у введённой вручную. */
    private static function realTwin(AccInvoice $manual): ?AccInvoice
    {
        $key = EInvoices::nameKey($manual->buyer_name);
        $best = null;
        foreach (AccInvoice::where('state', AccInvoice::ACCEPTED)->where('number', $manual->number)->where('external_id', 'not like', 'manual:%')->orderBy('invoice_date')->get() as $i) {
            if (self::sameName($key, EInvoices::nameKey($i->buyer_name)) && (! $best || (self::remainingInvoice($i)->isPositive() && ! self::remainingInvoice($best)->isPositive()))) {
                $best = $i;
            }
        }

        return $best;
    }

    /**
     * Введённые вручную счёт-фактуры, которые на самом деле есть в выгрузке (тот же номер и клиент): оплаты переносятся на настоящую счёт-фактуру
     * по порядку дат, но не больше её суммы — лишнее остаётся авансом; ручная запись удаляется. Возвращает число объединённых.
     */
    public static function mergeManual(): int
    {
        $n = 0;
        DB::transaction(function () use (&$n) {
            foreach (AccInvoice::where('external_id', 'like', 'manual:%')->where('state', AccInvoice::ACCEPTED)->get() as $m) {
                $real = self::realTwin($m);
                if (! $real) {
                    continue;
                }
                $links = AccInvoiceLink::with('transaction')->where('invoice_id', $m->id)->get()->sortBy(fn ($l) => $l->transaction?->date?->toDateString().$l->created_at)->values();
                $m->links()->delete();
                $m->delete();
                foreach ($links as $l) {
                    $take = BigDecimal::min(self::dec((string) $l->amount), self::remainingInvoice($real));
                    if ($take->isPositive()) {
                        $existing = AccInvoiceLink::where('invoice_id', $real->id)->where('transaction_id', $l->transaction_id)->first();
                        $existing ? $existing->forceFill(['amount' => (string) self::dec((string) $existing->amount)->plus($take)->toScale(2)])->save()
                            : AccInvoiceLink::create(['invoice_id' => $real->id, 'transaction_id' => $l->transaction_id, 'amount' => (string) $take->toScale(2)]);
                    }
                }
                $n++;
            }
        });

        return $n;
    }

    /** Дебиторка на конец дня: подтверждённые счёт-фактуры до даты минус банковские оплаты, прикреплённые к ним до даты, UZS. */
    public static function receivablesAt(string $date): BigDecimal
    {
        $invs = AccInvoice::query()->where('state', AccInvoice::ACCEPTED)->whereNotNull('invoice_date')->whereDate('invoice_date', '<=', $date)->get(['id', 'amount']);
        if ($invs->isEmpty()) {
            return BigDecimal::zero();
        }
        $paid = DB::table('acc_invoice_links as l')->join('acc_transactions as t', 't.id', '=', 'l.transaction_id')->whereNull('t.deleted_at')->whereDate('t.date', '<=', $date)
            ->whereIn('l.invoice_id', $invs->pluck('id'))->selectRaw('l.invoice_id, SUM(l.amount) AS s')->groupBy('l.invoice_id')->pluck('s', 'invoice_id');
        $sum = BigDecimal::zero();
        foreach ($invs as $i) {
            $sum = $sum->plus(BigDecimal::max(self::dec((string) $i->amount)->minus((string) ($paid[$i->id] ?? 0)), BigDecimal::zero()));
        }

        return $sum;
    }
}
