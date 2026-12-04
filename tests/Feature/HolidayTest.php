<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\Lesson;
use App\Models\Schedule;
use App\Services\HolidayService;
use App\Services\ScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HolidayTest extends TestCase
{
    use RefreshDatabase;

    public function test_holiday_cancels_planned_lessons_and_blocks_generation(): void
    {
        $this->makeOrg();
        $group = $this->makeGroup();
        $day = today()->addDays(10);
        $sch = Schedule::create(['group_id' => $group->id, 'branch_id' => $group->branch_id, 'teacher_id' => $group->teacher_id, 'room_id' => $group->room_id,
            'weekday' => $day->dayOfWeekIso, 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'start_date' => today()->toDateString(), 'is_active' => true]);
        $svc = app(ScheduleService::class);
        $svc->generateLessons($sch, today()->addDays(30));
        $lesson = Lesson::whereDate('lesson_date', $day->toDateString())->first();
        $this->assertSame('planned', $lesson->status);

        $this->assertSame(1, app(HolidayService::class)->add($day->toDateString(), 'Test day'));
        $this->assertSame('cancelled', $lesson->fresh()->status);

        // a holiday in a week that has no lesson yet: it is skipped at generation
        $sch2 = Schedule::create(['group_id' => $group->id, 'branch_id' => $group->branch_id, 'teacher_id' => $group->teacher_id, 'room_id' => $group->room_id,
            'weekday' => $day->copy()->addDays(1)->dayOfWeekIso, 'start_time' => '12:00:00', 'end_time' => '13:00:00', 'start_date' => today()->toDateString(), 'is_active' => true]);
        app(HolidayService::class)->add($day->copy()->addDays(1)->toDateString(), 'Second');
        $svc->generateLessons($sch2, today()->addDays(30));
        $this->assertSame(0, Lesson::where('schedule_id', $sch2->id)->whereDate('lesson_date', $day->copy()->addDays(1)->toDateString())->count());
    }

    public function test_presets_are_idempotent(): void
    {
        $this->makeOrg();
        $svc = app(HolidayService::class);
        $this->assertSame(7, $svc->addUzbekistanPresets(2027));
        $this->assertSame(0, $svc->addUzbekistanPresets(2027));
        $this->assertSame(7, Holiday::count());
    }
}
