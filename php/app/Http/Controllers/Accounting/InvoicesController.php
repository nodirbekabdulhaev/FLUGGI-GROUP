<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\EInvoices;
use App\Services\Accounting\InvoicesService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Счёт-фактуры по приходам от клиентов и вкладка «Авансы». */
class InvoicesController extends Controller
{
    public function set(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate([
            'invoice_number' => ['required', 'string', 'max:64'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
        ]);
        InvoicesService::set($id, trim($data['invoice_number']), $data['invoice_date']);

        return back()->with('ok', t('accounting.invoice.saved'));
    }

    public function clear(string $id): RedirectResponse
    {
        InvoicesService::clear($id);

        return back()->with('ok', t('accounting.invoice.cleared'));
    }

    public function advances(Request $request): View
    {
        $year = (int) $request->query('year', Format::today()->year);
        $year = $year >= 2000 && $year <= 2100 ? $year : Format::today()->year;
        $rows = InvoicesService::advances($year);

        return view('accounting.advances', ['year' => $year, 'rows' => $rows, 'totals' => InvoicesService::totals($rows), 'canManage' => access()->can('accounting.manage')]);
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

    public function match(): RedirectResponse
    {
        return back()->with('ok', t('accounting.einvoice.matched', ['n' => EInvoices::match()]));
    }
}
