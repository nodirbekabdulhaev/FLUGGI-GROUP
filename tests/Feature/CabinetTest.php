<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Lesson;
use App\Services\EnrollmentService;
use App\Services\GamificationService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CabinetTest extends TestCase
{
    use RefreshDatabase;

    public function test_cabinet_link_lifecycle_and_content(): void
    {
        $org = $this->makeOrg();
        $admin = $this->makeUser('super_admin');
        $student = $this->makeStudent(['first_name' => 'Cabinet']);
        $group = $this->makeGroup();
        app(EnrollmentService::class)->enroll($student, $group);

        $this->get('/cabinet/'.str_repeat('a', 40))->assertNotFound();
        $this->actingAs($admin)->post("/students/{$student->id}/portal", ['action' => 'create'])->assertRedirect();
        Tenant::set($org->id);
        $token = $student->fresh()->portal_token;
        $this->assertSame(40, strlen($token));
        auth()->logout();
        $this->get("/cabinet/$token")->assertOk()->assertSee('Cabinet')->assertSee($group->name);

        Tenant::set($org->id);
        $this->actingAs($admin)->post("/students/{$student->id}/portal", ['action' => 'revoke'])->assertRedirect();
        $this->get("/cabinet/$token")->assertNotFound();
    }

    public function test_points_and_leaderboard(): void
    {
        $this->makeOrg();
        $group = $this->makeGroup(['max_students' => 5]);
        $a = $this->makeStudent(['first_name' => 'Ann']);
        $b = $this->makeStudent(['first_name' => 'Bob']);
        foreach ([$a, $b] as $s) {
            app(EnrollmentService::class)->enroll($s, $group);
        }
        $l = Lesson::create(['group_id' => $group->id, 'branch_id' => $group->branch_id, 'lesson_date' => today(), 'start_time' => '10:00:00', 'end_time' => '11:00:00']);
        app(\App\Services\AttendanceService::class)->mark($l, [$a->id => ['status' => 'present'], $b->id => ['status' => 'late']]);
        $g = app(GamificationService::class);
        $this->assertSame(10, $g->points($a->id));
        $this->assertSame(5, $g->points($b->id));
        $this->assertSame('Ann', explode(' ', $g->leaderboard($group->id)[0]['name'])[0]);
        $this->assertSame(['Ученик', 200], $g->level(100));
        $this->assertSame(['Легенда', null], $g->level(5000));
    }
}
