<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Календарь внешних съёмок: съёмки по слотам дня (предложение SMM → подтверждение проект-менеджера), повтор по неделям,
 * инвентаризация аппаратуры и отметка нужной аппаратуры на каждой съёмке. Повторный запуск безопасен.
 */
return new class extends Migration
{
    public function up(): void
    {
        $charset = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        if (! Schema::hasTable('shoot_equipment')) {
            DB::statement("CREATE TABLE `shoot_equipment` (
                `id` CHAR(36) NOT NULL,
                `name` VARCHAR(191) NOT NULL,
                `category` VARCHAR(60) NULL,
                `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
                `note` TEXT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
                `updated_at` DATETIME(3) NOT NULL,
                `deleted_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`)
            ) $charset");
        }
        if (! Schema::hasTable('shoots')) {
            DB::statement("CREATE TABLE `shoots` (
                `id` CHAR(36) NOT NULL,
                `title` VARCHAR(191) NOT NULL,
                `location` VARCHAR(191) NULL,
                `date` DATE NOT NULL,
                `start_time` TIME NOT NULL,
                `end_time` TIME NOT NULL,
                `status` ENUM('PROPOSED', 'CONFIRMED', 'REJECTED', 'CANCELLED', 'DONE') NOT NULL DEFAULT 'PROPOSED',
                `note` TEXT NULL,
                `proposed_by_id` CHAR(36) NULL,
                `decided_by_id` CHAR(36) NULL,
                `decided_at` DATETIME(3) NULL,
                `decision_note` TEXT NULL,
                `series_id` CHAR(36) NULL,
                `recurrence` ENUM('NONE', 'WEEKLY') NOT NULL DEFAULT 'NONE',
                `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
                `updated_at` DATETIME(3) NOT NULL,
                `deleted_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                INDEX `shoots_date_idx` (`date`, `status`),
                INDEX `shoots_series_idx` (`series_id`)
            ) $charset");
        }
        if (! Schema::hasTable('shoot_equipment_items')) {
            DB::statement("CREATE TABLE `shoot_equipment_items` (
                `id` CHAR(36) NOT NULL,
                `shoot_id` CHAR(36) NOT NULL,
                `equipment_id` CHAR(36) NOT NULL,
                `qty` INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (`id`),
                UNIQUE INDEX `shoot_equipment_items_key` (`shoot_id`, `equipment_id`),
                CONSTRAINT `shoot_equipment_items_shoot_fkey` FOREIGN KEY (`shoot_id`) REFERENCES `shoots`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `shoot_equipment_items_equipment_fkey` FOREIGN KEY (`equipment_id`) REFERENCES `shoot_equipment`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) $charset");
        }
    }

    public function down(): void {}
};
