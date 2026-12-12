<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_pages_redirect_guests_to_login(): void
    {
        $this->get(route('chatbot.index'))
            ->assertRedirect(route('login'));

        $this->get(route('business-data.index'))
            ->assertRedirect(route('login'));
    }

    public function test_user_can_register_and_is_sent_to_business_setup(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Buat akun');

        $this->post(route('register.store'), [
            'name' => 'Pemilik Warung',
            'email' => 'pemilik@example.test',
            'password' => 'KataSandi-aman-123',
            'password_confirmation' => 'KataSandi-aman-123',
        ])
            ->assertRedirect(route('settings.index'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'pemilik@example.test']);
        $this->assertNotSame('KataSandi-aman-123', User::query()->where('email', 'pemilik@example.test')->value('password'));
    }

    public function test_user_can_log_in_and_log_out(): void
    {
        $user = User::factory()->create([
            'email' => 'pemilik@example.test',
            'password' => Hash::make('KataSandi-aman-123'),
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Masuk');

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'KataSandi-aman-123',
        ])
            ->assertRedirect(route('chatbot.index'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
