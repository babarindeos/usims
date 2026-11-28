<?php

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Remita: an RRR (Remita Retrieval Reference) is generated per payment; the payer pays it online or
 * at a bank. Notifications are not signed, so each one is confirmed with the status API before use.
 * Check the endpoint paths against the merchant's current Remita documentation before going live.
 */
class RemitaGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'remita';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.remita.merchant_id')) && filled(config('services.remita.service_type_id')) && filled(config('services.remita.api_key'));
    }

    public function initiate(PaymentTransaction $transaction, string $callbackUrl): GatewayInitiation
    {
        $this->ensureConfigured();
        [$merchant, $service, $key] = $this->credentials();
        $amount = number_format((float) $transaction->amount, 2, '.', '');
        $hash = hash('sha512', $merchant.$service.$transaction->reference.$amount.$key);
        $person = $transaction->person;

        $response = Http::baseUrl($this->base())->timeout(20)
            ->withHeaders(['Authorization' => "remitaConsumerKey={$merchant},remitaConsumerToken={$hash}"])
            ->post('/remita/exapp/api/v1/send/api/echannelsvc/merchant/api/paymentinit', [
                'serviceTypeId' => $service, 'amount' => $amount, 'orderId' => $transaction->reference,
                'payerName' => $person->fullName(), 'payerEmail' => $person->email, 'payerPhone' => $person->phone,
                'description' => $transaction->invoice->description,
            ]);
        $body = $this->decode($response->body());
        $rrr = $body['RRR'] ?? null;
        if (! $response->successful() || ! $rrr) {
            throw new GatewayException('Remita did not issue an RRR: '.($body['status'] ?? $body['statuscode'] ?? 'HTTP '.$response->status()));
        }
        $payHash = hash('sha512', $merchant.$rrr.$key);
        $url = $this->base().'/remita/ecomm/finalize.reg?'.http_build_query(['merchantId' => $merchant, 'hash' => $payHash, 'rrr' => $rrr, 'responseurl' => $callbackUrl]);

        return new GatewayInitiation((string) $rrr, $url, $body);
    }

    public function verify(PaymentTransaction $transaction): GatewayVerification
    {
        $this->ensureConfigured();
        if (! $transaction->gateway_reference) {
            return new GatewayVerification(GatewayVerification::PENDING, null, null, null, null, ['detail' => 'No RRR yet']);
        }
        [$merchant, , $key] = $this->credentials();
        $rrr = $transaction->gateway_reference;
        $hash = hash('sha512', $rrr.$key.$merchant);
        $response = Http::baseUrl($this->base())->timeout(20)->acceptJson()
            ->get("/remita/exapp/api/v1/send/api/echannelsvc/{$merchant}/{$rrr}/{$hash}/status.reg");
        $body = $this->decode($response->body());
        $status = match ((string) ($body['status'] ?? '')) {
            '00', '01' => GatewayVerification::SUCCESSFUL,
            '021', '025', '' => GatewayVerification::PENDING, // pending or not yet paid
            default => GatewayVerification::FAILED,
        };

        return new GatewayVerification($status, isset($body['amount']) ? (float) $body['amount'] : null, 'NGN', (string) $rrr, $body['paymentDate'] ?? $body['transactiontime'] ?? null, $body);
    }

    public function webhookReferences(Request $request): ?array
    {
        $rows = $request->json()->all();
        $rows = array_is_list($rows) ? $rows : [$rows];
        $refs = array_values(array_filter(array_map(fn ($r) => is_array($r) ? ($r['rrr'] ?? $r['RRR'] ?? null) : null, $rows)));

        return $refs ?: null;
    }

    private function decode(string $body): array
    {
        // Some Remita endpoints answer as JSONP: jsonp ({...})
        $body = trim($body);
        if (preg_match('/^\w+\s*\((.*)\)\s*;?$/s', $body, $m)) {
            $body = $m[1];
        }

        return json_decode($body, true) ?? [];
    }

    private function base(): string
    {
        return rtrim(config('services.remita.base_url'), '/');
    }

    private function credentials(): array
    {
        return [config('services.remita.merchant_id'), config('services.remita.service_type_id'), config('services.remita.api_key')];
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new GatewayException('Remita is not configured.');
        }
    }
}
