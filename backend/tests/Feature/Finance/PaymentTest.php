<?php

namespace Tests\Feature\Finance;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\PaymentGateway;
use App\Modules\Finance\Models\PaymentTransaction;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Models\Refund;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class PaymentTest extends FinanceTestCase
{
    private const SECRET = 'sk_test_only_for_phpunit';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.paystack.secret_key' => self::SECRET, 'services.paystack.base_url' => 'https://api.paystack.test',
            'services.remita.merchant_id' => 'M1', 'services.remita.service_type_id' => 'S1', 'services.remita.api_key' => 'K1', 'services.remita.base_url' => 'https://remita.test']);
    }

    public function test_unconfigured_gateway_cannot_be_enabled_or_used(): void
    {
        config(['services.paystack.secret_key' => null]);
        $this->actingAs($this->bursar)->patchJson('/api/v1/payment-gateways/paystack', ['enabled' => true])->assertUnprocessable();
        $this->actingAs($this->officer)->patchJson('/api/v1/payment-gateways/paystack', ['enabled' => true])->assertForbidden();
        $student = $this->student();
        $id = $this->invoiceFor($student, $this->approvedSchedule());
        $this->actingAs($this->userOf($student))->postJson("/api/v1/my/invoices/{$id}/pay", ['gateway' => 'paystack'])->assertUnprocessable();
        $this->getJson("/api/v1/my/invoices/{$id}")->assertJsonPath('data.gateways', [['code' => 'bank', 'name' => 'Bank payment (verified by Bursary)', 'online' => false]]);
    }

    public function test_paystack_payment_posts_once_however_often_it_is_confirmed(): void
    {
        $this->actingAs($this->bursar)->patchJson('/api/v1/payment-gateways/paystack', ['enabled' => true])->assertOk();
        $student = $this->student();
        $id = $this->invoiceFor($student, $this->approvedSchedule());
        Http::fake([
            'api.paystack.test/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.test/abc', 'reference' => 'X']]),
            'api.paystack.test/transaction/verify/*' => Http::sequence()
                ->push(['status' => true, 'data' => ['status' => 'abandoned']])
                ->whenEmpty(Http::response(['status' => true, 'data' => ['status' => 'success', 'amount' => 4500000, 'currency' => 'NGN', 'id' => 987654, 'paid_at' => now()->toIso8601String()]])),
        ]);

        $pay = $this->actingAs($this->userOf($student))->postJson("/api/v1/my/invoices/{$id}/pay", ['gateway' => 'paystack'])->assertCreated()
            ->assertJsonPath('data.authorization_url', 'https://checkout.paystack.test/abc')->json('data');
        $reference = $pay['reference'];
        Http::assertSent(fn ($r) => str_contains($r->url(), 'initialize') && $r['amount'] === 4500000 && $r['reference'] === $reference);

        // Returning from checkout before paying leaves it pending.
        $this->postJson("/api/v1/my/payments/{$reference}/confirm")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame('unpaid', Invoice::where('uuid', $id)->value('status'));

        // A forged webhook is rejected without a requery.
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $reference]]);
        $this->call('POST', '/api/v1/payments/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => 'forged'], $body)->assertStatus(401);
        $this->assertSame('pending', PaymentTransaction::where('reference', $reference)->value('status'));

        // A signed webhook, replayed three times, plus the browser confirmation: one receipt, one ledger credit.
        $signature = hash_hmac('sha512', $body, self::SECRET);
        foreach (range(1, 3) as $_) {
            $this->call('POST', '/api/v1/payments/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature], $body)->assertOk();
        }
        $this->postJson("/api/v1/my/payments/{$reference}/confirm")->assertOk()->assertJsonPath('data.status', 'successful');

        $tx = PaymentTransaction::where('reference', $reference)->first();
        $this->assertSame(1, Receipt::where('payment_transaction_id', $tx->id)->count());
        $this->assertSame(1, LedgerEntry::where('payment_transaction_id', $tx->id)->where('entry_type', 'payment')->count());
        $this->assertSame('paid', Invoice::where('uuid', $id)->value('status'));
        $this->assertSame('webhook', $tx->verified_via);
        $this->assertSame(1, UserNotification::where('user_id', $this->userOf($student)->id)->where('template_code', 'finance.payment_received')->count());

        $receipt = $tx->receipt->uuid;
        $this->getJson("/api/v1/receipts/{$receipt}")->assertOk()->assertJsonPath('data.amount', 45000)->assertJsonPath('data.payment.reference', $reference);
        $this->actingAs($this->userOf($this->student()))->getJson("/api/v1/receipts/{$receipt}")->assertNotFound();
        $this->getJson('/api/v1/my/finance')->assertOk();
    }

    public function test_remita_notification_is_requeried_before_posting(): void
    {
        PaymentGateway::where('code', 'remita')->update(['enabled' => true]);
        $student = $this->student();
        $id = $this->invoiceFor($student, $this->approvedSchedule());
        Http::fake([
            'remita.test/*/paymentinit' => Http::response('jsonp ({"statuscode":"025","RRR":"280007021192","status":"Payment Reference generated"})'),
            'remita.test/*status.reg' => Http::sequence()->push(['status' => '021', 'message' => 'Pending'])->push(['status' => '00', 'amount' => 45000, 'RRR' => '280007021192']),
        ]);
        $this->actingAs($this->userOf($student))->postJson("/api/v1/my/invoices/{$id}/pay", ['gateway' => 'remita'])->assertCreated()
            ->assertJsonPath('data.gateway_reference', '280007021192');

        $this->postJson('/api/v1/payments/webhooks/remita', [['rrr' => '280007021192']])->assertOk();
        $this->assertSame('pending', PaymentTransaction::where('gateway_reference', '280007021192')->value('status'), 'gateway still says pending');
        $this->postJson('/api/v1/payments/webhooks/remita', [['rrr' => '280007021192']])->assertOk();
        $this->assertSame('successful', PaymentTransaction::where('gateway_reference', '280007021192')->value('status'));
        $this->assertSame('paid', Invoice::where('uuid', $id)->value('status'));
    }

    public function test_bank_payment_is_verified_by_someone_else(): void
    {
        $student = $this->student();
        $id = $this->invoiceFor($student, $this->approvedSchedule());
        $teller = fn ($ref) => ['amount' => 45000, 'reference' => $ref, 'paid_on' => now()->toDateString(), 'file' => UploadedFile::fake()->create('teller.pdf', 40, 'application/pdf')];
        $this->actingAs($this->userOf($student))->postJson("/api/v1/my/invoices/{$id}/bank-payments", $teller('FBN-7781'))->assertOk();
        $this->postJson("/api/v1/my/invoices/{$id}/bank-payments", $teller('FBN-7781'))->assertUnprocessable()->assertJsonValidationErrors('reference');
        $tx = PaymentTransaction::where('gateway_reference', 'FBN-7781')->first();
        $this->assertSame('unpaid', Invoice::where('uuid', $id)->value('status'));

        // Students cannot reach staff payment endpoints.
        $this->postJson("/api/v1/payments/{$tx->uuid}/review", ['approve' => true])->assertForbidden();
        $this->actingAs($this->officer)->getJson("/api/v1/payments/{$tx->uuid}/evidence")->assertOk();
        $this->postJson("/api/v1/payments/{$tx->uuid}/review", ['approve' => false])->assertUnprocessable()->assertJsonValidationErrors('remarks');
        $this->postJson("/api/v1/payments/{$tx->uuid}/review", ['approve' => true, 'remarks' => 'Seen on statement 12/11'])->assertOk()
            ->assertJsonPath('data.status', 'successful');
        $this->postJson("/api/v1/payments/{$tx->uuid}/review", ['approve' => true])->assertUnprocessable();
        $this->assertSame('paid', Invoice::where('uuid', $id)->value('status'));
        $this->assertNotNull($tx->fresh()->receipt);
    }

    public function test_officer_cannot_verify_a_payment_they_recorded(): void
    {
        $student = $this->student();
        $invoice = Invoice::where('uuid', $this->invoiceFor($student, $this->approvedSchedule()))->first();
        $tx = app(PaymentService::class)->recordBank($invoice, 45000, 'UBA-1', now()->toDateString(), [], $this->officer);
        $this->actingAs($this->officer)->postJson("/api/v1/payments/{$tx->uuid}/review", ['approve' => true])->assertUnprocessable();
    }

    public function test_refund_needs_approval_then_reverses_the_payment(): void
    {
        $student = $this->student();
        $id = $this->invoiceFor($student, $this->approvedSchedule());
        $invoice = Invoice::where('uuid', $id)->first();
        $tx = app(PaymentService::class)->recordBank($invoice, 45000, 'GTB-1', now()->toDateString(), [], $this->userOf($student));
        $this->actingAs($this->officer)->postJson("/api/v1/payments/{$tx->uuid}/review", ['approve' => true])->assertOk();

        $this->postJson("/api/v1/payments/{$tx->uuid}/refunds", ['amount' => 50000, 'reason' => 'Too much'])->assertUnprocessable();
        $this->postJson("/api/v1/payments/{$tx->uuid}/refunds", ['amount' => 5000, 'reason' => 'ICT fee charged in error'])->assertOk();
        $refund = Refund::first();
        $this->postJson("/api/v1/refunds/{$refund->uuid}/process", ['reference' => 'TRF-1'])->assertUnprocessable();

        $workflow = WorkflowInstance::where('subject_type', $refund->getMorphClass())->where('subject_id', $refund->id)->value('uuid');
        $this->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertForbidden();
        $this->actingAs($this->bursar)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertOk();
        $this->actingAs($this->officer)->postJson("/api/v1/refunds/{$refund->uuid}/process", ['reference' => 'TRF-1'])->assertOk();

        $tx->refresh();
        $this->assertSame('partially_refunded', $tx->status);
        $this->assertSame(5000.0, (float) $tx->refunded_amount);
        $this->assertSame('part_paid', $invoice->fresh()->status);
        $statement = $this->getJson("/api/v1/students/{$student->uuid}/statement")->assertOk()->json('data');
        $this->assertSame(5000.0, (float) end($statement['entries'])['balance']);
    }

    public function test_reconciliation_flags_mismatches_and_unknown_references(): void
    {
        $student = $this->student();
        $invoice = Invoice::where('uuid', $this->invoiceFor($student, $this->approvedSchedule()))->first();
        $tx = app(PaymentService::class)->recordBank($invoice, 45000, 'ZEN-1', now()->toDateString(), [], $this->userOf($student));
        $this->actingAs($this->officer)->postJson("/api/v1/payments/{$tx->uuid}/review", ['approve' => true])->assertOk();

        $csv = "Reference,Amount,Date\nZEN-1,\"45,000.00\",2026-11-20\nZEN-2,1000,2026-11-20\n";
        $file = UploadedFile::fake()->createWithContent('statement.csv', $csv);
        $run = $this->postJson('/api/v1/reconciliation', ['gateway' => 'bank', 'file' => $file])->assertCreated()->json('data');
        $this->assertSame(1, $run['matched']);
        $detail = $this->getJson("/api/v1/reconciliation/{$run['id']}")->assertOk()->json('data.lines');
        $this->assertEqualsCanonicalizing(['matched', 'not_found'], array_column($detail, 'outcome'));
        $this->assertSame('matched', $tx->fresh()->reconciliation_status);

        $dash = $this->getJson('/api/v1/finance/dashboard')->assertOk()->json('data');
        $this->assertSame(45000.0, (float) $dash['collections']['amount']);
        $this->actingAs($this->userOf($student))->getJson('/api/v1/finance/dashboard')->assertForbidden();
    }
}
