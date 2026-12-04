<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_students', function (Blueprint $t) {
            // billing mode is snapshotted per membership so changing the org setting only affects NEW enrolments
            $t->string('billing_mode', 24)->default('full_course')->after('discount');
            $t->decimal('discount_percent', 5, 2)->default(0)->after('billing_mode');
        });
    }

    public function down(): void
    {
        Schema::table('group_students', fn (Blueprint $t) => $t->dropColumn(['billing_mode', 'discount_percent']));
    }
};
