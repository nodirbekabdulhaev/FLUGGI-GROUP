<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Расход из денег партнёра привязывается к кошельку: в бухгалтерии появляется расход с этого счёта. Повторный запуск безопасен. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('partner_spendings') && ! Schema::hasColumn('partner_spendings', 'account_id')) {
            DB::statement('ALTER TABLE `partner_spendings` ADD COLUMN `account_id` CHAR(36) NULL AFTER `date`, ADD COLUMN `transaction_id` CHAR(36) NULL AFTER `account_id`');
        }
    }

    public function down(): void {}
};
