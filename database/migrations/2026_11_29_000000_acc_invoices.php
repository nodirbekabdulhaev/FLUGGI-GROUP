<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Электронные счёт-фактуры (выгрузка из платформы электронных документов): номер, дата, покупатель, сумма, статус.
 * Принятые (state ACCEPTED) привязываются к приходам от клиентов (transaction_id). Повторная загрузка обновляет строки по external_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acc_invoices')) {
            return;
        }
        DB::statement('CREATE TABLE `acc_invoices` (
            `id` CHAR(36) NOT NULL,
            `external_id` VARCHAR(64) NOT NULL,
            `number` VARCHAR(128) NOT NULL,
            `invoice_date` DATE NULL,
            `kind` VARCHAR(64) NULL,
            `status` VARCHAR(128) NOT NULL,
            `state` VARCHAR(16) NOT NULL,
            `contract` VARCHAR(191) NULL,
            `buyer_inn` VARCHAR(32) NULL,
            `buyer_name` VARCHAR(255) NULL,
            `amount` DECIMAL(18, 2) NOT NULL DEFAULT 0,
            `note` VARCHAR(255) NULL,
            `transaction_id` CHAR(36) NULL,
            `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
            `updated_at` DATETIME(3) NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `acc_invoices_external_id_key` (`external_id`),
            KEY `acc_invoices_date_idx` (`invoice_date`),
            KEY `acc_invoices_state_idx` (`state`),
            KEY `acc_invoices_transaction_idx` (`transaction_id`),
            CONSTRAINT `acc_invoices_transaction_id_fkey` FOREIGN KEY (`transaction_id`) REFERENCES `acc_transactions`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    public function down(): void {}
};
