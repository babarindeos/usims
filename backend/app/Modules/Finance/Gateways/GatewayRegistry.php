<?php

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Models\PaymentGateway as GatewaySetting;

/** Online gateways by code. "bank" is not a driver: those payments are verified by Bursary against the statement. */
class GatewayRegistry
{
    public const ONLINE = ['paystack' => PaystackGateway::class, 'remita' => RemitaGateway::class];

    public function driver(string $code): PaymentGateway
    {
        $class = self::ONLINE[$code] ?? throw new GatewayException("Unknown gateway {$code}.");

        return app($class);
    }

    public function isOnline(string $code): bool
    {
        return isset(self::ONLINE[$code]);
    }

    /** Gateways a payer can use now: enabled by Bursary and, for online ones, configured. */
    public function available(): array
    {
        return GatewaySetting::where('enabled', true)->orderBy('id')->get()
            ->filter(fn ($g) => ! $this->isOnline($g->code) || $this->driver($g->code)->isConfigured())
            ->pluck('code')->values()->all();
    }
}
