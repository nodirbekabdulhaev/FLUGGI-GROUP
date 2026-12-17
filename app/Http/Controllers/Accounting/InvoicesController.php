<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AccInvoice;
use App\Models\AccTransaction;
use App\Services\Accounting\Debtors;
use App\Services\Accounting\EInvoices;
use App\Services\Accounting\InvoicesService;
use App\Support\Format;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Счёт-фактуры по приходам от клиентов и вкладка «Авансы». */
class InvoicesController extends Controller
{
    /** Данные для окна «Счёт-фактуры прихода»: покрытие, связи и подходящие счёт-фактуры. */
    public function txPanel(string $id): JsonResponse
    {
        $tx = AccTransaction::with(['account', 'payment:id,amount_uzs', 'invoiceLinks'])->findOrFail($id);
        abort_unless(InvoicesService::eligible($tx), 404);
        $total = InvoicesService::uzs($tx);

        return response()->json([
            'mode' => 'tx', 'id' => $tx->id,
            'title' => d($tx->date).' · '.($tx->counterparty ?: '—').' · '.money($tx->amount, $tx->account?->currency ?? 'UZS'),
            'total' => $total ? (string) $total->toScale(2) : null, 'left' => (string) InvoicesService::remainingTx($tx)->toScale(2),
            'links' => $tx->invoiceLinks->map(fn ($l) => ['id' => $l->id, 'label' => t('accounting.invoice.badge', ['number' => $l->invoice?->number, 'date' => $l->invoice?->invoice_date ? d($l->invoice->invoice_date) : '—']), 'amount' => (string) $l->amount])->values(),
            'candidates' => InvoicesService::candidatesForTx($tx)->map(fn ($c) => $c + ['label' => ($c['date'] ?? '—').' · '.$c['number'].' · '.($c['who'] ?: '—')])->values(),
            'manualDate' => $tx->date->toDateString(),
        ]);
    }

    /** Данные для окна «Прикрепить оплату» у счёт-фактуры. */
    public function invoicePanel(string $id): JsonResponse
    {
        $inv = AccInvoice::with('links')->findOrFail($id);

        return response()->json([
            'mode' => 'inv', 'id' => $inv->id,
            'title' => ($inv->invoice_date ? d($inv->invoice_date).' · ' : '').$inv->number.' · '.($inv->buyer_name ?: '—').' · '.money($inv->amount),
            'total' => (string) $inv->amount, 'left' => (string) InvoicesService::remainingInvoice($inv)->toScale(2),
            'links' => $inv->links->map(fn ($l) => ['id' => $l->id, 'label' => d($l->transaction->date).' · '.($l->transaction->account?->name ?? ''), 'amount' => (string) $l->amount])->values(),
            'candidates' => $inv->state === AccInvoice::ACCEPTED ? InvoicesService::candidatesForInvoice($inv)->map(fn ($c) => $c + ['label' => $c['date'].' · '.($c['who'] ?: '—').' · '.$c['account']])->values() : [],
        ]);
    }

    /** Покрыть счёт-фактуру(ы) оплатой(ами): либо transaction_id + amounts[invoice_id], либо invoice_id + amounts[transaction_id]. */
    public function link(Request $request): RedirectResponse
    {
        $data = $request->validate(['transaction_id' => ['nullable', 'uuid'], 'invoice_id' => ['nullable', 'uuid'], 'amounts' => ['required', 'array'], 'amounts.*' => ['nullable', 'string', 'max:40']]);
        $n = 0;
        DB::transaction(function () use ($data, &$n) {
            foreach ($data['amounts'] as $other => $raw) {
                $amount = str_replace(',', '.', preg_replace('/[\s\x{a0}]+/u', '', (string) $raw));
                if ($amount === '' || ! preg_match('/^\d+(\.\d{1,2})?$/', $amount) || ! Str::isUuid((string) $other) || BigDecimal::of($amount)->isZero()) {
                    continue;
                }
                ! empty($data['transaction_id']) ? InvoicesService::allocate((string) $other, $data['transaction_id'], $amount) : InvoicesService::allocate($data['invoice_id'] ?? '', (string) $other, $amount);
                $n++;
            }
        });
        if ($n === 0) {
            return back()->with('error', t('accounting.invoice.amountRequired'));
        }

        return back()->with('ok', t('accounting.invoice.saved'));
    }

    /** Счёт-фактура, которой нет в выгрузке: вводится вручную по номеру, дате и сумме. */
    public function manual(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['invoice_number' => ['required', 'string', 'max:128'], 'invoice_date' => ['required', 'date_format:Y-m-d'], 'amount' => ['nullable', 'string', 'max:40']]);
        $amount = isset($data['amount']) ? str_replace(',', '.', preg_replace('/[\s\x{a0}]+/u', '', $data['amount'])) : null;
        if ($amount !== null && $amount !== '' && ! preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
            return back()->with('error', t('accounting.invoice.amountRequired'));
        }
        InvoicesService::manual($id, trim($data['invoice_number']), $data['invoice_date'], $amount);

        return back()->with('ok', t('accounting.invoice.saved'));
    }

    public function unlink(string $id): RedirectResponse
    {
        InvoicesService::unlink($id);

        return back()->with('ok', t('accounting.invoice.cleared'));
    }

    public function advances(Request $request): View
    {
        $year = (int) $request->query('year', Format::today()->year);
        $year = $year >= 2000 && $year <= 2100 ? $year : Format::today()->year;
        $rows = InvoicesService::advances($year);
        $total = array_reduce($rows, fn (BigDecimal $s, $r) => $s->plus($r['remaining']), BigDecimal::zero());

        return view('accounting.advances', ['year' => $year, 'rows' => $rows, 'total' => (string) $total->toScale(2), 'canManage' => access()->can('accounting.manage')]);
    }

    public function index(Request $request): View
    {
        $f = ['state' => (string) $request->query('state', ''), 'year' => (int) $request->query('year', 0) ?: null, 'q' => trim((string) $request->query('q', ''))];
        $items = EInvoices::query($f)->paginate(50)->withQueryString();

        return view('accounting.invoices', ['items' => $items, 'f' => $f, 'stats' => EInvoices::stats($f['year']), 'canManage' => access()->can('accounting.manage')]);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:csv,txt']], [
            'file.required' => t('import.errors.fileRequired'), 'file.file' => t('import.errors.fileRequired'),
            'file.max' => t('import.errors.fileSize', ['mb' => 5]), 'file.extensions' => t('import.errors.fileType'),
        ]);
        $r = EInvoices::import($request->file('file'));

        return back()->with('ok', t('accounting.einvoice.imported', $r));
    }

    public function state(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['state' => ['required', 'in:ACCEPTED,PENDING,CANCELLED']]);
        InvoicesService::setState($id, $data['state']);

        return back()->with('ok', t('accounting.einvoice.stateChanged'));
    }

    public function destroy(string $id): RedirectResponse
    {
        InvoicesService::destroyManual($id);

        return back()->with('ok', t('accounting.einvoice.deleted'));
    }

    public function match(): RedirectResponse
    {
        return back()->with('ok', t('accounting.einvoice.matched', ['n' => EInvoices::match()]));
    }

    /** Дебиторка: кто сколько должен по подтверждённым счёт-фактурам на дату. */
    public function debtors(Request $request): View
    {
        $date = $this->date($request->query('date')) ?? Format::today()->toDateString();
        $rows = Debtors::list($date);
        $debt = array_reduce($rows, fn (BigDecimal $s, $r) => $r['balance']->isPositive() ? $s->plus($r['balance']) : $s, BigDecimal::zero());
        $adv = array_reduce($rows, fn (BigDecimal $s, $r) => $r['balance']->isNegative() ? $s->plus($r['balance']->negated()) : $s, BigDecimal::zero());

        return view('accounting.debtors', ['date' => $date, 'rows' => $rows, 'debt' => (string) $debt->toScale(2), 'advance' => (string) $adv->toScale(2)]);
    }

    /** Акт сверки с клиентом (печатная форма). */
    public function act(Request $request): View
    {
        $to = $this->date($request->query('to')) ?? Format::today()->toDateString();
        $from = $this->date($request->query('from'));
        $act = Debtors::act((string) $request->query('c', ''), $from, $to);
        abort_unless($act, 404);

        return view('accounting.act', ['act' => $act, 'key' => (string) $request->query('c'), 'from' => $from, 'to' => $to]);
    }

    private function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
    }
}
