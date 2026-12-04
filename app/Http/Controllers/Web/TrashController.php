<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\Lead;
use App\Models\Room;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;

/** Soft-deleted records of the last 30 days, restorable with trash.restore. */
class TrashController extends Controller
{
    public const DAYS = 30;

    /** type => [model, label, name resolver] */
    protected function types(): array
    {
        return [
            'students' => [Student::class, 'Ученики', fn ($m) => trim($m->first_name.' '.$m->last_name)],
            'leads' => [Lead::class, 'Лиды', fn ($m) => trim($m->first_name.' '.$m->last_name)],
            'groups' => [Group::class, 'Группы', fn ($m) => $m->name],
            'teachers' => [Teacher::class, 'Преподаватели', fn ($m) => $m->full_name],
            'guardians' => [Guardian::class, 'Родители', fn ($m) => $m->full_name],
            'courses' => [Course::class, 'Курсы', fn ($m) => $m->name],
            'rooms' => [Room::class, 'Аудитории', fn ($m) => $m->name],
            'employees' => [Employee::class, 'Сотрудники', fn ($m) => $m->full_name],
        ];
    }

    public function index()
    {
        $groups = [];
        foreach ($this->types() as $key => [$model, $label, $name]) {
            $groups[$key] = ['label' => $label, 'items' => $model::onlyTrashed()->where('deleted_at', '>=', now()->subDays(self::DAYS))->latest('deleted_at')->limit(100)->get()->map(fn ($m) => ['id' => $m->id, 'name' => $name($m), 'at' => $m->deleted_at])];
        }

        return view('trash.index', ['groups' => $groups, 'days' => self::DAYS]);
    }

    public function restore(Request $request, string $type, int $id)
    {
        abort_unless(isset($this->types()[$type]), 404);
        $model = $this->types()[$type][0];
        $m = $model::onlyTrashed()->where('deleted_at', '>=', now()->subDays(self::DAYS))->findOrFail($id);
        $m->restore();

        return back()->with('ok', __('Восстановлено'));
    }
}
