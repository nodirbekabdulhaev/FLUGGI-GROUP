<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Связь «счёт-фактура ↔ приход от клиента» с суммой в UZS: одна оплата может покрывать несколько счёт-фактур, одна счёт-фактура — быть оплачена частями.
 * Старые отметки (номер и дата прямо на операции и привязка acc_invoices.transaction_id) переносятся в связи; введённые вручную становятся
 * счёт-фактурами с пометкой «вручную». Повторный запуск безопасен.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('acc_invoice_links')) {
            DB::statement('CREATE TABLE `acc_invoice_links` (
                `id` CHAR(36) NOT NULL,
                `invoice_id` CHAR(36) NOT NULL,
                `transaction_id` CHAR(36) NOT NULL,
                `amount` DECIMAL(18, 2) NOT NULL,
                `created_by_id` CHAR(36) NULL,
                `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
                `updated_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `acc_invoice_links_pair_key` (`invoice_id`, `transaction_id`),
                KEY `acc_invoice_links_transaction_idx` (`transaction_id`),
                CONSTRAINT `acc_invoice_links_invoice_id_fkey` FOREIGN KEY (`invoice_id`) REFERENCES `acc_invoices`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `acc_invoice_links_transaction_id_fkey` FOREIGN KEY (`transaction_id`) REFERENCES `acc_transactions`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
        $now = now()->format('Y-m-d H:i:s.v');
        if (Schema::hasColumn('acc_invoices', 'transaction_id')) {
            foreach (DB::table('acc_invoices')->whereNotNull('transaction_id')->get(['id', 'transaction_id', 'amount']) as $i) {
                DB::table('acc_invoice_links')->insertOrIgnore(['id' => (string) Str::uuid(), 'invoice_id' => $i->id, 'transaction_id' => $i->transaction_id, 'amount' => $i->amount, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::statement('ALTER TABLE `acc_invoices` DROP FOREIGN KEY `acc_invoices_transaction_id_fkey`');
            DB::statement('ALTER TABLE `acc_invoices` DROP INDEX `acc_invoices_transaction_idx`');
            DB::statement('ALTER TABLE `acc_invoices` DROP COLUMN `transaction_id`');
        }
        if (Schema::hasColumn('acc_transactions', 'invoice_date')) {
            $rows = DB::table('acc_transactions')->whereNotNull('invoice_date')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('acc_invoice_links as l')->whereColumn('l.transaction_id', 'acc_transactions.id'))
                ->get(['id', 'invoice_number', 'invoice_date', 'amount', 'counterparty']);
            foreach ($rows as $r) {
                $id = (string) Str::uuid();
                DB::table('acc_invoices')->insert(['id' => $id, 'external_id' => 'manual:'.$id, 'number' => (string) $r->invoice_number, 'invoice_date' => $r->invoice_date, 'status' => 'Введена вручную', 'state' => 'ACCEPTED',
                    'buyer_name' => $r->counterparty, 'amount' => $r->amount, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('acc_invoice_links')->insert(['id' => (string) Str::uuid(), 'invoice_id' => $id, 'transaction_id' => $r->id, 'amount' => $r->amount, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::statement('ALTER TABLE `acc_transactions` DROP INDEX `acc_transactions_invoice_date_idx`');
            DB::statement('ALTER TABLE `acc_transactions` DROP COLUMN `invoice_number`, DROP COLUMN `invoice_date`');
        }
    }

    public function down(): void {}
};
