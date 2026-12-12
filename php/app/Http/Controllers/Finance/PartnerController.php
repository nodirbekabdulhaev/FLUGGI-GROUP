<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Finance\Input;
use App\Services\Finance\PartnerInvestments;
use App\Services\Finance\PartnerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * «Мой доход партнёра»: доля партнёра по каждому проекту, заявки на выплату и их утверждение.
 * Доступ — только партнёр и CEO (проверка в PartnerService, маршруты — auth.only).
 */
class PartnerController extends Controller
{
    public function index(): View
    {
        PartnerService::authorizeView();
        $overview = PartnerService::overview();
        $payouts = PartnerService::payouts();

        return view('finance.partner', [
            'settings' => PartnerService::settings(),
            'partner' => PartnerService::partner(),
            'rows' => $overview['rows'],
            'totals' => $overview['totals'],
            'pending' => $payouts->where('status', 'REQUESTED')->values(),
            'payouts' => $payouts,
            'canDecide' => PartnerService::canDecide(),
            'isPartner' => PartnerService::isPartner(),
        ]);
    }

    /** «Инвестиции партнёра»: взносы (приходы бухгалтерии), на что потрачено и остаток. */
    public function investments(): View
    {
        PartnerService::authorizeView();

        return view('finance.partner-investments', PartnerInvestments::overview() + [
            'partner' => PartnerService::partner(), 'accounts' => PartnerInvestments::accounts(),
            'canAddContribution' => access()->can('accounting.manage'),
        ]);
    }

    public function contribution(Request $request): RedirectResponse
    {
        PartnerService::authorizeView();
        access()->authorize('accounting.manage');
        Input::normalize($request, ['amount']);
        $d = $request->validate(['account_id' => ['required', 'uuid'], 'amount' => ['required', Input::MONEY, 'not_in:0,0.0,0.00'], 'date' => ['required', 'date_format:Y-m-d'], 'comment' => ['nullable', 'string', 'max:2000']]);
        PartnerInvestments::addContribution($d['account_id'], $d['amount'], $d['date'], $d['comment'] ?? null);

        return back()->with('ok', t('partner.invest.contributionAdded'));
    }

    public function repayment(Request $request): RedirectResponse
    {
        PartnerService::authorizeView();
        access()->authorize('accounting.manage');
        Input::normalize($request, ['amount']);
        $d = $request->validate(['account_id' => ['required', 'uuid'], 'amount' => ['required', Input::MONEY, 'not_in:0,0.0,0.00'], 'date' => ['required', 'date_format:Y-m-d'], 'comment' => ['nullable', 'string', 'max:2000']]);
        PartnerInvestments::addRepayment($d['account_id'], $d['amount'], $d['date'], $d['comment'] ?? null);

        return back()->with('ok', t('partner.invest.repaymentAdded'));
    }

    public function destroyRepayment(string $id): RedirectResponse
    {
        PartnerService::authorizeView();
        access()->authorize('accounting.manage');
        PartnerInvestments::deleteRepayment($id);

        return back()->with('ok', t('partner.invest.repaymentDeleted'));
    }

    public function spending(Request $request, ?string $id = null): RedirectResponse
    {
        PartnerService::authorizeView();
        Input::normalize($request, ['amount', 'quantity']);
        $d = $request->validate([
            'kind' => ['required', Rule::in(PartnerInvestments::KINDS)], 'title' => ['required', 'string', 'min:2', 'max:191'],
            'quantity' => ['nullable', 'numeric', 'min:0.01', 'max:100000'], 'amount' => ['required', Input::MONEY, 'not_in:0,0.0,0.00'],
            'currency' => ['required', Rule::in(['UZS', 'USD'])], 'date' => ['required', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:2000'],
            'account_id' => ['nullable', 'uuid'], 'period' => ['nullable', 'required_if:kind,SALARY', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);
        if (! empty($d['account_id'])) {
            access()->authorize('accounting.manage');   // расход со счёта попадает в бухгалтерию
        }
        $id ? PartnerInvestments::updateSpending($id, $d) : PartnerInvestments::addSpending($d);

        return back()->with('ok', t($id ? 'partner.invest.spendingSaved' : 'partner.invest.spendingAdded'));
    }

    /** Записать в бухгалтерию все расходы, у которых нет кошелька, с выбранного счёта. */
    public function assign(Request $request): RedirectResponse
    {
        PartnerService::authorizeView();
        access()->authorize('accounting.manage');
        $d = $request->validate(['account_id' => ['required', 'uuid']]);

        return back()->with('ok', t('partner.invest.assigned', ['n' => PartnerInvestments::assignAccount($d['account_id'])]));
    }

    public function destroySpending(string $id): RedirectResponse
    {
        PartnerService::authorizeView();
        PartnerInvestments::deleteSpending($id);

        return back()->with('ok', t('partner.invest.spendingDeleted'));
    }

    public function store(Request $request): RedirectResponse
    {
        PartnerService::authorizeView();
        Input::normalize($request, ['amount']);
        $data = $request->validate([
            'project_id' => ['required', 'uuid'],
            'amount' => ['required', Input::MONEY, 'not_in:0,0.0,0.00'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        PartnerService::request($data['project_id'], $data['amount'], $data['comment'] ?? null);

        return back()->with('ok', t('partner.requested'));
    }

    public function approve(string $id): RedirectResponse
    {
        PartnerService::decide($id, true, null);

        return back()->with('ok', t('partner.approved'));
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['reject_reason' => ['required', 'string', 'max:2000']]);
        PartnerService::decide($id, false, $data['reject_reason']);

        return back()->with('ok', t('partner.rejected'));
    }
}
