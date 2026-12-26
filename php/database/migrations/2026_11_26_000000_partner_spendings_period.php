<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** partner_spendings.period — за какой месяц выплачена зарплата (расход типа «Зарплата»). Повторный запуск безопасен. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('partner_spendings') && ! Schema::hasColumn('partner_spendings', 'period')) {
            DB::statement('ALTER TABLE `partner_spendings` ADD COLUMN `period` CHAR(7) NULL AFTER `date`');
        }
    }

    public function down(): void {}
};
