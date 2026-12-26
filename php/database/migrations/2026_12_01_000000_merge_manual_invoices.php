<?php

use App\Services\Accounting\InvoicesService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Счёт-фактуры, которые раньше были введены вручную по отдельной оплате (номер и дата на операции), а теперь есть в выгрузке,
 * объединяются с настоящей счёт-фактурой: иначе в акте сверки они задваиваются. Повторный запуск безопасен.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acc_invoice_links')) {
            InvoicesService::mergeManual();
        }
    }

    public function down(): void {}
};
