<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Setting;
use App\Models\Student;
use App\Services\EnrollmentService;
use App\Services\PaymentService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_student_gets_unique_code_and_referrer_is_rewarded_once(): void
    {
        $org = $this->makeOrg();
        Setting::put('referral.reward', '50000');
        $this->makeUser('super_admin');
        $a = $this->makeStudent(['first_name' => 'Referrer']);
        $this->assertSame(7, strlen($a->referral_code));
        $this->assertNotSame($a->referral_code, $this->makeStudent()->referral_code);

        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->post('/students', ['first_name' => 'Friend', 'branch_id' => $this->branch()->id, 'referral' => strtolower($a->referral_code)])->assertRedirect();
        Tenant::set($org->id);
        $b = Student::where('first_name', 'Friend')->first();
        $this->assertSame($a->id, $b->referred_by_id);

        $group = $this->makeGroup();
        app(EnrollmentService::class)->enroll($b, $group);
        $pay = app(PaymentService::class);
        $pay->record(['student_id' => $b->id, 'amount' => 100000]);
        $pay->record(['student_id' => $b->id, 'amount' => 100000]);
        $this->assertSame(2, Notification::where('type', 'referral')->where('channel', 'web')->count());   // two staff users, once each
        $this->assertTrue((bool) $b->fresh()->referral_rewarded);
    }
}
