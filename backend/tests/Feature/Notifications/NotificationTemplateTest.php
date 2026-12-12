<?php

namespace Tests\Feature\Notifications;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Notifications\Services\NotificationService;
use Database\Seeders\NotificationTemplateSeeder;
use Tests\TestCase;

class NotificationTemplateTest extends TestCase
{
    public function test_admin_rewords_a_message_within_its_placeholders(): void
    {
        $this->seed(NotificationTemplateSeeder::class);
        $admin = $this->userWith(['settings.manage']);
        $template = NotificationTemplate::where(['code' => 'workflow.completed', 'channel' => 'in_app'])->firstOrFail();

        $this->actingAs($this->userWith(['users.view']))->getJson('/api/v1/notification-templates')->assertForbidden();
        $row = collect($this->actingAs($admin)->getJson('/api/v1/notification-templates')->assertOk()->json('data'))->firstWhere('id', $template->id);
        $this->assertEqualsCanonicalizing(['process', 'outcome', 'reference'], $row['variables']);

        $this->patchJson("/api/v1/notification-templates/{$template->id}", ['subject' => 'Update', 'body' => 'Hi {{ student_name }}'])
            ->assertJsonValidationErrors('body');
        $this->patchJson("/api/v1/notification-templates/{$template->id}", ['subject' => '{{ reference }}: {{ outcome }}', 'body' => 'Request {{ reference }} has been {{ outcome }}.'])
            ->assertOk()->assertJsonPath('data.updated_by', $admin->name);
        // Removing a placeholder does not lose it: it can be used again later.
        $this->patchJson("/api/v1/notification-templates/{$template->id}", ['subject' => 'Decision made', 'body' => 'A decision was made.'])->assertOk();
        $this->patchJson("/api/v1/notification-templates/{$template->id}", ['subject' => 'Decision on {{ reference }}', 'body' => 'It was {{ outcome }}.'])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated', 'auditable_type' => $template->getMorphClass()]);

        $user = User::factory()->create();
        app(NotificationService::class)->send('workflow.completed', $user, ['reference' => 'WF-1', 'outcome' => 'approved', 'process' => 'X']);
        $this->assertSame('Decision on WF-1', UserNotification::where('user_id', $user->id)->value('title'));

        $reset = NotificationTemplate::where('code', 'auth.password_reset')->firstOrFail();
        $this->patchJson("/api/v1/notification-templates/{$reset->id}", ['subject' => 'Reset', 'body' => '{{ link }}', 'active' => false])->assertJsonValidationErrors('active');
    }
}
