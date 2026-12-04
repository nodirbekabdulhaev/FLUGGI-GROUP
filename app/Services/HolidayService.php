<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\Lesson;
use Illuminate\Support\Facades\DB;

class HolidayService
{
    /** Fixed-date public holidays of Uzbekistan (movable Islamic holidays are added by hand each year). */
    public const UZ_FIXED = ['01-01' => 'Новый год', '03-08' => 'Международный женский день', '03-21' => 'Навруз', '05-09' => 'День памяти и почестей', '09-01' => 'День независимости', '10-01' => 'День учителей и наставников', '12-08' => 'День Конституции'];

    public function __construct(protected ScheduleService $schedule) {}

    /** Adds a holiday and cancels planned lessons that fall on it. Returns number of cancelled lessons. */
    public function add(string $date, string $name): int
    {
        return DB::transaction(function () use ($date, $name) {
            Holiday::firstOrCreate(['date' => $date], ['name' => $name]);
            $n = 0;
            Lesson::whereDate('lesson_date', $date)->where('status', 'planned')->get()->each(function (Lesson $l) use ($name, &$n) {
                $this->schedule->cancel($l, 'Праздник: '.$name);
                $n++;
            });

            return $n;
        });
    }

    public function addUzbekistanPresets(int $year): int
    {
        $n = 0;
        foreach (self::UZ_FIXED as $md => $name) {
            if (! Holiday::whereDate('date', $year.'-'.$md)->exists()) {
                $this->add($year.'-'.$md, $name);
                $n++;
            }
        }

        return $n;
    }
}
