<?php

namespace Tests\Feature\Accounting;

use App\Models\AccAccount;
use App\Models\AccTransaction;
use App\Services\Accounting\Accounting;
use App\Services\Accounting\AnnualReport;
use App\Services\Accounting\InvoicesService;
use App\Services\Accounting\Statements;
use App\Services\Accounting\TaxesService;
use App\Services\Accounting\TaxPayrollService;
use Tests\TestCase;

/** Счёт-фактуры: выручка года — по дате счёт-фактуры, приход без неё — аванс. */
class InvoicesTest extends TestCase
{
    private function bank(): AccAccount
    {
        return AccAccount::create(['name' => 'Bank', 'kind' => 'BANK', 'currency' => 'UZS', 'opening_balance' => '0', 'opening_date' => '2025-12-31', 'crm_methods' => []]);
    }

    private function pay(AccAccount $acc, string $amount, string $date): AccTransaction
    {
        return AccTransaction::create(['account_id' => $acc->id, 'direction' => 'IN', 'category' => 'CLIENT_PAYMENT', 'amount' => $amount, 'date' => $date, 'counterparty' => 'Test MChJ']);
    }

    public function test_revenue_follows_invoice_date_and_rest_is_advance(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        $bank = $this->bank();
        $a = $this->pay($bank, '10000000', '2026-03-10');   // со счёт-фактурой в этом году
        $b = $this->pay($bank, '4000000', '2026-12-05');    // счёт-фактура в январе 2027 — аванс 2026
        $c = $this->pay($bank, '1000000', '2026-06-01');    // без счёт-фактуры — аванс
        $d = $this->pay($bank, '2000000', '2025-11-05');    // оплата прошлого года, счёт-фактура 2026 — выручка 2026

        InvoicesService::set($a->id, '15', '2026-03-12');
        InvoicesService::set($b->id, '88', '2027-01-09');
        InvoicesService::set($d->id, '3', '2026-02-02');

        $this->assertSame('12000000.00', (string) AnnualReport::components(2026)['revenueIn']->toScale(2));
        $this->assertSame('5000000.00', (string) AnnualReport::advancesAt('2026-12-31')->toScale(2));
        $this->assertSame('5000000.00', (string) Statements::closing(2026)['670']['v']->toScale(2));

        $rows = InvoicesService::advances(2026);
        $this->assertEqualsCanonicalizing([$b->id, $c->id], $rows->pluck('id')->all());
        $this->assertSame(['UZS' => '5000000.00'], InvoicesService::totals($rows));

        InvoicesService::clear($a->id);
        $this->assertSame('2000000.00', (string) AnnualReport::components(2026)['revenueIn']->toScale(2));
    }

    public function test_http_set_clear_and_only_client_payment(): void
    {
        $user = $this->user('ACCOUNTANT');
        $bank = $this->bank();
        $row = $this->pay($bank, '500000', '2026-04-01');

        $this->actingAsUser($user)->patch('/accounting/operations/'.$row->id.'/invoice', ['invoice_number' => 'SF-7', 'invoice_date' => '2026-04-05'])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(['SF-7', '2026-04-05'], [$row->invoice_number, $row->invoice_date->toDateString()]);
        $this->actingAsUser($user)->get('/accounting/operations')->assertOk()->assertSee('SF-7');
        $this->actingAsUser($user)->get('/accounting/advances?year=2026')->assertOk();

        $this->actingAsUser($user)->patch('/accounting/operations/'.$row->id.'/invoice', ['invoice_number' => '', 'invoice_date' => '2026-04-05'])->assertSessionHasErrors('invoice_number');
        $this->actingAsUser($user)->delete('/accounting/operations/'.$row->id.'/invoice')->assertSessionHasNoErrors();
        $this->assertNull($row->refresh()->invoice_date);

        $out = AccTransaction::create(['account_id' => $bank->id, 'direction' => 'OUT', 'category' => 'SUPPLIER', 'amount' => '1000', 'date' => '2026-04-02', 'counterparty' => 'X']);
        $this->actingAsUser($user)->patch('/accounting/operations/'.$out->id.'/invoice', ['invoice_number' => '1', 'invoice_date' => '2026-04-05'])->assertSessionHasErrors();
        $this->assertNull($out->refresh()->invoice_date);
    }

    public function test_read_only_role_cannot_set_invoice(): void
    {
        $row = $this->pay($this->bank(), '500000', '2026-04-01');
        $this->actingAsUser($this->user('MANAGER'))->patch('/accounting/operations/'.$row->id.'/invoice', ['invoice_number' => '1', 'invoice_date' => '2026-04-05'])->assertForbidden();
    }

    public function test_it_park_base_follows_invoice_month(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        Accounting::saveSettings(['ndflBaseRate' => '7.5', 'benefitCode' => '', 'inpsRate' => '0.1', 'inpsWithinNdfl' => false, 'itparkRate' => '1']);
        foreach (['2026-08', '2026-09', '2026-10'] as $m) {
            TaxPayrollService::calculate($m);
        }
        $bank = $this->bank();
        $a = $this->pay($bank, '10000000', '2026-08-28');
        $b = $this->pay($bank, '5000000', '2026-08-30');   // без счёт-фактуры — в базу августа не входит
        InvoicesService::set($a->id, '1', '2026-08-31');

        $this->assertSame('10000000.00', (string) TaxesService::bankIncome('2026-08')['total']->toScale(2));
        $this->assertSame('0.00', (string) TaxesService::bankIncome('2026-09')['total']->toScale(2));
        $this->assertSame('100000.00', (string) TaxesService::forPeriod('2026-09')['taxes']['TAX_ITPARK']['due']);

        InvoicesService::set($b->id, '2', '2026-09-02');   // принята в сентябре — налог в сентябре
        $this->assertSame('5000000.00', (string) TaxesService::bankIncome('2026-09')['total']->toScale(2));
        $this->assertSame('10000000.00', (string) TaxesService::bankIncome('2026-08')['total']->toScale(2));
        $this->assertSame('50000.00', (string) TaxesService::forPeriod('2026-10')['taxes']['TAX_ITPARK']['due']);   // IT Park платится в следующем месяце
    }
}
