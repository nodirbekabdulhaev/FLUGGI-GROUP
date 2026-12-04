<?php

namespace Tests\Feature;

use App\Models\Debt;
use App\Models\DiscountRule;
use App\Services\EnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_largest_matching_rule_wins_and_manual_discount_is_not_lowered(): void
    {
        $this->makeOrg();
        $group = $this->makeGroup();                     // 600 000
        DiscountRule::create(['name' => 'All 5%', 'scope' => 'all', 'type' => 'percent', 'value' => 5, 'is_active' => true]);
        DiscountRule::create(['name' => 'Group 100k', 'scope' => 'group', 'targets' => [$group->id], 'type' => 'amount', 'value' => 100000, 'is_active' => true]);
        DiscountRule::create(['name' => 'Expired', 'scope' => 'all', 'type' => 'percent', 'value' => 50, 'active_to' => today()->subDay(), 'is_active' => true]);
        DiscountRule::create(['name' => 'Off', 'scope' => 'all', 'type' => 'percent', 'value' => 90, 'is_active' => false]);

        $gs = app(EnrollmentService::class)->enroll($this->makeStudent(), $group);
        $this->assertEquals(100000, (float) $gs->discount);
        $this->assertEquals(500000, Debt::first()->charged);

        $g2 = $this->makeGroup();
        $gs2 = app(EnrollmentService::class)->enroll($this->makeStudent(), $g2, ['discount' => 200000]);
        $this->assertEquals(200000, (float) $gs2->discount);      // manual > rule
        $gs3 = app(EnrollmentService::class)->enroll($this->makeStudent(), $this->makeGroup());
        $this->assertEquals(30000, (float) $gs3->discount);       // only the 5% rule matches
    }

    public function test_admin_can_create_rule(): void
    {
        $org = $this->makeOrg();
        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->post('/discounts', ['name' => 'X', 'scope' => 'all', 'type' => 'percent', 'value' => 10])->assertRedirect();
        \App\Support\Tenant::set($org->id);
        $this->assertSame(1, DiscountRule::count());
        $this->actingAs($admin)->get('/discounts')->assertOk();
    }
}
