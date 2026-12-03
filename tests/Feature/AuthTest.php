<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_can_register_and_receives_token(): void
    {
        $this->postJson('/api/register', [
            'full_name' => 'Test Patient', 'email' => 'p@test.dz',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'role']]);

        $this->assertDatabaseHas('patients', ['user_id' => User::where('email', 'p@test.dz')->value('id')]);
    }

    public function test_password_is_hashed(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);

        $this->assertNotSame('secret123', $user->password);
    }

    public function test_login_with_valid_and_invalid_credentials(): void
    {
        User::factory()->create(['email' => 'a@test.dz', 'password' => 'secret123']);

        $this->postJson('/api/login', ['email' => 'a@test.dz', 'password' => 'secret123'])
            ->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/login', ['email' => 'a@test.dz', 'password' => 'wrong'])
            ->assertStatus(422);
    }

    public function test_inactive_account_cannot_login(): void
    {
        User::factory()->create(['email' => 'x@test.dz', 'password' => 'secret123', 'is_active' => false]);

        $this->postJson('/api/login', ['email' => 'x@test.dz', 'password' => 'secret123'])->assertForbidden();
    }

    public function test_protected_routes_require_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_change_password(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/password', [
            'current_password' => 'secret123', 'password' => 'newsecret456', 'password_confirmation' => 'newsecret456',
        ])->assertOk();

        $this->assertTrue(\Hash::check('newsecret456', $user->fresh()->password));
    }
}
