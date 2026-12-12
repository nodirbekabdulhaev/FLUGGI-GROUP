<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** deal_stages.is_active — свои этапы воронки можно скрывать (удалять) без потери истории переходов. Повторный запуск безопасен. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deal_stages') && ! Schema::hasColumn('deal_stages', 'is_active')) {
            DB::statement('ALTER TABLE `deal_stages` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `color`');
        }
    }

    public function down(): void {}
};
