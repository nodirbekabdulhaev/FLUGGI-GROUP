<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Debt;
use App\Models\GroupStudent;
use App\Models\Lesson;
use App\Models\Payment;
use App\Models\Student;
use App\Services\GamificationService;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Read-only cabinet for a student / parent, opened by a secret link (no password to leak or forget). */
class CabinetController extends Controller
{
    public function show(string $token, GamificationService $game)
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token), 404);
        $student = Student::withoutGlobalScopes()->where('portal_token', $token)->whereNull('deleted_at')->firstOrFail();
        $org = \App\Models\Organization::where('is_active', true)->findOrFail($student->organization_id);

        return Tenant::run($org, function () use ($student, $org, $game) {
            $groupIds = GroupStudent::where('student_id', $student->id)->whereIn('status', ['active', 'frozen'])->pluck('group_id');
            $points = $game->points($student->id);

            return view('cabinet.show', [
                'org' => $org, 'student' => $student, 'stats' => $student->attendanceStats(),
                'groups' => GroupStudent::with('group:id,name')->where('student_id', $student->id)->whereIn('status', ['active', 'frozen'])->get(),
                'lessons' => Lesson::with('group:id,name', 'room:id,name')->whereIn('group_id', $groupIds)->whereDate('lesson_date', '>=', today())->where('status', 'planned')->orderBy('lesson_date')->orderBy('start_time')->limit(8)->get(),
                'debt' => (float) Debt::where('student_id', $student->id)->sum('balance'),
                'payments' => Payment::where('student_id', $student->id)->latest('paid_at')->limit(8)->get(),
                'points' => $points, 'level' => $game->level($points),
                'board' => $groupIds->isNotEmpty() ? $game->leaderboard($groupIds->first(), 5) : collect(),
            ]);
        });
    }

    /** Staff: create / rotate / revoke the cabinet link. */
    public function manage(Request $request, int $id)
    {
        $student = Student::findOrFail($id);
        $d = $request->validate(['action' => 'required|in:create,revoke']);
        $student->update(['portal_token' => $d['action'] === 'create' ? Str::random(40) : null]);

        return back()->with('ok', $d['action'] === 'create' ? __('Ссылка создана') : __('Ссылка отозвана'));
    }
}
