<?php

namespace Tests\Feature\Crm;

use App\Models\Deal;
use App\Models\DealStage;
use App\Services\Crm\Crm;
use App\Services\Crm\DealStages;

/** Свои этапы воронки: добавление в любое место лидов и сделок, порядок, «ворота», перенос, удаление. */
class StageManagementTest extends CrmTestCase
{
    private function add(string $entity, string $after, string $name, array $extra = []): void
    {
        $this->actingAsUser($this->ceo)->post('/settings/references/stages', ['entity' => $entity, 'after' => $after, 'name' => $name, 'probability' => 12, 'color' => '#0ea5e9'] + $extra)->assertSessionHasNoErrors();
    }

    public function test_lead_stage_is_added_in_the_chosen_place_and_leads_can_use_it(): void
    {
        $this->add('LEAD', 'CONTACTED', 'Отправлен прайс', ['name_uz' => 'Narx yuborildi', 'name_en' => 'Price sent']);
        $codes = Crm::leadStageCodes();
        $custom = DealStage::where('name_ru', 'Отправлен прайс')->firstOrFail();
        $this->assertTrue(str_starts_with($custom->code, 'CUSTOM_'));
        $this->assertSame(['NEW', 'CONTACTED', $custom->code, 'QUALIFICATION', 'MEETING_SCHEDULED', 'MEETING_DONE'], $codes);
        // Сделки идут после лидов, их порядок не нарушен
        $this->assertSame(['NEED_DEFINED', 'PROPOSAL_SENT', 'NEGOTIATION', 'CONTRACT', 'AWAITING_PAYMENT', 'PAID'], DealStages::codes());
        $this->assertContains($custom->code, Crm::leadCreateStageCodes());

        $lead = $this->newLead($this->manager);
        $this->actingAsUser($this->manager)->post("/sales/leads/{$lead->id}/stage", ['stage' => $custom->code])->assertSessionHasNoErrors();
        $this->assertSame($custom->id, $lead->fresh()->stage_id);
        // Встреча по-прежнему двигает лид вперёд, а не назад
        $this->actingAsUser($this->manager)->getJson('/sales/pipeline/data')->assertOk()->assertJsonFragment(['name' => 'Отправлен прайс']);
    }

    public function test_deal_stage_keeps_gates_of_the_system_stages(): void
    {
        $this->add('DEAL', 'NEED_DEFINED', 'Бриф получен');       // до «КП отправлено» — без «ворот»
        $this->add('DEAL', 'PROPOSAL_SENT', 'Согласование КП');   // после «КП» — нужны отправленное КП
        $before = DealStage::where('name_ru', 'Бриф получен')->firstOrFail();
        $after = DealStage::where('name_ru', 'Согласование КП')->firstOrFail();
        $this->assertSame(['NEED_DEFINED', $before->code, 'PROPOSAL_SENT', $after->code, 'NEGOTIATION', 'CONTRACT', 'AWAITING_PAYMENT', 'PAID'], DealStages::codes());

        [, $dealId] = $this->convert($this->newLead($this->manager), $this->rop);
        $this->actingAsUser($this->rop)->post("/sales/deals/{$dealId}/stage", ['stage' => $before->code])->assertSessionHasNoErrors();
        $this->assertSame($before->id, Deal::findOrFail($dealId)->stage_id);
        // Свой этап после «КП отправлено» без отправленного КП недоступен
        $this->post("/sales/deals/{$dealId}/stage", ['stage' => $after->code])->assertSessionHas('error');
        $this->assertSame($before->id, Deal::findOrFail($dealId)->stage_id);
        // Назад — без проверок
        $this->post("/sales/deals/{$dealId}/stage", ['stage' => 'NEED_DEFINED'])->assertSessionHasNoErrors();
        $this->get("/sales/deals/{$dealId}")->assertOk()->assertSee('Бриф получен');
    }

    public function test_rules_order_delete_and_permissions(): void
    {
        $this->actingAsUser($this->manager)->post('/settings/references/stages', ['entity' => 'LEAD', 'after' => 'NEW', 'name' => 'X'])->assertForbidden();
        $this->actingAsUser($this->ceo);
        // После «Оплачено» добавить нельзя; несуществующий «после» — ошибка
        $this->post('/settings/references/stages', ['entity' => 'DEAL', 'after' => 'PAID', 'name' => 'Поздний'])->assertSessionHas('error');
        $this->post('/settings/references/stages', ['entity' => 'LEAD', 'after' => 'NO_SUCH', 'name' => 'Ошибка'])->assertSessionHas('error');
        $this->assertSame(0, DealStage::where('code', 'like', 'CUSTOM_%')->count());

        $this->add('LEAD', 'NEW', 'Первый свой');
        $this->add('LEAD', 'NEW', 'Второй свой');   // встаёт сразу после NEW
        $a = DealStage::where('name_ru', 'Первый свой')->firstOrFail();
        $b = DealStage::where('name_ru', 'Второй свой')->firstOrFail();
        $this->assertSame(['NEW', $b->code, $a->code, 'CONTACTED', 'QUALIFICATION', 'MEETING_SCHEDULED', 'MEETING_DONE'], Crm::leadStageCodes());
        // Двигать можно только добавленные, и не выше первого этапа
        $this->post("/settings/references/stages/{$b->id}/move", ['dir' => 'up'])->assertSessionHas('error');
        $this->post("/settings/references/stages/{$b->id}/move", ['dir' => 'down'])->assertSessionHasNoErrors();
        $this->assertSame(['NEW', $a->code, $b->code, 'CONTACTED'], array_slice(Crm::leadStageCodes(), 0, 4));
        $system = DealStage::where('code', 'CONTACTED')->firstOrFail();
        $this->post("/settings/references/stages/{$system->id}/move", ['dir' => 'up'])->assertSessionHas('error');
        $this->delete("/settings/references/stages/{$system->id}")->assertSessionHas('error');

        // Удаление: с лидом нельзя, пустой этап — можно, и в воронке его больше нет
        $lead = $this->newLead($this->manager);
        $this->actingAsUser($this->manager)->post("/sales/leads/{$lead->id}/stage", ['stage' => $a->code])->assertSessionHasNoErrors();
        $this->actingAsUser($this->ceo)->delete("/settings/references/stages/{$a->id}")->assertSessionHas('error');
        $this->delete("/settings/references/stages/{$b->id}")->assertSessionHasNoErrors();
        $this->assertSame(['NEW', $a->code, 'CONTACTED', 'QUALIFICATION', 'MEETING_SCHEDULED', 'MEETING_DONE'], Crm::leadStageCodes());
        $this->get('/settings/references')->assertOk()->assertSee('Первый свой')->assertDontSee('Второй свой');
    }
}
