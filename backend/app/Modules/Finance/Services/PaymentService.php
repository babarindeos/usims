<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Events\BankPaymentRejected;
use App\Modules\Finance\Events\InvoiceSettled;
use App\Modules\Finance\Events\PaymentSucceeded;
use App\Modules\Finance\Gateways\GatewayException;
use App\Modules\Finance\Gateways\GatewayRegistry;
use App\Modules\Finance\Gateways\GatewayVerification;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\PaymentEvent;
use App\Modules\Finance\Models\PaymentTransaction;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\IdentifierService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every payment is a transaction row. Nothing becomes "paid" from a browser redirect: a payment is
 * posted only after a server-to-server verification (gateway) or a Bursary check (bank). Posting is
 * idempotent, so a webhook replayed any number of times posts once.
 */
class PaymentService
{
    public function __construct(
        private GatewayRegistry $gateways,
        private InvoiceService $invoices,
        private LedgerService $ledger,
        private IdentifierService $identifiers,
    ) {}

    /** Starts an online payment and returns the transaction with the gateway's checkout URL. */
    public function initiate(Invoice $invoice, string $gateway, ?float $amount, User $by, string $callbackUrl): PaymentTransaction
    {
        if (! $this->gateways->isOnline($gateway) || ! in_array($gateway, $this->gateways->available(), true)) {
            throw ValidationException::withMessages(['gateway' => 'This payment method is not available.']);
        }
        $amount = $this->checkAmount($invoice, $amount);
        $transaction = $this->newTransaction($invoice, $gateway, $amount, $by);

        try {
            $result = $this->gateways->driver($gateway)->initiate($transaction, $callbackUrl);
        } catch (GatewayException $e) {
            $transaction->update(['status' => 'failed', 'remarks' => $e->getMessage()]);
            $this->event($transaction, 'initiate', null, ['error' => $e->getMessage()], null, 'failed');
            throw ValidationException::withMessages(['gateway' => 'The payment could not be started. Try again shortly, or use another method.']);
        }
        $transaction->update(['gateway_reference' => $result->gatewayReference, 'authorization_url' => $result->authorizationUrl]);
        $this->event($transaction, 'initiate', $result->gatewayReference, $result->response, null, 'started');

        return $transaction;
    }

    /** The payer paid at a bank and uploads the teller; Bursary verifies it against the statement. */
    public function recordBank(Invoice $invoice, float $amount, string $bankReference, string $paidOn, array $evidence, User $by): PaymentTransaction
    {
        if (! in_array('bank', $this->gateways->available(), true) && ! in_array($invoice->purpose, ['application_fee', 'acceptance_fee'], true)) {
            throw ValidationException::withMessages(['gateway' => 'Bank payments are not accepted for this invoice.']);
        }
        $amount = $this->checkAmount($invoice, $amount);
        $clash = PaymentTransaction::where('gateway', 'bank')->where('gateway_reference', $bankReference)->where('status', '!=', 'failed')->exists();
        if ($clash) {
            throw ValidationException::withMessages(['reference' => 'This payment reference has already been used.']);
        }
        $transaction = $this->newTransaction($invoice, 'bank', $amount, $by, [
            'gateway_reference' => $bankReference, 'paid_on' => $paidOn, 'evidence' => $evidence,
        ]);
        $this->event($transaction, 'manual', $bankReference, ['paid_on' => $paidOn, 'amount' => $amount], null, 'recorded');

        return $transaction;
    }

    /** Asks the gateway for the transaction's status and posts it if paid. Safe to call any number of times. */
    public function verify(PaymentTransaction $transaction, string $via = 'requery'): PaymentTransaction
    {
        if (! $this->gateways->isOnline($transaction->gateway)) {
            throw ValidationException::withMessages(['payment' => 'Bank payments are verified by Bursary, not by a gateway query.']);
        }
        if ($transaction->status !== 'pending') {
            return $transaction;
        }
        try {
            $result = $this->gateways->driver($transaction->gateway)->verify($transaction);
        } catch (GatewayException $e) {
            $this->event($transaction, $via, $transaction->gateway_reference, ['error' => $e->getMessage()], null, 'error');

            return $transaction;
        }
        $this->event($transaction, $via, $result->gatewayReference, $result->response, null, $result->status);

        return match ($result->status) {
            GatewayVerification::SUCCESSFUL => $this->settle($transaction, $result->amount ?? (float) $transaction->amount, $result->currency, $result->gatewayReference, $result->response, $via, null),
            GatewayVerification::FAILED => tap($transaction, fn ($t) => $t->update(['status' => 'failed', 'verification_response' => $result->response, 'verified_at' => now(), 'verified_via' => $via])),
            default => $transaction,
        };
    }

    public function reviewBank(PaymentTransaction $transaction, bool $approve, ?string $remarks, User $by): PaymentTransaction
    {
        if ($transaction->gateway !== 'bank' || $transaction->status !== 'pending') {
            throw ValidationException::withMessages(['payment' => 'Only a bank payment awaiting verification can be reviewed.']);
        }
        if (! $approve && blank($remarks)) {
            throw ValidationException::withMessages(['remarks' => 'Say why the payment cannot be verified.']);
        }
        if ($approve && $transaction->initiated_by === $by->id) {
            throw ValidationException::withMessages(['payment' => 'You recorded this payment, so someone else must verify it.']);
        }
        if (! $approve) {
            $transaction->update(['status' => 'failed', 'remarks' => $remarks, 'verified_by' => $by->id, 'verified_at' => now(), 'verified_via' => 'manual']);
            $this->event($transaction, 'manual', $transaction->gateway_reference, ['remarks' => $remarks], null, 'rejected');
            BankPaymentRejected::dispatch($transaction);

            return $transaction;
        }
        $this->event($transaction, 'manual', $transaction->gateway_reference, ['remarks' => $remarks], null, 'verified');

        return $this->settle($transaction, (float) $transaction->amount, 'NGN', $transaction->gateway_reference, ['verified_by' => $by->name, 'remarks' => $remarks], 'manual', $by);
    }

    /** Authenticates a gateway notification and verifies every transaction it names. */
    public function handleWebhook(string $gateway, Request $request): bool
    {
        if (! $this->gateways->isOnline($gateway)) {
            return false;
        }
        $references = $this->gateways->driver($gateway)->webhookReferences($request);
        if ($references === null) {
            PaymentEvent::create(['gateway' => $gateway, 'type' => 'webhook', 'payload' => $this->safePayload($request), 'signature_valid' => false, 'result' => 'rejected']);

            return false;
        }
        foreach ($references as $ref) {
            $transaction = PaymentTransaction::where('gateway', $gateway)->where(fn ($q) => $q->where('reference', $ref)->orWhere('gateway_reference', $ref))->first();
            $this->event($transaction, 'webhook', $ref, $this->safePayload($request), true, $transaction ? 'received' : 'unknown reference', $gateway);
            if ($transaction) {
                $this->verify($transaction, 'webhook');
            }
        }

        return true;
    }

    /** Posts a verified payment once: transaction, invoice, receipt and ledger in one database transaction. */
    private function settle(PaymentTransaction $transaction, float $amount, ?string $currency, ?string $gatewayReference, array $response, string $via, ?User $by): PaymentTransaction
    {
        $settled = false;
        $posted = false;
        $transaction = DB::transaction(function () use ($transaction, $amount, $currency, $gatewayReference, $response, $via, $by, &$settled, &$posted) {
            $tx = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->first();
            if ($tx->status !== 'pending') {
                return $tx; // already posted by another notification
            }
            $remarks = [];
            if ($currency && strtoupper($currency) !== $tx->currency) {
                $remarks[] = "Gateway reported currency {$currency}.";
            }
            if (abs($amount - (float) $tx->amount) > 0.004) {
                $remarks[] = sprintf('Expected %.2f, gateway confirmed %.2f.', $tx->amount, $amount);
            }
            $tx->update([
                'status' => 'successful', 'amount_received' => $amount, 'gateway_reference' => $tx->gateway_reference ?? $gatewayReference,
                'verification_response' => $response, 'paid_at' => $tx->paid_at ?? now(), 'verified_at' => now(), 'verified_via' => $via,
                'verified_by' => $by?->id ?? $tx->verified_by, 'remarks' => $remarks ? implode(' ', $remarks) : $tx->remarks,
                'reconciliation_status' => $remarks ? 'discrepancy' : $tx->reconciliation_status,
            ]);
            $invoice = Invoice::whereKey($tx->invoice_id)->lockForUpdate()->first();
            $settled = $invoice->status !== 'paid' && $this->invoices->applyPayment($invoice, $amount);
            $year = now()->year;
            Receipt::create([
                'receipt_no' => sprintf('RCT-%d-%06d', $year, $this->identifiers->next("receipt:{$year}")),
                'payment_transaction_id' => $tx->id, 'invoice_id' => $invoice->id, 'person_id' => $tx->person_id, 'amount' => $amount, 'issued_at' => now(),
            ]);
            $this->ledger->post($invoice, 'payment', "Payment {$tx->reference} ({$tx->gateway})", 0, $amount, $tx);
            $posted = true;

            return $tx->refresh();
        });

        if ($posted) {
            PaymentSucceeded::dispatch($transaction);
        }
        if ($settled) {
            InvoiceSettled::dispatch($transaction->invoice->fresh(), $transaction);
        }

        return $transaction;
    }

    private function checkAmount(Invoice $invoice, ?float $amount): float
    {
        if (! $invoice->isOpen()) {
            throw ValidationException::withMessages(['invoice' => "This invoice is {$invoice->status}."]);
        }
        $balance = $invoice->balance();
        $minimum = $this->invoices->minimumPayment($invoice);
        $amount = round($amount ?? $balance, 2);
        if ($amount > $balance + 0.004) {
            throw ValidationException::withMessages(['amount' => sprintf('The balance is %s.', number_format($balance, 2))]);
        }
        if ($amount + 0.004 < $minimum) {
            throw ValidationException::withMessages(['amount' => sprintf('The next payment must be at least %s.', number_format($minimum, 2))]);
        }

        return $amount;
    }

    private function newTransaction(Invoice $invoice, string $gateway, float $amount, User $by, array $extra = []): PaymentTransaction
    {
        return DB::transaction(fn () => PaymentTransaction::create($extra + [
            'reference' => sprintf('PAY%d%08d', now()->year, $this->identifiers->next('payment')),
            'invoice_id' => $invoice->id, 'person_id' => $invoice->person_id, 'student_id' => $invoice->student_id,
            'gateway' => $gateway, 'amount' => $amount, 'currency' => $invoice->currency, 'status' => 'pending', 'initiated_by' => $by->id,
        ]));
    }

    private function event(?PaymentTransaction $t, string $type, ?string $reference, array $payload, ?bool $signatureValid, string $result, ?string $gateway = null): void
    {
        PaymentEvent::create([
            'payment_transaction_id' => $t?->id, 'gateway' => $gateway ?? $t->gateway, 'type' => $type, 'reference' => $reference,
            'payload' => $payload, 'signature_valid' => $signatureValid, 'result' => mb_substr($result, 0, 255),
        ]);
    }

    private function safePayload(Request $request): array
    {
        return $request->json()->all() ?: ['raw' => mb_substr($request->getContent(), 0, 4000)];
    }
}
