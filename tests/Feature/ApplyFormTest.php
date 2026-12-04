<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Support\Tenant;
use Tests\TestCase;

class ApplyFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_form_hidden_until_enabled_then_creates_target_lead_once(): void
    {
        $org = $this->makeOrg();
        $this->get("/apply/{$org->slug}")->assertNotFound();

        Tenant::set($org->id);
        Setting::put('apply.enabled', '1');
        $this->get("/apply/{$org->slug}")->assertOk()->assertSee($org->name);

        $data = ['name' => 'Ali', 'phone' => '+998901234567', 'utm_source' => 'ig'];
        $this->post("/apply/{$org->slug}", $data)->assertRedirect("/apply/{$org->slug}/thanks");
        $this->post("/apply/{$org->slug}", $data);   // duplicate within 10 minutes
        Tenant::set($org->id);
        $this->assertSame(1, Lead::count());
        $this->assertSame('Target', Lead::first()->source->name);
        $this->get("/apply/{$org->slug}/thanks")->assertOk();
    }

    public function test_honeypot_and_validation_and_admin_settings(): void
    {
        $org = $this->makeOrg();
        Setting::put('apply.enabled', '1');
        $this->post("/apply/{$org->slug}", ['name' => 'Bot', 'phone' => '+998901112233', 'website' => 'x']);
        Tenant::set($org->id);
        $this->assertSame(0, Lead::count());
        $this->post("/apply/{$org->slug}", ['name' => 'X', 'phone' => 'abc'])->assertSessionHasErrors('phone');

        Tenant::set($org->id);
        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->get('/leads-form')->assertOk()->assertSee("/apply/{$org->slug}");
        $this->actingAs($admin)->post('/leads-form', ['enabled' => 0])->assertRedirect();
        Tenant::set($org->id);
        $this->assertSame('0', Setting::get('apply.enabled'));
    }
}
