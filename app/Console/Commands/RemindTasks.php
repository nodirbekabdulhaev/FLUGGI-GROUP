<?php

namespace App\Console\Commands;

use App\Services\TaskService;
use Illuminate\Console\Command;

class RemindTasks extends Command
{
    use RunsPerOrganization;

    protected $signature = 'tasks:remind';
    protected $description = 'Напоминания о задачах на сегодня и просроченных (cron 08:30)';

    public function handle(): int
    {
        return $this->eachOrganization(fn () => $this->info('reminders: '.app(TaskService::class)->remind()));
    }
}
