<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Lesson;
use App\Support\Lookup;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Calendar of real lessons: day (by rooms), week, month. */
class CalendarController extends Controller
{
    public function index(Request $request)
    {
        $view = in_array($request->query('view'), ['day', 'week', 'month'], true) ? $request->query('view') : 'week';
        try {
            $date = $request->filled('date') ? Carbon::parse($request->query('date'))->startOfDay() : today();
        } catch (\Throwable) {
            $date = today();
        }
        [$from, $to] = match ($view) {
            'day' => [$date->copy(), $date->copy()],
            'week' => [$date->copy()->startOfWeek(), $date->copy()->endOfWeek()->startOfDay()],
            default => [$date->copy()->startOfMonth()->startOfWeek(), $date->copy()->endOfMonth()->endOfWeek()->startOfDay()],
        };
        $prev = match ($view) { 'day' => $date->copy()->subDay(), 'week' => $date->copy()->subWeek(), default => $date->copy()->subMonthNoOverflow() };
        $next = match ($view) { 'day' => $date->copy()->addDay(), 'week' => $date->copy()->addWeek(), default => $date->copy()->addMonthNoOverflow() };

        $q = Lesson::visibleTo($request->user())->with('group:id,name', 'room:id,name', 'teacher:id,full_name')
            ->whereDate('lesson_date', '>=', $from->toDateString())->whereDate('lesson_date', '<=', $to->toDateString())->whereNotIn('status', ['rescheduled']);
        foreach (['teacher_id', 'room_id', 'group_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, (int) $request->query($f));
            }
        }
        $lessons = $q->orderBy('start_time')->get()->groupBy(fn ($l) => $l->lesson_date->toDateString());
        $holidays = Holiday::whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->get()->keyBy(fn ($h) => $h->date->toDateString());

        return view('schedule.calendar', [
            'view' => $view, 'date' => $date, 'from' => $from, 'to' => $to, 'prev' => $prev, 'next' => $next,
            'lessons' => $lessons, 'holidays' => $holidays,
            'rooms' => Lookup::rooms(), 'teachers' => Lookup::teachers(),
        ]);
    }
}
