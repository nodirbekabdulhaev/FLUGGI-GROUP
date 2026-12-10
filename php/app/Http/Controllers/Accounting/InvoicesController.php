<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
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
}
