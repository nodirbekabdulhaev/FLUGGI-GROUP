<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrashTest extends TestCase
{
    use RefreshDatabase;

    public function test_restore_within_30_days_only_and_with_permission(): void
    {
        $org = $this->makeOrg();
        $admin = $this->makeUser('super_admin');
        $fresh = $this->makeStudent(['first_name' => 'Fresh']);
        $old = $this->makeStudent(['first_name' => 'Old']);
        $fresh->delete();
        $old->delete();
        Student::onlyTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(40)]);

        $this->actingAs($admin)->get('/trash')->assertOk()->assertSee('Fresh')->assertDontSee('Old');
        Tenant::set($org->id);
        $this->actingAs($admin)->post("/trash/students/{$fresh->id}/restore")->assertRedirect();
        $this->actingAs($admin)->post("/trash/students/{$old->id}/restore")->assertNotFound();
        Tenant::set($org->id);
        $this->assertNotNull(Student::find($fresh->id));
        $this->assertNull(Student::find($old->id));

        $this->actingAs($this->makeUser('teacher'))->get('/trash')->assertForbidden();
    }
}
