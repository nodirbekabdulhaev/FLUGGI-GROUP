<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Group;
use App\Models\GroupStudent;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** "Getting started" checklist: every step is computed from real data, so it can never get out of sync. */
class OnboardingService
{
    /** @return array{steps: list<array{key:string,label:string,done:bool,route:?string}>, done:int, total:int, complete:bool} */
    public function checklist(User $user): array
    {
        $defs = [
            ['room', 'Добавьте кабинет', Room::query()->exists(), 'rooms.create', 'branches.view'],
            ['course', 'Создайте курс', Course::query()->exists(), 'courses.create', 'courses.manage'],
            ['teacher', 'Добавьте преподавателя', Teacher::query()->exists(), 'teachers.create', 'teachers.manage'],
            ['group', 'Откройте группу', Group::query()->exists(), 'groups.create', 'groups.manage'],
            ['student', 'Добавьте ученика', Student::query()->exists(), 'students.create', 'students.manage'],
            ['enroll', 'Запишите ученика в группу', GroupStudent::query()->exists(), 'students.index', 'students.manage'],
            ['payment', 'Примите первую оплату', Payment::query()->exists(), 'payments.create', 'payments.create'],
        ];
        $steps = array_map(fn ($d) => [
            'key' => $d[0], 'label' => $d[1], 'done' => $d[2],
            'route' => Gate::forUser($user)->allows($d[4]) ? $d[3] : null,
        ], $defs);
        $done = count(array_filter($steps, fn ($s) => $s['done']));

        return ['steps' => $steps, 'done' => $done, 'total' => count($steps), 'complete' => $done === count($steps)];
    }
}
