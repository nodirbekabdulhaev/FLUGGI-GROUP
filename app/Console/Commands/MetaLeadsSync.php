<?php

namespace App\Console\Commands;

use App\Exceptions\BusinessRule;
use App\Services\Integrations\MetaService;
use Illuminate\Console\Command;

/** Дозагрузка лидов лид-формы Meta за последние дни (сверка с Центром лидов): уже принятые пропускаются. */
class MetaLeadsSync extends Command
{
    protected $signature = 'fluggi:meta-leads-sync {form : ID лид-формы в Meta} {--days=7 : за сколько дней}';

    protected $description = 'Загрузить из Meta лиды формы, которых нет в CRM';

    public function handle(): int
    {
        try {
            $r = MetaService::syncForm((string) $this->argument('form'), max(1, (int) $this->option('days')));
        } catch (BusinessRule $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Создано: {$r['created']}, повторные заявки: {$r['repeat']}, уже были: {$r['exists']}, не удалось получить: {$r['pending']}");

        return self::SUCCESS;
    }
}
