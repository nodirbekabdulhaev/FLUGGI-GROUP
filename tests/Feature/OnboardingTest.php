<?php

namespace Tests\Feature;

use App\Services\EnrollmentService;
use App\Services\OnboardingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_follows_data(): void
    {
        $this->makeOrg();
        $admin = $this->makeUser('super_admin');
        $svc = app(OnboardingService::class);
        $this->assertSame(0, $svc->checklist($admin)['done']);

        $group = $this->makeGroup();
        $r = $svc->checklist($admin);
        $this->assertSame(4, $r['done']);               // room, course, teacher, group
        $s = $this->makeStudent();
        app(EnrollmentService::class)->enroll($s, $group);
        $this->assertSame(6, $svc->checklist($admin)['done']);
        $this->assertFalse($svc->checklist($admin)['complete']);
    }

    public function test_dashboard_shows_checklist_to_admin(): void
    {
        $this->makeOrg();
        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee(__('Начало работы'));
    }
}
