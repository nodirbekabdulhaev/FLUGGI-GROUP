<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Lesson;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Services\AttendanceService;
use App\Services\EnrollmentService;
use App\Services\SmsService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SmsTest extends TestCase
{
    use RefreshDatabase;

    private function org(int $balance = 100)
    {
        $org = $this->makeOrg();
        $org->update(['sms_balance' => $balance]);
        Tenant::set($org->id);

        return $org->fresh();
    }

    public function test_parts_count_for_latin_and_unicode(): void
    {
        $this->assertSame(1, SmsService::parts(str_repeat('a', 160)));
        $this->assertSame(2, SmsService::parts(str_repeat('a', 161)));
        $this->assertSame(1, SmsService::parts(str_repeat('я', 70)));
        $this->assertSame(2, SmsService::parts(str_repeat('я', 71)));
    }

    public function test_queue_charges_balance_and_process_sends(): void
    {
        $this->org(10);
        $sms = app(SmsService::class);
        $sms->queue('90 123 45 67', 'Salom', null);
        $this->assertSame(9, $sms->balance());
        $this->assertSame('+998901234567', SmsMessage::first()->phone);

        [$sent, $failed] = $sms->process();
        $this->assertSame([1, 0], [$sent, $failed]);
        $this->assertSame('sent', SmsMessage::first()->status);
    }

    public function test_cannot_send_without_balance_and_dedupe_works(): void
    {
        $this->org(1);
        $sms = app(SmsService::class);
        $sms->queue('+998901234567', 'a', null, null, 'k1');
        $this->assertNull($sms->queue('+998901234567', 'a', null, null, 'k1'));
        $this->expectException(ValidationException::class);
        $sms->queue('+998901234568', 'b');
    }

    public function test_failed_delivery_refunds_balance(): void
    {
        $this->org(5);
        config(['services.sms.driver' => 'eskiz', 'services.eskiz.email' => 'x', 'services.eskiz.password' => 'y']);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['message' => 'bad'], 500)]);
        $sms = app(SmsService::class);
        $sms->queue('+998901234567', 'Salom');
        $this->assertSame(4, $sms->balance());
        [$sent, $failed] = $sms->process();
        $this->assertSame(1, $failed);
        $this->assertSame(5, Organization::find(Tenant::id())->sms_balance);
    }

    public function test_campaign_renders_variables_and_targets_guardians(): void
    {
        $this->org(50);
        $group = $this->makeGroup();
        $s = $this->makeStudent(['first_name' => 'Ali']);
        app(EnrollmentService::class)->enroll($s, $group);
        $g = Guardian::create(['full_name' => 'Karim', 'phone' => '+998901112233']);
        $s->guardians()->attach($g->id, ['relation' => 'father', 'is_primary' => true]);

        $n = app(SmsService::class)->campaign('Salom {ism}, {markaz}', ['type' => 'guardians', 'mode' => 'all']);
        $this->assertSame(1, $n);
        $this->assertStringContainsString('Karim', SmsMessage::first()->body);
        $this->assertStringContainsString('Test Center', SmsMessage::first()->body);
    }

    public function test_absence_triggers_sms_when_template_configured(): void
    {
        $this->org(20);
        $group = $this->makeGroup();
        $s = $this->makeStudent(['first_name' => 'Aziz']);
        app(EnrollmentService::class)->enroll($s, $group);
        $g = Guardian::create(['full_name' => 'Papa', 'phone' => '+998900000001']);
        $s->guardians()->attach($g->id, ['relation' => 'father', 'is_primary' => true]);
        $tpl = SmsTemplate::create(['name' => 'Absent', 'body' => '{ism} bugun darsga kelmadi', 'status' => 'approved']);
        Setting::put('sms.auto.absence', (string) $tpl->id);

        $lesson = Lesson::create(['group_id' => $group->id, 'branch_id' => $group->branch_id, 'teacher_id' => $group->teacher_id, 'lesson_date' => today(), 'start_time' => '18:00:00', 'end_time' => '19:30:00']);
        app(AttendanceService::class)->mark($lesson, [$s->id => ['status' => 'absent']]);
        app(AttendanceService::class)->mark($lesson->fresh(), [$s->id => ['status' => 'absent']]);   // re-mark: no duplicate

        $this->assertSame(1, SmsMessage::count());
        $this->assertSame('+998900000001', SmsMessage::first()->phone);
        $this->assertStringContainsString('Aziz', SmsMessage::first()->body);
    }

    public function test_sms_page_requires_permission_and_renders(): void
    {
        $this->org();
        $this->actingAs($this->makeUser('teacher'))->get('/sms')->assertForbidden();
        $this->actingAs($this->makeUser('admin'))->get('/sms')->assertOk()->assertSee('SMS');
    }

    public function test_estimate_and_send_via_http(): void
    {
        $this->org(30);
        $this->makeStudent(['first_name' => 'Bek', 'phone' => '+998901110000']);
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->postJson('/sms/estimate', ['type' => 'students', 'mode' => 'all', 'body' => 'Salom {ism}'])
            ->assertOk()->assertJson(['recipients' => 1, 'sms' => 1, 'balance' => 30]);
        $this->actingAs($admin)->post('/sms/send', ['type' => 'students', 'mode' => 'all', 'body' => 'Salom {ism}'])->assertRedirect('/sms');
        $this->assertSame('sent', SmsMessage::first()->status);
        $this->assertSame(29, Organization::find(Tenant::id())->sms_balance);
    }

    public function test_templates_are_tenant_isolated(): void
    {
        $a = $this->org();
        SmsTemplate::create(['name' => 'Mine', 'body' => 'x']);
        $b = app(\App\Services\OrganizationSetup::class)->createOrganization('Other');
        Tenant::set($b->id);
        $this->assertSame(0, SmsTemplate::count());
    }
}
