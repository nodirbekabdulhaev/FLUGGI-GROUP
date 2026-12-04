<?php

namespace App\Console\Commands;

use App\Services\BillingService;
use Illuminate\Console\Command;

class AccrueBilling extends Command
{
    use RunsPerOrganization;

    protected $signature = 'billing:accrue';
    protected $description = 'Начисление оплат по режиму биллинга (ежемесячно / за занятие), cron ежедневно';

    public function handle(): int
    {
        return $this->eachOrganization(fn () => $this->info(app(BillingService::class)->accrueAll().' accruals'));
    }
}
