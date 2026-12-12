<?php

namespace Tests\Feature\Identity;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Jobs\SendMailNotification;
use App\Modules\Notifications\Models\NotificationDelivery;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    public function test_reset_link_is_sent_used_once_and_does_not_reveal_accounts(): void
    {
        $this->seed(NotificationTemplateSeeder::class);
        Queue::fake();
        $user = User::factory()->create(['email' => 'ada@example.test']);
        $suspended = User::factory()->suspended()->create(['email' => 'off@example.test']);

        $generic = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nobody@example.test'])->assertOk()->json('status');
        $this->assertSame($generic, $this->postJson('/api/v1/auth/password/forgot', ['email' => $suspended->email])->assertOk()->json('status'));
        $this->assertSame(0, NotificationDelivery::count());

        $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])->assertOk()->assertJsonPath('status', $generic);
        $this->assertSame(1, NotificationDelivery::where(['user_id' => $user->id, 'template_code' => 'auth.password_reset'])->count());
        $body = null;
        Queue::assertPushed(SendMailNotification::class, function ($job) use (&$body) {
            $body = $job->body;

            return true;
        });
        preg_match('/token=([a-f0-9]+)/', $body, $m);
        $token = $m[1];
        $this->assertStringContainsString('/reset-password?token=', $body);

        $this->postJson('/api/v1/auth/password/reset', ['token' => $token, 'email' => $user->email, 'password' => 'weak', 'password_confirmation' => 'weak'])->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/password/reset', ['token' => 'wrong', 'email' => $user->email, 'password' => 'New-password-2027', 'password_confirmation' => 'New-password-2027'])->assertJsonValidationErrors('token');
        $this->postJson('/api/v1/auth/password/reset', ['token' => $token, 'email' => $user->email, 'password' => 'New-password-2027', 'password_confirmation' => 'New-password-2027'])->assertOk();
        $this->assertTrue(Hash::check('New-password-2027', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'password_reset']);
        $this->postJson('/api/v1/auth/password/reset', ['token' => $token, 'email' => $user->email, 'password' => 'Other-password-2027', 'password_confirmation' => 'Other-password-2027'])->assertJsonValidationErrors('token');

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'New-password-2027'])->assertOk();
    }
}
