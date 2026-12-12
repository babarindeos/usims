<?php

namespace Database\Seeders;

use App\Modules\Finance\Models\FeeCategory;
use App\Modules\Finance\Models\FeeItem;
use App\Modules\Finance\Models\PaymentGateway;
use App\Modules\Finance\Services\AdjustmentService;
use App\Modules\Finance\Services\FeeScheduleService;
use App\Modules\Finance\Services\RefundService;
use App\Modules\Institution\Models\Setting;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Workflow\Models\WorkflowDefinition;
use Illuminate\Database\Seeder;

/**
 * Starting fee reference data. Categories, items, gateways, approval chains and templates are all
 * editable from the Bursary and workflow screens; re-running never changes existing rows.
 * Amounts are never seeded: they belong to fee schedules that Bursary drafts and the Bursar approves.
 */
class FinanceSetupSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'ADMISSION' => 'Admission charges', 'TUITION' => 'Tuition and academic charges', 'SERVICES' => 'Student services',
            'ACCOMMODATION' => 'Accommodation', 'PENALTY' => 'Penalties and charges', 'OTHER' => 'Other charges',
        ];
        foreach ($categories as $code => $name) {
            FeeCategory::firstOrCreate(['code' => $code], ['name' => $name]);
        }
        $cat = fn (string $code) => FeeCategory::where('code', $code)->value('id');

        // APPLICATION_FEE and ACCEPTANCE_FEE are used by admissions to raise invoices; LATE_FEE by late charges.
        $items = [
            ['APPLICATION_FEE', 'Application fee', 'ADMISSION'], ['ACCEPTANCE_FEE', 'Acceptance fee', 'ADMISSION'],
            ['TUITION', 'Tuition', 'TUITION'], ['REGISTRATION', 'Registration', 'TUITION'], ['EXAMINATION', 'Examination', 'TUITION'],
            ['LABORATORY', 'Laboratory', 'TUITION'], ['ICT', 'ICT services', 'SERVICES'], ['LIBRARY', 'Library', 'SERVICES'],
            ['MEDICAL', 'Medical services', 'SERVICES'], ['SPORTS', 'Sports', 'SERVICES'], ['ID_CARD', 'Identity card', 'SERVICES'],
            ['HOSTEL', 'Hostel accommodation', 'ACCOMMODATION'], ['LATE_FEE', 'Late payment charge', 'PENALTY'],
        ];
        foreach ($items as [$code, $name, $category]) {
            FeeItem::firstOrCreate(['code' => $code], ['name' => $name, 'fee_category_id' => $cat($category)]);
        }

        // Online gateways stay off until their keys are in the environment and Bursary enables them.
        foreach ([['bank', 'Bank payment (verified by Bursary)', true], ['paystack', 'Paystack', false], ['remita', 'Remita', false]] as [$code, $name, $enabled]) {
            PaymentGateway::firstOrCreate(['code' => $code], ['name' => $name, 'enabled' => $enabled]);
        }

        Setting::firstOrCreate(['key' => 'home_nationality'], ['value' => 'Nigerian']);
        Setting::firstOrCreate(['key' => 'bank_payment_instructions'], ['value' => null]);

        $chains = [
            [FeeScheduleService::PROCESS, 'fee_schedule_default', 'Fee schedule approval', [['approval', 'Bursar approval', 'fees.approve']]],
            [AdjustmentService::PROCESS, 'fee_adjustment_default', 'Waiver and scholarship approval', [['approval', 'Bursar approval', 'adjustments.approve']]],
            [RefundService::PROCESS, 'refund_default', 'Refund approval', [['approval', 'Bursar approval', 'refunds.approve']]],
        ];
        foreach ($chains as [$process, $code, $name, $stages]) {
            if (WorkflowDefinition::where('process', $process)->exists()) {
                continue;
            }
            $definition = WorkflowDefinition::create(['process' => $process, 'code' => $code, 'name' => $name, 'status' => 'active']);
            foreach ($stages as $i => [$stageCode, $stageName, $permission]) {
                $definition->stages()->create(['sequence' => $i + 1, 'code' => $stageCode, 'name' => $stageName, 'permission_code' => $permission, 'due_in_hours' => 72]);
            }
        }

        $templates = [
            ['finance.payment_received', 'in_app', 'Payment received', 'We received {{ amount }} for invoice {{ invoice_no }}. Receipt {{ receipt_no }}.'],
            ['finance.payment_received', 'mail', 'Payment receipt {{ receipt_no }}', "Dear {{ name }},\n\nWe received {{ amount }} for invoice {{ invoice_no }}.\nReceipt number: {{ receipt_no }}\n\nSign in to USIMS to print your receipt."],
            ['finance.bank_payment_rejected', 'in_app', 'Bank payment not verified', 'Your bank payment {{ reference }} could not be verified. {{ remarks }}'],
        ];
        foreach ($templates as [$code, $channel, $subject, $body]) {
            NotificationTemplate::firstOrCreate(['code' => $code, 'channel' => $channel], ['subject' => $subject, 'body' => $body]);
        }
    }
}
