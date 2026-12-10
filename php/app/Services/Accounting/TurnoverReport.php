<?php

namespace App\Services\Accounting;

use App\Services\Analytics\Sheet;
use App\Support\Audit;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Отчёты по подтверждённым счёт-фактурам: «по обороту» (налог с оборота) и «IT Park» (1 % от оборота).
 * База обоих — счёт-фактуры с датой в месяце, один в один с оборотом, который видит налоговая.
 * IT Park дополнительно ведёт помесячный дебет/кредит: начислено (дебет) и уплачено в IT Park (кредит) с начала года.
 */
final class TurnoverReport
{
    public const KINDS = ['turnover' => 'TAX_TURNOVER', 'itpark' => 'TAX_ITPARK'];

    private const RATE = ['turnover' => 'turnoverRate', 'itpark' => 'itparkRate'];

    /**
     * @return array{kind:string,period:string,rows:Collection,total:BigDecimal,rate:string,tax:BigDecimal,ledger:array,ledgerTotals:array}
     */
    public static function build(string $kind, string $period): array
    {
        [$a, $b] = Accounting::monthDates($period);
        $rows = TaxesService::incomeRows($a, $b);
        $total = $rows->reduce(fn (BigDecimal $c, $r) => $c->plus($r->uzs), BigDecimal::zero());
        $rate = Accounting::settingsFor($period)[self::RATE[$kind]];
        $ledger = self::ledger($kind, $period);

        return ['kind' => $kind, 'period' => $period, 'rows' => $rows, 'total' => $total, 'rate' => $rate, 'tax' => Accounting::pct($total, $rate),
            'ledger' => $ledger['rows'], 'ledgerTotals' => $ledger['totals']];
    }

    /**
     * Помесячный дебет (начислено) / кредит (уплачено) за год отчёта; остаток — долг (+) или переплата (−).
     * Учёт идёт от начала учёта (настройки: «Начало учёта» и сальдо IT Park на этот месяц), дальше остаток сам переходит из месяца в месяц и из года в год.
     */
    private static function ledger(string $kind, string $period): array
    {
        $s = Accounting::settingsFor($period);
        $yearStart = substr($period, 0, 4).'-01';
        $start = $s['taxBalanceFrom'] !== '' && $s['taxBalanceFrom'] <= $period ? $s['taxBalanceFrom'] : $yearStart;
        $balance = $kind === 'itpark' && $s['taxBalanceFrom'] !== '' && $start === $s['taxBalanceFrom'] ? Accounting::dec($s['taxOpeningItpark']) : BigDecimal::zero();
        [$a] = Accounting::monthDates($start);
        [, $b] = Accounting::monthDates($period);
        $base = [];
        foreach (TaxesService::incomeRows($a, $b) as $r) {
            $base[$r->month] = ($base[$r->month] ?? BigDecimal::zero())->plus($r->uzs);
        }
        $paid = TaxesService::paidByMonth(self::KINDS[$kind], $start, $period);
        $rows = [];
        $debit = $credit = BigDecimal::zero();
        for ($m = CarbonImmutable::createFromFormat('!Y-m', $start); $m->format('Y-m') <= $period; $m = $m->addMonthNoOverflow()) {
            $k = $m->format('Y-m');
            $turn = $base[$k] ?? BigDecimal::zero();
            $d = Accounting::pct($turn, Accounting::settingsFor($k)[self::RATE[$kind]]);
            $c = $paid[$k] ?? BigDecimal::zero();
            $opening = $balance;
            $balance = $balance->plus($d)->minus($c);
            if ($k >= $yearStart) {
                $debit = $debit->plus($d);
                $credit = $credit->plus($c);
                $rows[] = ['month' => $k, 'turnover' => $turn, 'opening' => $opening, 'debit' => $d, 'credit' => $c, 'balance' => $balance];
            }
        }

        return ['rows' => $rows, 'totals' => ['debit' => $debit, 'credit' => $credit, 'balance' => $balance]];
    }

    /** @return array{body:string,filename:string} */
    public static function export(string $kind, string $period): array
    {
        $r = self::build($kind, $period);
        $f = fn (BigDecimal $v) => (float) (string) $v;
        $title = t('accounting.report.kind.'.$kind);
        $invoices = new Sheet($title, [
            ['header' => t('accounting.einvoice.number'), 'width' => 18], ['header' => t('accounting.fields.date'), 'date' => true],
            ['header' => t('accounting.einvoice.buyer'), 'width' => 34], ['header' => 'ИНН', 'width' => 14], ['header' => t('accounting.report.contract'), 'width' => 22],
            ['header' => t('accounting.fields.amount'), 'money' => true, 'width' => 18],
        ], $r['rows']->map(fn ($x) => [$x->number, CarbonImmutable::parse($x->date->format('Y-m-d')), $x->counterparty, $x->inn, $x->contract, $f($x->uzs)])->all());
        $sheets = [$invoices];
        if ($kind === 'itpark') {
            $sheets[] = new Sheet(t('accounting.report.ledger'), [
                ['header' => t('accounting.fields.month'), 'width' => 12], ['header' => t('accounting.report.turnover'), 'money' => true, 'width' => 18],
                ['header' => t('accounting.report.opening'), 'money' => true, 'width' => 18], ['header' => t('accounting.report.debit'), 'money' => true, 'width' => 18],
                ['header' => t('accounting.report.credit'), 'money' => true, 'width' => 18], ['header' => t('accounting.report.balance'), 'money' => true, 'width' => 18],
            ], array_map(fn ($l) => [$l['month'], $f($l['turnover']), $f($l['opening']), $f($l['debit']), $f($l['credit']), $f($l['balance'])], $r['ledger']));
        }
        DB::transaction(fn () => Audit::log('export.run', 'acc_tax_report', null, ['export' => ['old' => null, 'new' => ['kind' => $kind, 'period' => $period, 'rows' => $r['rows']->count()]]]));

        return ['body' => Sheet::xlsx($sheets), 'filename' => 'fluggi-'.$kind.'-'.$period.'.xlsx'];
    }
}
