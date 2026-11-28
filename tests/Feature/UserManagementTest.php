<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_university_admin_can_create_a_university_unit(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Strategic Planning Unit',
            'email' => 'planning@example.test',
            'role' => 'university_unit',
            'password' => 'example-password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'planning@example.test',
            'role' => 'university_unit',
            'faculty_id' => null,
            'department_id' => null,
        ]);
    }

    public function test_university_admin_can_reset_a_unit_password(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $unit = User::factory()->create(['role' => 'university_unit']);

        $this->actingAs($admin)->post(route('admin.users.reset-password', $unit))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertFalse(Hash::check('password', $unit->refresh()->password));
    }

    public function test_university_unit_cannot_manage_users(): void
    {
        $unit = User::factory()->create(['role' => 'university_unit']);
        $admin = User::factory()->create(['role' => 'university_admin']);

        $this->actingAs($unit)->get(route('admin.users.index'))->assertForbidden();
        $this->post(route('admin.users.reset-password', $admin))->assertForbidden();
        $this->assertTrue(Hash::check('password', $admin->refresh()->password));
    }
}
