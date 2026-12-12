<?php

namespace Tests\Feature\Accounting;

use App\Models\AccAccount;
use App\Models\AccInvoice;
use App\Models\AccTransaction;
use App\Models\AuditLog;
use App\Services\Accounting\Accounting;
use App\Services\Accounting\TurnoverReport;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Отчётность по счёт-фактурам: по обороту и IT Park (1 % + помесячный дебет/кредит). Все данные вымышленные. */
class TurnoverReportTest extends TestCase
{
    private function inv(string $n, string $date, string $amount, string $state = 'ACCEPTED'): AccInvoice
    {
        return AccInvoice::create(['external_id' => 'r-'.$n, 'number' => $n, 'invoice_date' => $date, 'status' => 'x', 'state' => $state, 'buyer_name' => 'Test MChJ', 'buyer_inn' => '123456789', 'amount' => $amount]);
    }

    private function setUpData(): void
    {
        Accounting::saveSettings(['itparkRate' => '1', 'taxPayLag' => 0]);
        $this->inv('A-1', '2026-01-10', '100000000');
        $this->inv('A-2', '2026-01-20', '50000000', 'CANCELLED');
        $this->inv('A-3', '2026-01-25', '30000000', 'PENDING');
        $this->inv('A-4', '2026-02-05', '200000000');
        $bank = AccAccount::create(['name' => 'Bank', 'kind' => 'BANK', 'currency' => 'UZS', 'opening_balance' => '0', 'opening_date' => '2025-12-31', 'crm_methods' => []]);
        // Оплата без счёт-фактуры в базу не входит; налог IT Park за январь уплачен частично
        AccTransaction::create(['account_id' => $bank->id, 'direction' => 'IN', 'category' => 'CLIENT_PAYMENT', 'amount' => '999000000', 'date' => '2026-01-15']);
        AccTransaction::create(['account_id' => $bank->id, 'direction' => 'OUT', 'category' => 'TAX_ITPARK', 'amount' => '400000', 'date' => '2026-02-10', 'period' => '2026-01']);
    }

    public function test_base_is_confirmed_invoices_and_ledger_is_monthly_debit_credit(): void
    {
        $this->setUpData();
        $jan = TurnoverReport::build('itpark', '2026-01');
        $this->assertSame(['100000000.00', '1000000.00', 1], [(string) $jan['total']->toScale(2), (string) $jan['tax']->toScale(2), $jan['rows']->count()]);
        // Оборот: та же база; ставка налога с оборота для резидента IT Park — 0 (платит 1 % IT Park)
        $turn = TurnoverReport::build('turnover', '2026-01');
        $this->assertSame(['100000000.00', '0.00'], [(string) $turn['total']->toScale(2), (string) $turn['tax']->toScale(2)]);

        $feb = TurnoverReport::build('itpark', '2026-02');
        [$l1, $l2] = $feb['ledger'];
        $this->assertSame(['1000000.00', '400000.00', '600000.00'], [(string) $l1['debit']->toScale(2), (string) $l1['credit']->toScale(2), (string) $l1['balance']->toScale(2)]);
        $this->assertSame(['600000.00', '2000000.00', '0.00', '2600000.00'], [(string) $l2['opening']->toScale(2), (string) $l2['debit']->toScale(2), (string) $l2['credit']->toScale(2), (string) $l2['balance']->toScale(2)]);
        $this->assertSame('2600000.00', (string) $feb['ledgerTotals']['balance']->toScale(2));
    }

    public function test_opening_debt_from_settings_carries_over_to_next_year(): void
    {
        $this->setUpData();
        Accounting::saveSettings(['taxBalanceFrom' => '2026-01', 'taxOpeningItpark' => '139575']);
        $jan = TurnoverReport::build('itpark', '2026-01')['ledger'][0];
        $this->assertSame(['139575.00', '1000000.00', '400000.00', '739575.00'], [(string) $jan['opening']->toScale(2), (string) $jan['debit']->toScale(2), (string) $jan['credit']->toScale(2), (string) $jan['balance']->toScale(2)]);
        // В январе следующего года долг переходит сам
        $next = TurnoverReport::build('itpark', '2027-01')['ledger'];
        $this->assertCount(1, $next);
        $this->assertSame('2739575.00', (string) $next[0]['opening']->toScale(2));
    }

    public function test_pages_and_download_with_permissions(): void
    {
        $this->setUpData();
        $acc = $this->user('ACCOUNTANT');
        foreach (['uz', 'ru', 'en'] as $locale) {
            $acc->update(['locale' => $locale]);
            $this->actingAsUser($acc);
            foreach (['turnover', 'itpark', 'ndfl'] as $type) {
                $html = $this->get("/accounting/tax-report?type=$type&period=2026-01")->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/(?<![\/\w])(accounting|sales|common)\.[a-z][A-Za-z_.]+/', strip_tags($html), "$locale $type: ключ без перевода");
            }
        }
        $this->get('/accounting/tax-report?type=itpark&period=2026-01')->assertSee('A-1')->assertDontSee('A-2')->assertDontSee('A-3');

        $res = $this->get('/accounting/tax-report/download?type=itpark&period=2026-02')->assertOk();
        $this->assertStringStartsWith('PK', $res->getContent());
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $res->getContent());
        $book = IOFactory::load($tmp);
        @unlink($tmp);
        $this->assertSame(2, $book->getSheetCount());
        $this->assertContains('A-4', array_merge(...$book->getSheet(0)->toArray()));
        $this->assertTrue(AuditLog::where('action', 'export.run')->where('entity_type', 'acc_tax_report')->exists());

        $this->actingAsUser($this->user('ROP'))->get('/accounting/tax-report/download?type=turnover')->assertForbidden();
    }
}
