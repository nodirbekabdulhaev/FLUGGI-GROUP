<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\SalaryAccrual;
use App\Services\EnrollmentService;
use App\Services\SalaryService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryExtrasTest extends TestCase
{
    use RefreshDatabase;

    public function test_bracket_bonus_is_added_to_teacher_accrual(): void
    {
        $org = $this->makeOrg();
        $teacher = $this->makeTeacher(['pay_type' => 'fixed', 'rate' => 1000000]);
        $group = $this->makeGroup(['teacher_id' => $teacher->id, 'max_students' => 10]);
        foreach (range(1, 3) as $i) {
            app(EnrollmentService::class)->enroll($this->makeStudent(), $group);
        }
        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->post("/teachers/{$teacher->id}/brackets", ['rows' => [
            ['from' => 0, 'to' => 2, 'amount' => 100000], ['from' => 3, 'to' => '', 'amount' => 300000],
        ]])->assertRedirect();
        Tenant::set($org->id);

        $rows = app(SalaryService::class)->accrue(now()->format('Y-m'));
        $acc = $rows->firstWhere('payable_id', $teacher->id);
        $this->assertEquals(1300000, $acc->amount);
        $this->assertStringContainsString('бонус', $acc->note);
    }

    public function test_overlapping_brackets_rejected(): void
    {
        $org = $this->makeOrg();
        $teacher = $this->makeTeacher();
        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->post("/teachers/{$teacher->id}/brackets", ['rows' => [['from' => 0, 'to' => 5, 'amount' => 1], ['from' => 5, 'to' => 9, 'amount' => 2]]])->assertSessionHasErrors('rows');
    }

    public function test_my_salary_shows_only_own_data_and_respects_toggle(): void
    {
        $org = $this->makeOrg();
        $u = $this->makeUser('teacher');
        $mine = $this->makeTeacher(['user_id' => $u->id]);
        $other = $this->makeTeacher(['full_name' => 'Other T']);
        SalaryAccrual::create(['payable_type' => $mine->getMorphClass(), 'payable_id' => $mine->id, 'period' => '2026-11', 'rule_type' => 'fixed', 'rate' => 1, 'units' => 1, 'amount' => 111111, 'note' => 'mine']);
        SalaryAccrual::create(['payable_type' => $other->getMorphClass(), 'payable_id' => $other->id, 'period' => '2026-11', 'rule_type' => 'fixed', 'rate' => 1, 'units' => 1, 'amount' => 999999, 'note' => 'theirs']);

        $this->actingAs($u)->get('/my-salary')->assertOk()->assertSee('111 111')->assertDontSee('999 999');
        Tenant::set($org->id);
        Setting::put('salary.teacher_visible', '0');
        $this->actingAs($u)->get('/my-salary')->assertForbidden();
    }
}
