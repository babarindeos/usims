<?php

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Models\PaymentTransaction;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Paystack: initialize returns a checkout URL; verify by reference; webhooks signed with HMAC-SHA512 of the body. */
class PaystackGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'paystack';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.paystack.secret_key'));
    }

    public function initiate(PaymentTransaction $transaction, string $callbackUrl): GatewayInitiation
    {
        $person = $transaction->person;
        $response = $this->client()->post('/transaction/initialize', [
            'email' => $person->email,
            'amount' => (int) round((float) $transaction->amount * 100), // kobo
            'currency' => $transaction->currency,
            'reference' => $transaction->reference,
            'callback_url' => $callbackUrl,
            'metadata' => ['invoice_no' => $transaction->invoice->invoice_no, 'person_no' => $person->person_no],
        ]);
        $body = $response->json() ?? [];
        if (! $response->successful() || ! ($body['status'] ?? false)) {
            throw new GatewayException('Paystack did not accept the payment: '.($body['message'] ?? 'HTTP '.$response->status()));
        }

        return new GatewayInitiation($body['data']['reference'] ?? $transaction->reference, $body['data']['authorization_url'] ?? null, $body);
    }

    public function verify(PaymentTransaction $transaction): GatewayVerification
    {
        $response = $this->client()->get('/transaction/verify/'.rawurlencode($transaction->reference));
        $body = $response->json() ?? [];
        if (! $response->successful() || ! ($body['status'] ?? false)) {
            // Paystack answers 400 with "Transaction reference not found" until the payer starts paying.
            return new GatewayVerification(GatewayVerification::PENDING, null, null, null, null, $body ?: ['http_status' => $response->status()]);
        }
        $data = $body['data'] ?? [];
        $status = match ($data['status'] ?? null) {
            'success' => GatewayVerification::SUCCESSFUL,
            'failed', 'reversed' => GatewayVerification::FAILED,
            default => GatewayVerification::PENDING, // abandoned, ongoing, pending, queued
        };

        return new GatewayVerification(
            $status, isset($data['amount']) ? $data['amount'] / 100 : null, $data['currency'] ?? null,
            isset($data['id']) ? (string) $data['id'] : null, $data['paid_at'] ?? null, $body,
        );
    }

    public function webhookReferences(Request $request): ?array
    {
        $secret = config('services.paystack.secret_key');
        $signature = (string) $request->header('x-paystack-signature');
        if (! $secret || $signature === '' || ! hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature)) {
            return null;
        }
        $reference = $request->input('data.reference');

        return $reference ? [(string) $reference] : [];
    }

    private function client(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new GatewayException('Paystack is not configured.');
        }

        return Http::baseUrl(config('services.paystack.base_url'))->withToken(config('services.paystack.secret_key'))
            ->acceptJson()->timeout(20)->retry(2, 500, throw: false);
    }
}
