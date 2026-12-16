<?php

namespace Tests\Feature\Shoots;

use App\Models\Notification;
use App\Models\Shoot;
use App\Models\ShootEquipment;
use App\Models\User;
use App\Services\Shoots\ShootService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Календарь съёмок: доступ, предложение SMM → подтверждение проект-менеджера, слоты, повтор, аппаратура. */
class ShootsTest extends TestCase
{
    private User $ceo;

    private User $pm;

    private User $smm;

    private User $designer;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ceo = $this->user('CEO');
        $this->pm = $this->user('PROJECT_MANAGER', attrs: ['full_name' => 'Test Proekt Menejer']);
        $this->smm = $this->user('EXECUTOR', attrs: ['full_name' => 'Test Smm'], employee: ['specialty' => 'SMM']);
        $this->designer = $this->user('EXECUTOR', attrs: ['full_name' => 'Test Dizayner'], employee: ['specialty' => 'DESIGNER']);
        $this->manager = $this->user('MANAGER');
    }

    private function day(int $plusDays = 5): string
    {
        return CarbonImmutable::today()->addDays($plusDays)->toDateString();
    }

    public function test_only_smm_videographer_project_manager_and_ceo_see_the_calendar(): void
    {
        foreach ([$this->ceo, $this->pm, $this->smm] as $u) {
            $this->actingAsUser($u)->get('/shoots')->assertOk();
        }
        foreach ([$this->designer, $this->manager] as $u) {
            $this->actingAsUser($u)->get('/shoots')->assertForbidden();
        }
        $this->actingAsUser($this->designer)->post('/shoots', ['title' => 'X', 'date' => $this->day(), 'from' => '10:00', 'to' => '11:00'])->assertForbidden();
        $this->actingAsUser($this->smm)->get('/shoots/equipment')->assertOk();
        $this->actingAsUser($this->smm)->post('/shoots/equipment', ['name' => 'Camera', 'quantity' => 1])->assertForbidden();
    }

    public function test_smm_proposes_slots_and_project_manager_confirms_or_rejects(): void
    {
        $this->actingAsUser($this->pm)->post('/shoots/equipment', ['name' => 'Kamera A7', 'category' => 'camera', 'quantity' => 2, 'is_active' => '1'])->assertSessionHasNoErrors();
        $cam = ShootEquipment::where('name', 'Kamera A7')->firstOrFail();
        $date = $this->day();

        $this->actingAsUser($this->smm)->post('/shoots', ['title' => 'Syomka v Ziyar', 'location' => 'Ziyar', 'date' => $date, 'from' => '10:00', 'to' => '12:00', 'equipment' => [$cam->id => 1]])->assertSessionHasNoErrors();
        $shoot = Shoot::firstOrFail();
        $this->assertSame(['PROPOSED', '10:00–12:00', $this->smm->id], [$shoot->status, $shoot->timeLabel(), $shoot->proposed_by_id]);
        $this->assertSame(1, (int) $shoot->equipment->first()->pivot->qty);
        $this->assertTrue(Notification::where('user_id', $this->pm->id)->where('type', 'shoot.proposed')->exists());
        // Предложенное занятым слотом не считается
        $this->assertFalse(collect(ShootService::day($date))->firstWhere('index', 1)['busy']);

        // SMM сама подтвердить не может
        $this->actingAsUser($this->smm)->post("/shoots/{$shoot->id}/decide", ['decision' => 'confirm'])->assertForbidden();
        $this->actingAsUser($this->pm)->post("/shoots/{$shoot->id}/decide", ['decision' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame('CONFIRMED', $shoot->fresh()->status);
        $this->assertTrue(Notification::where('user_id', $this->smm->id)->where('type', 'shoot.decided')->exists());
        $this->assertTrue(collect(ShootService::day($date))->firstWhere('index', 1)['busy']);

        // Второе предложение на те же слоты нельзя подтвердить
        $this->actingAsUser($this->smm)->post('/shoots', ['title' => 'Vtoraya', 'date' => $date, 'from' => '10:00', 'to' => '14:00'])->assertSessionHasNoErrors();
        $second = Shoot::where('title', 'Vtoraya')->firstOrFail();
        $this->actingAsUser($this->pm)->post("/shoots/{$second->id}/decide", ['decision' => 'confirm'])->assertSessionHas('error');
        $this->post("/shoots/{$second->id}/decide", ['decision' => 'reject', 'note' => 'Zanyato'])->assertSessionHasNoErrors();
        $this->assertSame(['REJECTED', 'Zanyato'], [$second->fresh()->status, $second->fresh()->decision_note]);

        // PM сам назначает — сразу подтверждена; на занятое время — ошибка
        $this->post('/shoots', ['title' => 'Svoya', 'date' => $date, 'from' => '14:00', 'to' => '16:00'])->assertSessionHasNoErrors();
        $this->assertSame('CONFIRMED', Shoot::where('title', 'Svoya')->value('status'));
        $this->post('/shoots', ['title' => 'Konflikt', 'date' => $date, 'from' => '10:00', 'to' => '12:00'])->assertSessionHas('error');
        // Неверные слоты и прошедшая дата
        $this->post('/shoots', ['title' => 'Plokho', 'date' => $date, 'from' => '10:00', 'to' => '11:00'])->assertSessionHas('error');
        $this->post('/shoots', ['title' => 'Proshloe', 'date' => $this->day(-3), 'from' => '10:00', 'to' => '11:00'])->assertSessionHas('error');
        // Автор отменяет своё; чужое отменить нельзя
        $this->actingAsUser($this->smm)->post("/shoots/{$shoot->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('CANCELLED', $shoot->fresh()->status);
        $this->actingAsUser($this->designer)->post("/shoots/{$shoot->id}/cancel")->assertForbidden();
    }

    public function test_day_has_five_two_hour_slots_and_whole_day_can_be_booked(): void
    {
        $this->assertSame(['08:00–10:00', '10:00–12:00', '12:00–14:00', '14:00–16:00', '16:00–18:00'], array_map(fn ($s) => $s['from'].'–'.$s['to'], ShootService::slots()));
        $date = $this->day(9);
        $this->actingAsUser($this->pm)->post('/shoots', ['title' => 'Ves den', 'date' => $date, 'from' => '08:00', 'to' => '18:00'])->assertSessionHasNoErrors();
        $this->assertSame([true, true, true, true, true], array_column(ShootService::day($date), 'busy'));
    }

    public function test_weekly_repeat_creates_each_week_and_series_can_be_cancelled(): void
    {
        $date = CarbonImmutable::today()->next('monday')->toDateString();
        $until = CarbonImmutable::parse($date)->addWeeks(3)->toDateString();
        $this->actingAsUser($this->pm)->post('/shoots', ['title' => 'Kazhdyi ponedelnik Ziyar', 'location' => 'Ziyar', 'date' => $date, 'from' => '10:00', 'to' => '12:00', 'repeat' => 'WEEKLY', 'until' => $until])->assertSessionHasNoErrors();
        $this->assertSame(4, Shoot::count());
        $this->assertSame(1, Shoot::distinct()->count('series_id'));
        $this->assertSame(['WEEKLY'], Shoot::distinct()->pluck('recurrence')->all());
        // Занятая дата в серии пропускается
        $this->post('/shoots', ['title' => 'Drugaya', 'date' => $date, 'from' => '10:00', 'to' => '14:00', 'repeat' => 'WEEKLY', 'until' => $until])->assertSessionHas('error');
        $second = Shoot::orderBy('date')->skip(1)->firstOrFail();
        $this->post("/shoots/{$second->id}/cancel", ['series' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['CONFIRMED', 'CANCELLED', 'CANCELLED', 'CANCELLED'], Shoot::orderBy('date')->pluck('status')->all());
        $this->get('/shoots?month='.substr($date, 0, 7))->assertOk()->assertSee('Kazhdyi ponedelnik Ziyar');
    }

    public function test_equipment_shortage_is_reported_for_overlapping_confirmed_shoots(): void
    {
        $this->actingAsUser($this->pm)->post('/shoots/equipment', ['name' => 'Svet', 'quantity' => 1, 'is_active' => '1']);
        $light = ShootEquipment::firstOrFail();
        $date = $this->day(7);
        $this->post('/shoots', ['title' => 'Syomka A', 'date' => $date, 'from' => '10:00', 'to' => '12:00', 'equipment' => [$light->id => 1]])->assertSessionHasNoErrors();
        $this->actingAsUser($this->smm)->post('/shoots', ['title' => 'Syomka B', 'date' => $date, 'from' => '12:00', 'to' => '14:00', 'equipment' => [$light->id => 1]])->assertSessionHasNoErrors();
        $b = Shoot::where('title', 'Syomka B')->firstOrFail();
        $this->assertSame([], ShootService::equipmentShortage($b->load('equipment')));
        $this->actingAsUser($this->smm)->post('/shoots', ['title' => 'Syomka C', 'date' => $date, 'from' => '10:00', 'to' => '14:00', 'equipment' => [$light->id => 1]]);
        $c = Shoot::where('title', 'Syomka C')->firstOrFail()->load('equipment');
        $this->assertSame(['Svet' => '1 / 0'], ShootService::equipmentShortage($c));
    }
}
