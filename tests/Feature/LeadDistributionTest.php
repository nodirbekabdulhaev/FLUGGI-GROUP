<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Setting;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadDistributionTest extends TestCase
{
    use RefreshDatabase;

    public function test_round_robin_cycles_through_pool_and_respects_explicit_manager(): void
    {
        $this->makeOrg();
        $a = $this->makeUser('sales_manager');
        $b = $this->makeUser('sales_manager');
        $svc = app(LeadService::class);
        $mk = fn (array $x = []) => $svc->create($x + ['first_name' => 'L', 'phone' => '+99890'.random_int(1000000, 9999999), 'branch_id' => $this->branch()->id], null, false);

        $this->assertNull($mk()->manager_id);                       // off by default
        Setting::put('leads.distribution', 'round_robin');
        Setting::put('leads.pool', $a->id.','.$b->id);
        $got = [$mk()->manager_id, $mk()->manager_id, $mk()->manager_id];
        $this->assertSame([$a->id, $b->id, $a->id], $got);
        $this->assertSame($b->id, $mk(['manager_id' => $b->id])->manager_id);
        $this->assertSame($b->id, $mk()->manager_id);               // explicit pick did not move the cursor
    }

    public function test_calls_report(): void
    {
        $this->makeOrg();
        $m = $this->makeUser('sales_manager');
        $lead = app(LeadService::class)->create(['first_name' => 'X', 'phone' => '+998901234500', 'branch_id' => $this->branch()->id, 'manager_id' => $m->id], null, false);
        app(LeadService::class)->note($lead, 'qo\'ng\'iroq', 'call', $m->id);
        app(LeadService::class)->note($lead, 'qo\'ng\'iroq 2', 'call', $m->id);
        $rows = app(\App\Services\ReportService::class)->calls(today()->subDay(), today());
        $this->assertSame(2, $rows[0]['calls']);
        $this->assertSame(1, $rows[0]['assigned']);
        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->get('/reports/calls')->assertOk();
    }
}
