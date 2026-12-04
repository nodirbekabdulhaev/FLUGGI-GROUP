<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function org(Blueprint $t, bool $branch = false): void
    {
        $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
        if ($branch) {
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
        }
    }

    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $t) {
            $t->unsignedInteger('sms_balance')->default(0);
        });

        Schema::create('sms_templates', function (Blueprint $t) {
            $t->id();
            $this->org($t);
            $t->string('name');
            $t->text('body');
            $t->string('status', 16)->default('approved');   // draft|pending|approved|rejected
            $t->boolean('is_shared')->default(false);
            $t->string('comment')->nullable();
            $t->timestamps();
        });

        Schema::create('sms_messages', function (Blueprint $t) {
            $t->id();
            $this->org($t);
            $t->foreignId('template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $t->nullableMorphs('recipient');
            $t->string('phone', 32);
            $t->text('body');
            $t->unsignedTinyInteger('parts')->default(1);
            $t->string('status', 16)->default('pending');     // pending|sent|failed
            $t->string('provider_id')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->string('dedupe_key', 120)->nullable()->unique();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('sms_package_requests', function (Blueprint $t) {
            $t->id();
            $this->org($t);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('quantity');
            $t->decimal('amount', 14, 2)->default(0);
            $t->string('receipt_path')->nullable();
            $t->string('note')->nullable();
            $t->string('status', 16)->default('pending');     // pending|approved|rejected
            $t->timestamps();
        });

        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $this->org($t);
            $t->date('date');
            $t->string('name');
            $t->timestamps();
            $t->unique(['organization_id', 'date']);
        });

        Schema::create('discount_rules', function (Blueprint $t) {
            $t->id();
            $this->org($t);
            $t->string('name');
            $t->string('scope', 16)->default('all');           // all|group|students
            $t->json('targets')->nullable();                    // group ids or student ids
            $t->string('type', 16)->default('percent');         // percent|amount
            $t->decimal('value', 14, 2);
            $t->date('active_from')->nullable();
            $t->date('active_to')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('tasks', function (Blueprint $t) {
            $t->id();
            $this->org($t, true);
            $t->string('title');
            $t->text('body')->nullable();
            $t->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->nullableMorphs('subject');
            $t->date('due_date')->nullable();
            $t->string('status', 16)->default('open');         // open|in_progress|done
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['assignee_id', 'status']);
        });

        Schema::create('salary_brackets', function (Blueprint $t) {
            $t->id();
            $this->org($t);
            $t->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('from_count');
            $t->unsignedInteger('to_count')->nullable();
            $t->decimal('amount', 14, 2);                       // bonus per student inside the bracket
            $t->timestamps();
        });

        Schema::create('billing_accruals', function (Blueprint $t) {
            $t->id();
            $this->org($t);
            $t->foreignId('group_student_id')->constrained('group_students')->cascadeOnDelete();
            $t->string('period', 40);
            $t->decimal('amount', 14, 2);
            $t->timestamps();
            $t->unique(['group_student_id', 'period']);
        });

        Schema::table('teachers', function (Blueprint $t) {
            $t->boolean('can_take_payments')->default(false);
        });

        Schema::table('students', function (Blueprint $t) {
            $t->string('referral_code', 12)->nullable()->unique();
            $t->foreignId('referred_by_id')->nullable()->constrained('students')->nullOnDelete();
            $t->boolean('referral_rewarded')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $t) {
            $t->dropConstrainedForeignId('referred_by_id');
            $t->dropColumn(['referral_code', 'referral_rewarded']);
        });
        Schema::table('teachers', fn (Blueprint $t) => $t->dropColumn('can_take_payments'));
        foreach (['billing_accruals', 'salary_brackets', 'tasks', 'discount_rules', 'holidays', 'sms_package_requests', 'sms_messages', 'sms_templates'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn('sms_balance'));
    }
};
