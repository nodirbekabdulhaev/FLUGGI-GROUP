<?php

namespace App\Console\Commands;

use App\Models\Organization;
use Illuminate\Console\Command;

class CreditSms extends Command
{
    protected $signature = 'sms:credit {organization : id или slug} {quantity : сколько SMS добавить (можно отрицательное)}';
    protected $description = 'Пополнить SMS-баланс организации (оператор платформы)';

    public function handle(): int
    {
        $key = $this->argument('organization');
        $org = Organization::where('id', $key)->orWhere('slug', $key)->first();
        if (! $org) {
            $this->error('Организация не найдена.');

            return self::FAILURE;
        }
        $org->update(['sms_balance' => max(0, $org->sms_balance + (int) $this->argument('quantity'))]);
        $this->info("{$org->name}: баланс {$org->sms_balance} SMS");

        return self::SUCCESS;
    }
}
