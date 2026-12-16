<?php

namespace Tests\Feature\Integrations;

use App\Models\Lead;
use App\Models\Todo;
use App\Services\Integrations\SheetLeads;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Notifications\CommsFixtures;
use Tests\TestCase;

class SheetLeadsTest extends TestCase
{
    use CommsFixtures;

    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures();
        Cache::forget('google-sheets-token');
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $this->keyFile = tempnam(sys_get_temp_dir(), 'gsa');
        file_put_contents($this->keyFile, json_encode(['client_email' => 'bot@example-project.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['fluggi.google.service_account_file' => $this->keyFile]);
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    private function sheet(array $rows): void
    {
        $head = ['Kompaniya', 'Telefon', 'Holat', 'Taklif', 'Sabab', 'Xabar', 'Soha', 'Sayt', 'Xarita', 'Sana', 'Izoh'];
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
            'sheets.googleapis.com/*' => Http::response(['values' => array_merge([$head], $rows)]),
        ]);
    }

    private function row(string $name, string $phone, string $status = 'Yangi'): array
    {
        return [$name, $phone, $status, 'Sayt + bron', '20 ta sharh', 'Assalomu alaykum! Namuna ko‘rsataylikmi?', 'Restoran', 'Tekshirilmagan', 'https://maps.example/x', '17.12.2026'];
    }

    public function test_new_rows_become_leads_split_evenly_and_are_not_repeated(): void
    {
        $this->actingAsUser($this->ceo)->put('/settings/integrations/sheet-leads', [
            'enabled' => '1', 'spreadsheetId' => 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit?gid=0#gid=0',
            'sheet' => 'Kompaniyalar', 'managerIds' => [$this->manager->id, $this->otherManager->id],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789', SheetLeads::settings()['spreadsheetId']);

        $rows = [];
        foreach (range(1, 6) as $i) {
            $rows[] = $this->row("Тест-кафе $i", '+998 90 100-00-0'.$i);
        }
        $rows[] = $this->row('Не новая', '+998 90 200-00-01', 'Bog‘lanildi');
        $rows[] = $this->row('Без номера', '');
        $this->sheet($rows);

        $r = SheetLeads::run();
        $this->assertSame(6, $r['created']);
        $this->assertSame(1, $r['invalid']);
        $this->assertSame(3, Lead::where('owner_id', $this->manager->id)->count());
        $this->assertSame(3, Lead::where('owner_id', $this->otherManager->id)->count());
        $lead = Lead::where('title', 'Тест-кафе 1')->firstOrFail();
        $this->assertStringContainsString('Namuna ko‘rsataylikmi?', $lead->comment);
        $this->assertStringContainsString('Sayt + bron', $lead->comment);
        $this->assertSame(6, Todo::where('kind', 'CALL')->count());

        Http::assertSent(fn ($r) => str_contains($r->url(), 'values:batchUpdate') && count($r['data']) === 6 && $r['data'][0]['values'][0][0] === SheetLeads::DONE_STATUS && $r['data'][0]['range'] === 'Kompaniyalar!C2');

        // Повторный запуск и закрытие лида не создают дублей
        Lead::where('title', 'Тест-кафе 1')->update(['status' => 'LOST']);
        $this->assertSame(0, SheetLeads::run()['created']);
        $this->assertSame(6, Lead::count());
    }

    public function test_disabled_import_does_nothing_and_access_error_is_reported(): void
    {
        Http::fake();
        $this->assertSame(0, SheetLeads::run()['created']);
        Http::assertNothingSent();
        $this->assertSame(0, Lead::count());
        Http::swap(app(Factory::class));

        $this->actingAsUser($this->ceo)->put('/settings/integrations/sheet-leads', ['enabled' => '1', 'spreadsheetId' => '1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789'])->assertRedirect();
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), 'sheets.googleapis.com/*' => Http::response([], 403)]);
        $this->assertNotNull(SheetLeads::run()['error']);
        $this->actingAsUser($this->manager)->post('/settings/integrations/sheet-leads/run')->assertForbidden();
    }
}
