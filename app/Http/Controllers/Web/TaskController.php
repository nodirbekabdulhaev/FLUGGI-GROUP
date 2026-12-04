<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\TaskService;
use App\Support\Lookup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TaskController extends Controller
{
    public function __construct(protected TaskService $tasks) {}

    public function index(Request $request)
    {
        $q = Task::with('assignee:id,name')->orderByRaw("CASE status WHEN 'done' THEN 1 ELSE 0 END")->orderBy('due_date')->orderByDesc('id');
        // users without tasks.manage only see tasks assigned to them
        if (! Gate::allows('tasks.manage')) {
            $q->where('assignee_id', $request->user()->id);
        } elseif ($request->query('mine')) {
            $q->where('assignee_id', $request->user()->id);
        }
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }

        return view('tasks.index', ['tasks' => $q->paginate(30)->withQueryString(), 'users' => Lookup::users()]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'title' => 'required|string|max:200', 'body' => 'nullable|string|max:2000',
            'assignee_id' => ['nullable', Lookup::exists('users')], 'due_date' => 'nullable|date',
        ]);
        $this->tasks->create($d, $request->user()->id);

        return back()->with('ok', __('Задача создана'));
    }

    public function status(Request $request, int $id)
    {
        $task = Task::findOrFail($id);
        abort_unless(Gate::allows('tasks.manage') || $task->assignee_id === $request->user()->id, 403);
        $d = $request->validate(['status' => 'required|in:open,in_progress,done']);
        $this->tasks->setStatus($task, $d['status']);

        return back();
    }

    public function destroy(int $id)
    {
        Task::findOrFail($id)->delete();

        return back()->with('ok', __('Удалено'));
    }

    /** Report: tasks per assignee. */
    public function report(Request $request)
    {
        $rows = Task::selectRaw("assignee_id, COUNT(*) AS total, SUM(CASE WHEN status='done' THEN 1 ELSE 0 END) AS done, SUM(CASE WHEN status!='done' AND due_date IS NOT NULL AND due_date < ? THEN 1 ELSE 0 END) AS overdue", [today()->toDateString()])
            ->groupBy('assignee_id')->get();
        $names = \App\Models\User::whereIn('id', $rows->pluck('assignee_id'))->pluck('name', 'id');

        return view('tasks.report', ['rows' => $rows->map(fn ($r) => ['name' => $names[$r->assignee_id] ?? __('Не назначен'), 'total' => (int) $r->total, 'done' => (int) $r->done, 'overdue' => (int) $r->overdue, 'open' => (int) $r->total - (int) $r->done])]);
    }
}
