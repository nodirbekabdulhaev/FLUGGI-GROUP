<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Task;
use App\Services\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_notify_remind_once_and_complete(): void
    {
        $this->makeOrg();
        $boss = $this->makeUser('super_admin');
        $m = $this->makeUser('sales_manager');
        $svc = app(TaskService::class);
        $t = $svc->create(['title' => 'Позвонить', 'assignee_id' => $m->id, 'due_date' => today()->toDateString()], $boss->id);
        $this->assertSame(1, Notification::where('user_id', $m->id)->where('type', 'task')->count());

        $this->assertSame(1, $svc->remind());
        $this->assertSame(0, $svc->remind());                   // once per day
        $this->assertFalse($t->fresh()->isOverdue());

        $svc->setStatus($t, 'done');
        $this->assertNotNull($t->fresh()->completed_at);
        $this->assertSame(0, $svc->remind());
    }

    public function test_user_without_manage_sees_only_own_tasks_and_cannot_create(): void
    {
        $org = $this->makeOrg();
        $boss = $this->makeUser('super_admin');
        $m = $this->makeUser('sales_manager');
        Task::create(['title' => 'Mine', 'assignee_id' => $m->id, 'created_by' => $boss->id, 'status' => 'open']);
        Task::create(['title' => 'Other', 'assignee_id' => $boss->id, 'created_by' => $boss->id, 'status' => 'open']);
        $this->actingAs($m)->get('/tasks')->assertOk()->assertSee('Mine')->assertDontSee('Other');
        \App\Support\Tenant::set($org->id);
        $this->actingAs($this->makeUser('teacher'))->post('/tasks', ['title' => 'x'])->assertForbidden();
        $this->actingAs($boss)->get('/tasks/report')->assertOk();
    }
}
