<?php

namespace App\Console\Commands;

use App\Services\OrganizationSetup;
use Illuminate\Console\Command;

class SyncRoles extends Command
{
    protected $signature = 'erp:sync-roles';
    protected $description = 'Синхронизировать системные роли и права (после обновления кода; идемпотентно)';

    public function handle(): int
    {
        OrganizationSetup::syncRoles();
        $this->info('Роли и права синхронизированы.');

        return self::SUCCESS;
    }
}
