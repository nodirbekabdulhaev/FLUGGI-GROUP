<?php

namespace App\Console\Commands;

use App\Services\SmsService;
use Illuminate\Console\Command;

class ProcessSms extends Command
{
    use RunsPerOrganization;

    protected $signature = 'sms:process';
    protected $description = 'Отправка очереди SMS (cron каждые 5 минут)';

    public function handle(): int
    {
        return $this->eachOrganization(function () {
            [$sent, $failed] = app(SmsService::class)->process();
            if ($sent || $failed) {
                $this->info("sms sent: $sent, failed: $failed");
            }
        });
    }
}
