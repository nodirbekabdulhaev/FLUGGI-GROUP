<?php

namespace Tests\Feature;

use App\Models\Debt;
use App\Models\Lesson;
use App\Models\Setting;
use App\Services\BillingService;
use App\Services\EnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_mode_charges_whole_course_at_enrolment(): void
    {
        $this->makeOrg();
        $gs = app(EnrollmentService::class)->enroll($this->makeStudent(), $this->makeGroup());
        $this->assertSame('full_course', $gs->billing_mode);
        $this->assertEquals(600000, Debt::first()->charged);
    }

    public function test_monthly_mode_accrues_idempotently_and_respects_discount(): void
    {
        $this->makeOrg();
        Setting::put('billing.mode', 'monthly');
        $group = $this->makeGroup();                    // 600 000 / 3 months
        $gs = app(EnrollmentService::class)->enroll($this->makeStudent(), $group, ['joined_at' => today()->subMonths(2)->toDateString(), 'discount' => 60000]);
        $this->assertEquals(10.0, (float) $gs->fresh()->discount_percent);
        $this->assertEquals(3 * 180000, (float) $gs->fresh()->price);   // 3 months already due (joined 2 months ago)
        $this->assertSame(0, app(BillingService::class)->accrue($gs->fresh()));
        $this->assertEquals(540000, Debt::first()->charged);

        // changing the org mode must not touch existing memberships
        Setting::put('billing.mode', 'manual');
        $this->assertSame('monthly', $gs->fresh()->billing_mode);
    }

    public function test_per_lesson_mode_accrues_for_held_lessons(): void
    {
        $this->makeOrg();
        Setting::put('billing.mode', 'per_lesson');
        $group = $this->makeGroup();                    // 600 000 / 36 lessons
        $gs = app(EnrollmentService::class)->enroll($this->makeStudent(), $group, ['joined_at' => today()->subDays(5)->toDateString()]);
        $this->assertEquals(0, (float) $gs->fresh()->price);
        foreach ([1, 2] as $i) {
            Lesson::create(['group_id' => $group->id, 'branch_id' => $group->branch_id, 'lesson_date' => today()->subDays($i), 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'status' => 'held']);
        }
        $this->assertSame(2, app(BillingService::class)->accrue($gs->fresh()));
        $this->assertSame(0, app(BillingService::class)->accrue($gs->fresh()));
        $this->assertEquals(round(round(600000 / 36, 2) * 2, 2), (float) $gs->fresh()->price);
    }

    public function test_only_super_admin_changes_billing_mode(): void
    {
        $org = $this->makeOrg();
        $acc = $this->makeUser('accountant');
        $this->actingAs($acc)->put('/center-settings', ['billing_mode' => 'monthly'])->assertForbidden();
        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->put('/center-settings', ['billing_mode' => 'monthly'])->assertRedirect();
        \App\Support\Tenant::set($org->id);
        $this->assertSame('monthly', \App\Models\Setting::get('billing.mode'));
    }

    public function test_trial_lessons_are_free_in_per_lesson_mode(): void
    {
        $this->makeOrg();
        Setting::put('billing.mode', 'per_lesson');
        Setting::put('trial.lessons', '1');
        $group = $this->makeGroup();
        $gs = app(EnrollmentService::class)->enroll($this->makeStudent(), $group, ['joined_at' => today()->subDays(5)->toDateString()]);
        foreach ([3, 2, 1] as $i) {
            Lesson::create(['group_id' => $group->id, 'branch_id' => $group->branch_id, 'lesson_date' => today()->subDays($i), 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'status' => 'held']);
        }
        $this->assertSame(2, app(BillingService::class)->accrue($gs->fresh()));
    }

    public function test_cancel_unpaid_policy_clears_debt_on_leave(): void
    {
        $this->makeOrg();
        Setting::put('leave.policy', 'cancel_unpaid');
        $gs = app(EnrollmentService::class)->enroll($this->makeStudent(), $this->makeGroup());
        app(EnrollmentService::class)->leave($gs->fresh());
        $this->assertEquals(0, Debt::first()->balance);
    }
}
