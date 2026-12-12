<?php

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Models\PaymentTransaction;
use Illuminate\Http\Request;

/** What every payment gateway driver provides. Drivers never mark anything paid; PaymentService does, after verifying. */
interface PaymentGateway
{
    public function code(): string;

    /** True when the merchant credentials are present in the environment. */
    public function isConfigured(): bool;

    /** Registers the payment with the gateway and returns where the payer completes it. */
    public function initiate(PaymentTransaction $transaction, string $callbackUrl): GatewayInitiation;

    /** Server-to-server status check; the only basis for marking a payment successful. */
    public function verify(PaymentTransaction $transaction): GatewayVerification;

    /**
     * Authenticates a webhook and returns the references it reports. An unauthenticated or
     * malformed request returns null; a valid one is still confirmed with verify().
     *
     * @return list<string>|null our references or gateway references named by the notification
     */
    public function webhookReferences(Request $request): ?array;
}
