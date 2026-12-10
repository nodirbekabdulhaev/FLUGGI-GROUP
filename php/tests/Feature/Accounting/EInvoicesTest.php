<?php

namespace Tests\Feature\Accounting;

use App\Models\AccAccount;
use App\Models\AccInvoice;
use App\Models\AccTransaction;
use App\Services\Accounting\AnnualReport;
use App\Services\Accounting\EInvoices;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Загрузка выгрузки счёт-фактур: статусы, разбор номера и даты, привязка к приходам клиентов (данные вымышленные). */
class EInvoicesTest extends TestCase
{
    private const HEADER = '№;ID;СТАТУС;СЧЁТ-ФАКТУРА;ТИП ЭСФ;ДОГОВОР;ПРОДАВЕЦ (ИНН ИЛИ ПИНФЛ);ПРОДАВЕЦ (НАИМЕНОВАНИЕ);ПРОДАВЕЦ (КОД ФИЛИАЛА);ПРОДАВЕЦ (НАЗВАНИЕ ФИЛИАЛА);ПОКУПАТЕЛЬ (ИНН ИЛИ ПИНФЛ);ПОКУПАТЕЛЬ (НАИМЕНОВАНИЕ);ПОКУПАТЕЛЬ (КОД ФИЛИАЛА);ПОКУПАТЕЛЬ (НАЗВАНИЕ ФИЛИАЛА);СУММА К ОПЛАТЕ;ПРИМЕЧАНИЕ';

    private function csv(array $lines): UploadedFile
    {
        $text = implode("\r\n", [self::HEADER, ...$lines])."\r\n";

        return UploadedFile::fake()->createWithContent('esf.csv', mb_convert_encoding($text, 'Windows-1251', 'UTF-8'));
    }

    private function line(string $id, string $status, string $number, string $buyer, string $amount): string
    {
        return "1;{$id};{$status};{$number};Стандартный;D-1 от 01.01.2026;100000001;\"\"\"SELLER\"\" MCHJ\";;;200000002;\"\"\"{$buyer}\"\" MCHJ\";;;{$amount};";
    }

    private function bank(): AccAccount
    {
        return AccAccount::create(['name' => 'Bank', 'kind' => 'BANK', 'currency' => 'UZS', 'opening_balance' => '0', 'opening_date' => '2025-12-31', 'crm_methods' => []]);
    }

    private function pay(AccAccount $a, string $amount, string $date, string $who): AccTransaction
    {
        return AccTransaction::create(['account_id' => $a->id, 'direction' => 'IN', 'category' => 'CLIENT_PAYMENT', 'amount' => $amount, 'date' => $date, 'counterparty' => $who]);
    }

    public function test_parse_statuses_numbers_and_amounts(): void
    {
        $rows = EInvoices::parse(mb_convert_encoding(implode("\n", [self::HEADER,
            $this->line('a1', 'Подтверждён', 'FK-01/26-1 от 05.01.2026', 'Alfa Textile', '3800000,0'),
            $this->line('a2', 'Ожидает подписи партнёра', 'FK-01/26-2 от 06.01.2026', 'Alfa Textile', '9000000,00'),
            $this->line('a3', 'Отменено', 'FK-01/11  20.12.2023 от 30.12.2023', 'Beta', '5000000'),
            $this->line('a4', 'Недействительный', 'F-1 от 01.02.2026', 'Beta', '1000'),
        ]), 'Windows-1251', 'UTF-8'));

        $this->assertSame(['ACCEPTED', 'PENDING', 'CANCELLED', 'CANCELLED'], array_column($rows, 'state'));
        $this->assertSame(['FK-01/26-1', '2026-01-05'], [$rows[0]['number'], $rows[0]['invoice_date']]);
        $this->assertSame(['FK-01/11 20.12.2023', '2023-12-30'], [$rows[2]['number'], $rows[2]['invoice_date']]);
        $this->assertSame(['3800000.00', '9000000.00', '5000000.00'], [$rows[0]['amount'], $rows[1]['amount'], $rows[2]['amount']]);
        $this->assertSame('"ALFA TEXTILE" MCHJ', mb_strtoupper($rows[0]['buyer_name']));
    }

    public function test_import_matches_only_accepted_and_follows_status_changes(): void
    {
        $user = $this->user('ACCOUNTANT');
        $bank = $this->bank();
        $ok = $this->pay($bank, '3800000', '2026-03-01', 'ALFA TEXTILE MCHJ');
        $wait = $this->pay($bank, '9000000', '2026-03-02', 'Gamma Group');
        $this->pay($bank, '777', '2026-03-03', 'Alfa Textile');   // другая сумма — не пара

        $file = $this->csv([
            $this->line('i1', 'Подтверждён', 'FK-03/26-1 от 10.03.2026', 'Alfa Textile', '3800000,0'),
            $this->line('i2', 'Ожидает подписи партнёра', 'FK-03/26-2 от 11.03.2026', 'Gamma Group', '9000000,0'),
            $this->line('i3', 'Отменено', 'FK-03/26-3 от 12.03.2026', 'Alfa Textile', '777,0'),
        ]);
        $this->actingAsUser($user)->post('/accounting/invoices/import', ['file' => $file])->assertSessionHasNoErrors();

        $this->assertSame(3, AccInvoice::count());
        $link = $ok->invoiceLinks()->first();
        $this->assertSame(['FK-03/26-1', '2026-03-10'], [$link->invoice->number, $link->invoice->invoice_date->toDateString()]);
        $this->assertSame(0, $wait->invoiceLinks()->count());                    // ожидает подписи — не принята
        $this->assertSame('3800000.00', (string) AnnualReport::components(2026)['revenueIn']->toScale(2));

        // повторная загрузка: «ожидает» стал подтверждённым, первый — отменён
        $file = $this->csv([
            $this->line('i1', 'Отменено', 'FK-03/26-1 от 10.03.2026', 'Alfa Textile', '3800000,0'),
            $this->line('i2', 'Подтверждён', 'FK-03/26-2 от 11.03.2026', 'Gamma Group', '9000000,0'),
            $this->line('i3', 'Отменено', 'FK-03/26-3 от 12.03.2026', 'Alfa Textile', '777,0'),
        ]);
        $this->actingAsUser($user)->post('/accounting/invoices/import', ['file' => $file])->assertSessionHasNoErrors();

        $this->assertSame(3, AccInvoice::count());
        $this->assertSame(0, $ok->invoiceLinks()->count());
        $this->assertSame('FK-03/26-2', $wait->invoiceLinks()->first()->invoice->number);
        $this->assertSame('9000000.00', (string) AnnualReport::components(2026)['revenueIn']->toScale(2));
        $this->actingAsUser($user)->get('/accounting/invoices')->assertOk()->assertSee('FK-03/26-2');
        $this->actingAsUser($user)->get('/accounting/invoices?state=CANCELLED')->assertOk();
    }

    public function test_bad_file_and_permissions(): void
    {
        $bad = UploadedFile::fake()->createWithContent('x.csv', "a;b\n1;2\n");
        $this->actingAsUser($this->user('ACCOUNTANT'))->post('/accounting/invoices/import', ['file' => $bad])->assertSessionHas('error');
        $this->actingAsUser($this->user('MANAGER'))->post('/accounting/invoices/import', ['file' => $this->csv([])])->assertForbidden();
    }
}
