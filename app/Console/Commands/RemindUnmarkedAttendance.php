<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use Illuminate\Console\Command;

class RemindUnmarkedAttendance extends Command
{
    use RunsPerOrganization;

    protected $signature = 'attendance:remind-unmarked';
    protected $description = 'Напомнить преподавателям, если через 30 минут после занятия нет отметок (cron каждые 10 минут)';

    public function handle(): int
    {
        return $this->eachOrganization(fn () => $this->info('reminders: '.app(AttendanceService::class)->remindUnmarked()));
    }
}
