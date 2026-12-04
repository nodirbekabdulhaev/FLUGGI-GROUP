<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;

class TaskService
{
    public function __construct(protected NotificationService $notifications) {}

    public function create(array $d, int $creatorId): Task
    {
        $task = Task::create($d + ['created_by' => $creatorId, 'status' => 'open']);
        if ($task->assignee_id && $task->assignee_id !== $creatorId && ($u = User::find($task->assignee_id))) {
            $this->notifications->toUser($u, 'task', 'Новая задача', $task->title.($task->due_date ? ' · до '.$task->due_date->format('d.m.Y') : ''), '/tasks', 'task-new:'.$task->id);
        }

        return $task;
    }

    public function setStatus(Task $task, string $status): Task
    {
        $task->update(['status' => $status, 'completed_at' => $status === 'done' ? now() : null]);

        return $task;
    }

    /** Daily reminder: tasks due today or overdue, once per task per day. Returns number of reminders. */
    public function remind(): int
    {
        $n = 0;
        Task::with('assignee')->where('status', '!=', 'done')->whereNotNull('assignee_id')->whereNotNull('due_date')
            ->whereDate('due_date', '<=', today())->get()->each(function (Task $t) use (&$n) {
                if (! $t->assignee || ! $t->assignee->is_active) {
                    return;
                }
                $label = $t->isOverdue() ? 'Просрочена задача' : 'Задача на сегодня';
                $n += $this->notifications->toUser($t->assignee, 'task', $label, $t->title, '/tasks', 'task-due:'.$t->id.':'.today()->toDateString()) ? 1 : 0;
            });

        return $n;
    }
}
