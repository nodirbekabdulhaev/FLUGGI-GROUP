<?php

namespace Tests\Feature\Integrations;

use App\Models\Lead;
use App\Models\Todo;
use App\Models\WebsiteLead;
use App\Services\Integrations\MetaService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Notifications\CommsFixtures;
use Tests\TestCase;

/** Лиды рекламной формы Meta «акция −100$»: сопоставление полей по ключу, телефон, источник, задача на звонок, без дублей и потерь. */
class MetaPromoLeadsTest extends TestCase
{
    use CommsFixtures;

    private int $failCalls = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures();
        config(['fluggi.meta.app_secret' => 'app-secret', 'fluggi.meta.page_access_token' => 'page-token']);
        $promo = fn (array $extra) => ['campaign_name' => 'Fluggi −100$ chegirma — Lead form — dekabr 2026', 'ad_name' => 'Ad 1', 'platform' => 'fb', 'form_id' => 'FORM1', 'field_data' => $extra];
        $f = fn (string $k, string $v) => ['name' => $k, 'values' => [$v]];
        Http::fake(function (Request $r) use ($promo, $f) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if (preg_match('~/PROMO1B?$~', $path)) {
                return Http::response($promo([$f('company_name', 'Test Kompaniya'), $f('full_name', 'Test Mijoz'), $f('telefon_raqami', '90 123 45 67'), $f('whatsapp_number', '+998 90 111-22-33'),
                    $f('saytingiz_bormi?', 'ha,_bor'), $f('hozirgi_sayt_turi', 'korporativ_sayt'), $f('sayt_havolasi', 'https://example.uz'), $f('yangi_maydon', 'qiymat')]));
            }
            if (str_ends_with($path, '/PROMO2')) {   // ветка «сайта нет», номер введён неверно, компании нет
                return Http::response($promo([$f('full_name', 'Test Ikkinchi'), $f('telefon_raqami', '12345'), $f('whatsapp_number', '90 222 33 44'), $f('saytingiz_bormi?', "yo'q"), $f('qanday_sayt_kerak?', 'lending')]));
            }
            if (str_ends_with($path, '/PROMO3')) {   // пустые ответы: без компании и имени
                return Http::response($promo([$f('telefon_raqami', '+998 93 555 66 77'), $f('whatsapp_number', '')]));
            }
            if (str_ends_with($path, '/PROMO4')) {   // Meta сначала отвечает ошибкой, потом данными
                if ($this->failCalls-- > 0) {
                    return Http::response(['error' => ['message' => 'temporary']], 500);
                }

                return Http::response($promo([$f('full_name', 'Test Pozdno'), $f('telefon_raqami', '90 777 88 99'), $f('whatsapp_number', '90 777 88 99')]));
            }

            return Http::response([]);
        });
    }

    private function hook(string $leadgenId)
    {
        $raw = json_encode(['object' => 'page', 'entry' => [['id' => 'PAGE1', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => $leadgenId, 'form_id' => 'FORM1']]]]]]);

        return $this->call('POST', '/hooks/meta', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, 'app-secret'),
        ], $raw)->assertOk();
    }

    public function test_promo_lead_fields_are_mapped_by_key_with_call_task_and_no_duplicates(): void
    {
        $this->hook('PROMO1');
        $lead = Lead::firstOrFail();
        $this->assertSame(['Test Kompaniya', 'Test Mijoz', '+998901234567', '+998901112233', 'PROMO_100'], [$lead->title, $lead->contact_name, $lead->phone, $lead->whatsapp, $lead->source->code]);
        $this->assertSame('акция −100$', $lead->source->name_ru);
        foreach (['Заявка Meta: акция −100$', 'Есть сайт: Ha, bor', 'Тип текущего сайта: Korporativ sayt', 'Ссылка на сайт: https://example.uz', 'yangi_maydon: qiymat'] as $line) {
            $this->assertStringContainsString($line, $lead->comment);
        }
        $this->assertStringNotContainsString('Какой сайт нужен', $lead->comment);
        $todo = Todo::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame(['CALL', $lead->owner_id], [$todo->kind, $todo->owner_id]);
        $this->assertEqualsWithDelta(15 * 60, $todo->due_at->getTimestamp() - now()->getTimestamp(), 30);

        // Повторная доставка того же leadgen_id лид не создаёт
        $this->hook('PROMO1');
        $this->assertSame(1, Lead::count());
        $this->assertSame(1, Todo::where('lead_id', $lead->id)->count());
        // Тот же телефон в новом leadgen — отметка «повторная заявка», а не второй лид
        $this->hook('PROMO1B');
        $this->assertSame(1, Lead::count());
    }

    public function test_wrong_manual_phone_uses_whatsapp_and_marks_for_check_and_empty_company_falls_back(): void
    {
        $this->hook('PROMO2');
        $lead = Lead::firstOrFail();
        $this->assertSame(['Test Ikkinchi', '+998902223344', '+998902223344'], [$lead->title, $lead->phone, $lead->whatsapp]);
        $this->assertStringContainsString('Введён номер: 12345', $lead->comment);
        $this->assertStringContainsString('Есть сайт: Yo\'q', $lead->comment);
        $this->assertStringContainsString('Какой сайт нужен: Lending', $lead->comment);
        $this->assertStringContainsString(t('integrations.callTodoCheck', ['title' => 'Test Ikkinchi', 'min' => 15]), Todo::where('lead_id', $lead->id)->value('title'));

        $this->hook('PROMO3');
        $third = Lead::where('phone', '+998935556677')->firstOrFail();
        $this->assertSame('Лид Meta — акция −100$', $third->title);
        $this->assertStringNotContainsString('WhatsApp', (string) $third->comment);
    }

    public function test_lead_is_not_lost_when_meta_fails_and_is_picked_up_later(): void
    {
        $this->hook('PROMO4');
        $this->assertSame(0, Lead::count());
        $this->assertSame('meta_pending', WebsiteLead::where('external_id', 'meta:PROMO4')->value('type'));
        $this->assertSame(['done' => 1, 'pending' => 0], MetaService::retryPending());
        $lead = Lead::firstOrFail();
        $this->assertSame(['Test Pozdno', '+998907778899'], [$lead->contact_name, $lead->phone]);
        $this->assertSame(['done' => 0, 'pending' => 0], MetaService::retryPending());
        $this->assertSame(1, Lead::count());
    }

    public function test_meta_requests_can_go_through_a_relay_address(): void
    {
        config(['fluggi.meta.graph_base' => 'https://relay.example.test/v21.0']);
        $this->hook('PROMO1');
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://relay.example.test/v21.0/PROMO1'));
        $this->assertSame(1, Lead::count());
    }
}
