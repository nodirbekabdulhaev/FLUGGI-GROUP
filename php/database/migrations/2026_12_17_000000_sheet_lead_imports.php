<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Какие строки таблицы Google Sheets уже превращены в лиды (ключ — последние 9 цифр телефона), чтобы повторный импорт не задваивал лиды
 * и закрытый лид не возвращался. Повторный запуск безопасен.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sheet_lead_imports')) {
            return;
        }
        DB::statement('CREATE TABLE `sheet_lead_imports` (
            `id` CHAR(36) NOT NULL,
            `phone_key` VARCHAR(20) NOT NULL,
            `company` VARCHAR(200) NULL,
            `lead_id` CHAR(36) NULL,
            `owner_id` CHAR(36) NULL,
            `outcome` VARCHAR(20) NOT NULL,
            `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
            `updated_at` DATETIME(3) NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `sheet_lead_imports_phone_key` (`phone_key`),
            KEY `sheet_lead_imports_owner_created_idx` (`owner_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function down(): void {}
};
