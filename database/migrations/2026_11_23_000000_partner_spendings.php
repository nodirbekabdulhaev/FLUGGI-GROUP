<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Инвестиции партнёра»: на что потрачены деньги партнёра (вещи в офис, зарплата и т. д.). Взносы партнёра — операции бухгалтерии с категорией PARTNER_INVEST. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('partner_spendings')) {
            return;
        }
        DB::statement("CREATE TABLE `partner_spendings` (
            `id` CHAR(36) NOT NULL,
            `kind` ENUM('PURCHASE', 'SALARY', 'OTHER') NOT NULL DEFAULT 'PURCHASE',
            `title` VARCHAR(191) NOT NULL,
            `quantity` DECIMAL(12, 2) NOT NULL DEFAULT 1,
            `amount` DECIMAL(18, 2) NOT NULL,
            `currency` CHAR(3) NOT NULL DEFAULT 'UZS',
            `date` DATE NOT NULL,
            `note` TEXT NULL,
            `created_by_id` CHAR(36) NULL,
            `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
            `updated_at` DATETIME(3) NOT NULL,
            `deleted_at` DATETIME(3) NULL,
            PRIMARY KEY (`id`),
            INDEX `partner_spendings_date_idx` (`date`)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public function down(): void {}
};
