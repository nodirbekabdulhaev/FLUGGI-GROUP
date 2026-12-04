<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\Setting;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_views_render_and_show_lessons(): void
    {
        $org = $this->makeOrg();
        $admin = $this->makeUser('super_admin');
        $group = $this->makeGroup(['name' => 'CAL-GROUP']);
        Lesson::create(['group_id' => $group->id, 'branch_id' => $group->branch_id, 'teacher_id' => $group->teacher_id, 'room_id' => $group->room_id, 'lesson_date' => today(), 'start_time' => '10:00:00', 'end_time' => '11:00:00']);
        foreach (['day', 'week', 'month'] as $v) {
            Tenant::set($org->id);
            $r = $this->actingAs($admin)->get('/calendar?view='.$v)->assertOk();
            if ($v !== 'month') {
                $r->assertSee('CAL-GROUP');
            }
        }
        Tenant::set($org->id);
        $this->actingAs($admin)->get('/calendar?view=bogus&date=nonsense')->assertOk();
    }

    public function test_large_font_setting_is_applied(): void
    {
        $org = $this->makeOrg();
        $admin = $this->makeUser('super_admin');
        Setting::put('ui.large_font', '1');
        $this->actingAs($admin)->get('/dashboard')->assertSee('font-size:18px', false);
    }
}
