<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Счёт-фактура по приходу от клиента: номер и дата. В годовой отчёт выручка попадает по дате счёт-фактуры,
 * приходы без неё (или со счёт-фактурой следующего года) — авансы. Повторный запуск безопасен.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('acc_transactions', 'invoice_date')) {
            return;
        }
        DB::statement('ALTER TABLE `acc_transactions` ADD COLUMN `invoice_number` VARCHAR(64) NULL, ADD COLUMN `invoice_date` DATE NULL');
        DB::statement('ALTER TABLE `acc_transactions` ADD INDEX `acc_transactions_invoice_date_idx` (`invoice_date`)');
    }

    public function down(): void {}
};
