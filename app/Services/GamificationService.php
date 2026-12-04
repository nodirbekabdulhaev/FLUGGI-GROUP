<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\GroupStudent;
use App\Models\Student;

/** Points are derived from attendance (never stored), so they can't drift: present +10, late +5. */
class GamificationService
{
    public const POINTS = ['present' => 10, 'late' => 5];

    public const LEVELS = [0 => 'Новичок', 100 => 'Ученик', 300 => 'Старательный', 600 => 'Отличник', 1000 => 'Мастер', 2000 => 'Легенда'];

    public function points(int $studentId): int
    {
        $rows = Attendance::where('student_id', $studentId)->whereIn('status', array_keys(self::POINTS))->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');

        $total = 0;
        foreach (self::POINTS as $st => $p) {
            $total += $p * (int) ($rows[$st] ?? 0);
        }

        return $total;
    }

    /** [level name, points to next level|null] */
    public function level(int $points): array
    {
        $name = 'Новичок';
        $next = null;
        foreach (self::LEVELS as $min => $label) {
            if ($points >= $min) {
                $name = $label;
            } elseif ($next === null) {
                $next = $min - $points;
            }
        }

        return [$name, $next];
    }

    /** Top students of a group by points. */
    public function leaderboard(int $groupId, int $limit = 10): \Illuminate\Support\Collection
    {
        $ids = GroupStudent::where('group_id', $groupId)->where('status', 'active')->pluck('student_id');
        $points = Attendance::whereIn('student_id', $ids)->whereIn('status', array_keys(self::POINTS))
            ->selectRaw("student_id, SUM(CASE status WHEN 'present' THEN ? ELSE ? END) AS pts", [self::POINTS['present'], self::POINTS['late']])->groupBy('student_id')->pluck('pts', 'student_id');

        return Student::whereIn('id', $ids)->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->first_name.' '.mb_substr((string) $s->last_name, 0, 1).'.', 'points' => (int) ($points[$s->id] ?? 0)])
            ->sortByDesc('points')->values()->take($limit);
    }
}
