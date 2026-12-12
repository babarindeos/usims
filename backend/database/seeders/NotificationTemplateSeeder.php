<?php

namespace Database\Seeders;

use App\Modules\Notifications\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            ['workflow.completed', 'in_app', '{{ process }} {{ outcome }}', 'Your submission {{ reference }} was {{ outcome }}.'],
            ['workflow.completed', 'mail', '{{ process }}: {{ outcome }}', "Your submission {{ reference }} was {{ outcome }}.\n\nSign in to USIMS for details."],
            ['workflow.overdue', 'in_app', 'Overdue: {{ reference }}', '{{ process }} has waited at {{ stage }} since {{ due }}. It needs your decision.'],
            ['workflow.overdue', 'mail', 'Approval overdue: {{ reference }}', "{{ process }} {{ reference }} has been waiting at the {{ stage }} stage since {{ due }}.\n\nSign in to USIMS and open Approvals to decide."],
            ['workflow.escalated', 'in_app', 'Escalated to you: {{ reference }}', '{{ process }} has been overdue at {{ stage }} since {{ due }} and is now open for your decision.'],
            ['workflow.escalated', 'mail', 'Approval escalated: {{ reference }}', "{{ process }} {{ reference }} has been overdue at the {{ stage }} stage since {{ due }}, so it has been escalated to you.\n\nSign in to USIMS and open Approvals to decide."],
            ['auth.password_reset', 'mail', 'Reset your USIMS password', "Hello {{ name }},\n\nSomeone asked to reset the password for your USIMS account. To choose a new password, open:\n{{ link }}\n\nThe link works once and expires in {{ minutes }} minutes. If you did not ask for this, ignore this email; your password stays the same."],
            ['account.created', 'mail', 'Your USIMS account', "An account has been created for you.\n\nSign in with {{ email }}."],
        ];
        foreach ($templates as [$code, $channel, $subject, $body]) {
            NotificationTemplate::firstOrCreate(['code' => $code, 'channel' => $channel], ['subject' => $subject, 'body' => $body, 'mandatory' => $code === 'auth.password_reset']);
        }
    }
}
