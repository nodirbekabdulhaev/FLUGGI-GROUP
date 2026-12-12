<?php

namespace Tests\Feature\Accounting;

use App\Exceptions\BusinessRule;
use App\Models\AccAccount;
use App\Models\AccInvoice;
use App\Models\AccInvoiceLink;
use App\Models\AccTransaction;
use App\Models\AuditLog;
use App\Services\Accounting\Accounting;
use App\Services\Accounting\AnnualReport;
use App\Services\Accounting\Debtors;
use App\Services\Accounting\EInvoices;
use App\Services\Accounting\InvoicesService;
use App\Services\Accounting\PartyInn;
use App\Services\Accounting\Statements;
use App\Services\Accounting\TaxesService;
use App\Services\Accounting\TaxPayrollService;
use Tests\TestCase;

/** Счёт-фактуры и оплаты: выручка года — по дате счёт-фактуры, одна оплата покрывает несколько счёт-фактур, остаток — аванс. */
class InvoicesTest extends TestCase
{
    private function bank(string $kind = 'BANK'): AccAccount
    {
        return AccAccount::create(['name' => $kind, 'kind' => $kind, 'currency' => 'UZS', 'opening_balance' => '0', 'opening_date' => '2025-12-31', 'crm_methods' => []]);
    }

    private function pay(AccAccount $acc, string $amount, string $date, string $who = 'Test MChJ'): AccTransaction
    {
        return AccTransaction::create(['account_id' => $acc->id, 'direction' => 'IN', 'category' => 'CLIENT_PAYMENT', 'amount' => $amount, 'date' => $date, 'counterparty' => $who]);
    }

    private function inv(string $number, string $date, string $amount, string $buyer = 'Test MChJ', string $state = 'ACCEPTED'): AccInvoice
    {
        return AccInvoice::create(['external_id' => 'x-'.$number.'-'.$state.'-'.$amount, 'number' => $number, 'invoice_date' => $date, 'status' => 'Подтверждён', 'state' => $state, 'buyer_name' => $buyer, 'amount' => $amount]);
    }

    private function n(mixed $v): string
    {
        return (string) $v->toScale(2);
    }

    public function test_one_payment_covers_several_invoices_and_the_rest_is_advance(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        $bank = $this->bank();
        $p = $this->pay($bank, '200000000', '2026-03-01');
        $a = $this->inv('A-1', '2026-03-10', '45000000');
        $b = $this->inv('A-2', '2026-04-10', '50000000');
        $c = $this->inv('A-3', '2027-01-09', '105000000');   // следующий год

        foreach ([$a, $b, $c] as $i) {
            InvoicesService::allocate($i->id, $p->id, (string) $i->amount);
        }
        $this->assertSame('0.00', $this->n(InvoicesService::remainingTx($p)));
        $this->assertSame('95000000.00', $this->n(AnnualReport::components(2026)['revenueIn']));       // только счёт-фактуры 2026 года
        $this->assertSame('105000000.00', $this->n(AnnualReport::advancesAt('2026-12-31')));            // счёт-фактура 2027 — пока аванс
        $this->assertSame('105000000.00', $this->n(Statements::closing(2026)['670']['v']));
        $rows = InvoicesService::advances(2026);
        $this->assertCount(1, $rows);
        $this->assertSame('105000000.00', $this->n($rows[0]['remaining']));
        $this->assertSame('200000000.00', $this->n(AnnualReport::advancesAt('2026-03-05')));   // 05.03 счёт-фактур ещё нет — вся оплата аванс

        // 2027: вся оплата покрыта счёт-фактурами 2026–2027
        $this->assertSame('105000000.00', $this->n(AnnualReport::components(2027)['revenueIn']));
        $this->assertSame('0.00', $this->n(AnnualReport::advancesAt('2027-12-31')));
    }

    public function test_limits_cash_and_unconfirmed(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        $bank = $this->bank();
        $p = $this->pay($bank, '10000000', '2026-03-01');
        $i = $this->inv('L-1', '2026-03-05', '8000000');

        InvoicesService::allocate($i->id, $p->id, '6000000');
        InvoicesService::allocate($i->id, $p->id, '2000000');                       // докладывается в ту же связь
        $this->assertSame('8000000.00', (string) AccInvoiceLink::first()->amount);
        $this->assertSame('2000000.00', $this->n(InvoicesService::remainingTx($p)));
        try {
            InvoicesService::allocate($this->inv('L-2', '2026-03-06', '9000000')->id, $p->id, '3000000');   // больше свободного остатка оплаты
            $this->fail('expected over-payment');
        } catch (BusinessRule $e) {
            $this->assertStringContainsString('2', $e->getMessage());
        }
        try {
            InvoicesService::allocate($i->id, $this->pay($bank, '1000000', '2026-03-02')->id, '1000000');  // счёт-фактура уже оплачена полностью
            $this->fail('expected over-invoice');
        } catch (BusinessRule) {
        }
        $this->expectException(BusinessRule::class);
        InvoicesService::allocate($this->inv('L-3', '2026-03-07', '1000', 'X', 'PENDING')->id, $p->id, '1000');   // ожидающая не засчитывается
    }

    public function test_cash_payment_has_no_invoices(): void
    {
        $user = $this->user('ACCOUNTANT');
        $cash = $this->pay($this->bank('CASH'), '500000', '2026-04-01');
        $i = $this->inv('C-1', '2026-04-02', '500000');

        $this->expectException(BusinessRule::class);
        try {
            InvoicesService::allocate($i->id, $cash->id, '500000');
        } finally {
            $this->actingAsUser($user)->getJson('/accounting/operations/'.$cash->id.'/invoice-panel')->assertNotFound();
        }
    }

    public function test_http_panels_link_unlink_manual_and_permissions(): void
    {
        $user = $this->user('ACCOUNTANT');
        $bank = $this->bank();
        $p = $this->pay($bank, '5000000', '2026-05-01', 'Alfa Textile MCHJ');
        $i = $this->inv('H-1', '2026-05-03', '3000000', '"ALFA TEXTILE" MCHJ');

        $panel = $this->actingAsUser($user)->getJson('/accounting/operations/'.$p->id.'/invoice-panel')->assertOk()->json();
        $this->assertSame($i->id, $panel['candidates'][0]['id']);
        $this->assertTrue($panel['candidates'][0]['match']);
        $this->actingAsUser($user)->getJson('/accounting/invoices/'.$i->id.'/panel')->assertOk()->assertJsonPath('candidates.0.id', $p->id);

        $this->actingAsUser($user)->post('/accounting/invoice-links', ['transaction_id' => $p->id, 'amounts' => [$i->id => '3 000 000']])->assertSessionHasNoErrors();
        $this->assertSame('3000000.00', (string) AccInvoiceLink::first()->amount);
        $this->actingAsUser($user)->get('/accounting/operations')->assertOk()->assertSee('H-1');
        $this->actingAsUser($user)->get('/accounting/invoices')->assertOk();
        $this->actingAsUser($user)->get('/accounting/advances?year=2026')->assertOk()->assertSee('Alfa Textile');

        // остаток оплаты 2 млн вводится вручную (счёт-фактуры нет в выгрузке)
        $this->actingAsUser($user)->post('/accounting/operations/'.$p->id.'/invoice-manual', ['invoice_number' => 'M-7', 'invoice_date' => '2026-05-20', 'amount' => '2000000'])->assertSessionHasNoErrors();
        $this->assertSame(2, AccInvoiceLink::count());
        $this->assertSame('0.00', $this->n(InvoicesService::remainingTx($p)));

        $manual = AccInvoiceLink::whereHas('invoice', fn ($q) => $q->where('number', 'M-7'))->first();
        $this->actingAsUser($user)->delete('/accounting/invoice-links/'.$manual->id)->assertSessionHasNoErrors();
        $this->assertSame(1, AccInvoiceLink::count());
        $this->assertNull(AccInvoice::where('number', 'M-7')->first());                                  // ручная без оплат удаляется
        $this->actingAsUser($user)->post('/accounting/invoice-links', ['transaction_id' => $p->id, 'amounts' => [$i->id => '']])->assertSessionHas('error');

        $this->actingAsUser($this->user('MANAGER'))->post('/accounting/invoice-links', ['transaction_id' => $p->id, 'amounts' => [$i->id => '1']])->assertForbidden();
    }

    public function test_it_park_base_follows_invoice_month(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        Accounting::saveSettings(['ndflBaseRate' => '7.5', 'benefitCode' => '', 'inpsRate' => '0.1', 'inpsWithinNdfl' => false, 'itparkRate' => '1']);
        foreach (['2026-08', '2026-09', '2026-10'] as $m) {
            TaxPayrollService::calculate($m);
        }
        $bank = $this->bank();
        $p = $this->pay($bank, '15000000', '2026-08-28');
        InvoicesService::allocate($this->inv('T-1', '2026-08-31', '10000000')->id, $p->id, '10000000');   // 5 млн остались без счёт-фактуры

        $this->assertSame('10000000.00', $this->n(TaxesService::bankIncome('2026-08')['total']));
        $this->assertSame('0.00', $this->n(TaxesService::bankIncome('2026-09')['total']));
        $this->assertSame('100000.00', (string) TaxesService::forPeriod('2026-09')['taxes']['TAX_ITPARK']['due']);

        InvoicesService::allocate($this->inv('T-2', '2026-09-02', '5000000')->id, $p->id, '5000000');      // принята в сентябре — налог в сентябре
        $this->assertSame('5000000.00', $this->n(TaxesService::bankIncome('2026-09')['total']));
        $this->assertSame('10000000.00', $this->n(TaxesService::bankIncome('2026-08')['total']));
        $this->assertSame('50000.00', (string) TaxesService::forPeriod('2026-10')['taxes']['TAX_ITPARK']['due']);
    }

    public function test_debtors_and_reconciliation_act(): void
    {
        $user = $this->user('ACCOUNTANT');
        $bank = $this->bank();
        $this->inv('D-1', '2026-02-01', '45000000', '"BETA TRADE" MCHJ');
        $this->inv('D-2', '2026-03-01', '50000000', '"BETA TRADE" MCHJ');
        $this->inv('D-9', '2026-03-02', '7000000', '"GAMMA" MCHJ', 'CANCELLED');                 // отменённая не в долгах
        $this->pay($bank, '60000000', '2026-02-20', 'Beta Trade');
        $this->pay($this->bank('CARD'), '1000000', '2026-02-21', 'Beta Trade');                    // карта в акт не входит

        $rows = Debtors::list('2026-12-31');
        $this->assertCount(1, $rows);
        $this->assertSame('35000000.00', $this->n($rows[0]['balance']));                          // 95 − 60: должны нам
        $act = Debtors::act($rows[0]['key'], '2026-03-01', '2026-12-31');
        $this->assertSame('35000000.00', $this->n($act['closing']));
        $this->assertSame('-15000000.00', $this->n($act['opening']));                             // на 01.03: 45 − 60
        $this->actingAsUser($user)->get('/accounting/debtors')->assertOk()->assertSee('BETA TRADE');
        $this->actingAsUser($user)->get('/accounting/debtors/act?c='.urlencode($rows[0]['key']).'&to=2026-12-31')->assertOk()->assertSee('D-2');
        $this->actingAsUser($user)->get('/accounting/debtors/act?c=unknown')->assertNotFound();
    }

    public function test_manual_duplicates_merge_into_real_invoice_and_refund_reduces_advance(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        $bank = $this->bank();
        $who = 'OOO FOREVER QUALITY';
        $pays = [$this->pay($bank, '20839225', '2023-07-18', $who), $this->pay($bank, '20000000.95', '2023-07-25', $who), $this->pay($bank, '21000000', '2023-08-22', $who),
            $this->pay($bank, '21000000', '2023-08-29', $who), $this->pay($bank, '20500000', '2023-08-29', $who)];
        foreach ($pays as $p) {
            InvoicesService::manual($p->id, 'FK-01-09', $p->date->toDateString(), null);       // раньше вводили номер на каждой оплате
        }
        $this->assertSame(5, AccInvoice::count());
        $real = $this->inv('FK-01-09', '2023-09-08', '82339225.95', '"FOREVER QUALITY" MCHJ');

        $this->assertSame(5, InvoicesService::mergeManual());
        $this->assertSame(1, AccInvoice::count());                                               // остался настоящий
        $this->assertSame('0.00', $this->n(InvoicesService::remainingInvoice($real)));
        $this->assertSame('21000000.00', $this->n(AnnualReport::advancesAt('2023-12-31')));      // переплата — ошибочная оплата
        $this->assertSame('82339225.95', $this->n(AnnualReport::components(2023)['revenueIn']));

        // возврат лишнего попал в «Прочий расход» с пояснением в назначении — всё равно считается возвратом клиенту
        AccTransaction::create(['account_id' => $bank->id, 'direction' => 'OUT', 'category' => 'OTHER', 'amount' => '20500000', 'date' => '2023-08-29', 'counterparty' => $who, 'description' => 'Куп юборилган суммани қайтариш']);
        AccTransaction::create(['account_id' => $bank->id, 'direction' => 'OUT', 'category' => 'CLIENT_PAYMENT', 'amount' => '500000', 'date' => '2023-08-29', 'counterparty' => $who]);
        $this->assertSame('0.00', $this->n(AnnualReport::advancesAt('2023-12-31')));
        $rows = Debtors::list('2026-12-31');
        $this->assertSame('0.00', $this->n($rows[0]['balance']));
        $this->assertSame('0.00', $this->n(Debtors::act($rows[0]['key'], null, '2026-12-31')['closing']));
    }

    public function test_cancelled_corrected_invoice_is_never_counted(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        $bank = $this->bank();
        $who = 'МЧЖ UNIKUM EDULAND';
        $first = [$this->pay($bank, '3250000', '2023-11-27', $who), $this->pay($bank, '3250000', '2023-11-29', $who), $this->pay($bank, '1000000', '2023-11-30', $who)];
        $second = [$this->pay($bank, '2550000', '2023-12-21', $who), $this->pay($bank, '5950000', '2023-12-29', $who)];
        foreach ($first as $p) {
            InvoicesService::manual($p->id, 'FK-01/11', $p->date->toDateString(), null);
        }
        foreach ($second as $p) {
            InvoicesService::manual($p->id, 'FK-01/11 20.12.2023', $p->date->toDateString(), null);
        }
        $this->inv('FK-01/11', '2023-12-20', '8500000', '"UNIKUM EDULAND" MCHJ', 'CANCELLED');     // отменена, исправлена на 7,5 млн
        $fixed = $this->inv('FK-01/11', '2023-12-20', '7500000', '"UNIKUM EDULAND" MCHJ');
        $other = $this->inv('FK-01/11 20.12.2023', '2023-12-30', '8500000', '"UNIKUM EDULAND" MCHJ');
        InvoicesService::mergeManual();

        $this->assertSame(2, AccInvoice::where('state', 'ACCEPTED')->count());
        $this->assertSame('0.00', $this->n(InvoicesService::remainingInvoice($fixed)));
        $this->assertSame('0.00', $this->n(InvoicesService::remainingInvoice($other)));
        $rows = Debtors::list('2026-12-31');
        $this->assertSame('16000000.00', $this->n($rows[0]['invoiced']));                           // 7,5 + 8,5, отменённая 8,5 не считается
        $this->assertSame('0.00', $this->n($rows[0]['balance']));
        $this->assertSame('16000000.00', $this->n(AnnualReport::components(2023)['revenueIn']));
    }

    public function test_inn_in_payment_purpose_links_client_despite_different_names(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        $bank = $this->bank();
        $inv = $this->inv('N-1', '2026-05-01', '4000000', '"ZAMONDOSH POLIGRAF SERVIS" XK');
        $inv->forceFill(['buyer_inn' => '304205286'])->save();
        $p = AccTransaction::create(['account_id' => $bank->id, 'direction' => 'IN', 'category' => 'CLIENT_PAYMENT', 'amount' => '4000000', 'date' => '2026-05-02',
            'counterparty' => 'Zamondosh Poligraf Servis PC', 'description' => 'Шартнома (ИНН: 304205286, счёт: 2020)']);

        $this->assertSame('304205286', InvoicesService::txInn($p));
        $this->assertSame(1, EInvoices::match());
        $this->assertSame('0.00', $this->n(InvoicesService::remainingTx($p)));
        $this->assertSame('4000000.00', $this->n(Debtors::list('2026-12-31')[0]['paid']));
    }

    public function test_deleted_payment_no_longer_covers_invoice_and_panel_opens(): void
    {
        $this->as($this->user('ACCOUNTANT'));
        $bank = $this->bank();
        $inv = $this->inv('FK-9', '2026-03-01', '5000000');
        $tx = $this->pay($bank, '2362000', '2026-03-02');
        InvoicesService::allocate($inv->id, $tx->id, '2362000');
        $this->assertSame('2638000.00', $this->n(InvoicesService::remainingInvoice($inv)));

        $tx->delete();
        $this->assertSame('5000000.00', $this->n(InvoicesService::remainingInvoice($inv)));
        $this->actingAsUser($this->user('ACCOUNTANT'))->getJson('/accounting/invoices/'.$inv->id.'/panel')->assertOk()->assertJsonPath('links', []);
    }

    public function test_status_can_be_set_by_hand_and_manual_invoice_deleted(): void
    {
        $acc = $this->user('ACCOUNTANT');
        $this->as($acc);
        $bank = $this->bank();
        $real = $this->inv('FK-12/26-3', '2026-12-10', '8992500', 'Heat Ansor MChJ', 'PENDING');
        $tx = $this->pay($bank, '8992500', '2026-12-10', 'Heat Ansor MChJ');
        $link = InvoicesService::manual($tx->id, 'FK-12/26-3', '2026-12-10', '8992500');
        $manual = AccInvoice::find($link->invoice_id);
        $this->assertSame(2, AccInvoice::count());

        $this->actingAsUser($acc);
        // Подтверждаем настоящую — ручная копия сливается с ней, оплата переходит на неё
        $this->post('/accounting/invoices/'.$real->id.'/state', ['state' => 'ACCEPTED'])->assertRedirect();
        $this->assertSame(1, AccInvoice::count());
        $this->assertSame('ACCEPTED', $real->fresh()->state);
        $this->assertSame('0.00', $this->n(InvoicesService::remainingInvoice($real)));
        // Отмена снимает оплаты
        $this->post('/accounting/invoices/'.$real->id.'/state', ['state' => 'CANCELLED'])->assertRedirect();
        $this->assertSame(0, AccInvoiceLink::count());
        $this->assertTrue(AuditLog::where('action', 'accounting.invoice.state')->exists());

        // Ручную удалить можно, выгруженную — нет
        $other = $this->pay($bank, '1000000', '2026-12-11');
        $m2 = AccInvoice::find(InvoicesService::manual($other->id, 'FK-X', '2026-12-11', '1000000')->invoice_id);
        $this->delete('/accounting/invoices/'.$real->id)->assertSessionHas('error');
        $this->delete('/accounting/invoices/'.$m2->id)->assertSessionHas('ok');
        $this->assertNull(AccInvoice::find($m2->id));
        $this->actingAsUser($this->user('ROP'))->post('/accounting/invoices/'.$real->id.'/state', ['state' => 'ACCEPTED'])->assertForbidden();
        unset($manual);
    }

    public function test_inn_shown_with_copy_and_operations_searchable_by_inn(): void
    {
        $acc = $this->user('ACCOUNTANT');
        $this->as($acc);
        $bank = $this->bank();
        $this->inv('FK-5', '2026-03-01', '1000000', '"Heat Ansor" MCHJ')->update(['buyer_inn' => '311163685']);
        $this->pay($bank, '1000000', '2026-03-02', 'HEAT ANSOR OOO');
        $this->pay($bank, '500000', '2026-03-03', 'Other MChJ');
        PartyInn::forget();

        $this->actingAsUser($acc);
        $html = $this->get('/accounting/operations?q=311163685')->assertOk()->assertSee('HEAT ANSOR OOO')->assertDontSee('Other MChJ')->getContent();
        $this->assertStringContainsString('311163685', $html);
        $this->assertStringContainsString('navigator.clipboard', $html);
        $this->get('/accounting/invoices?q=311163685')->assertOk()->assertSee('FK-5');
    }
}
