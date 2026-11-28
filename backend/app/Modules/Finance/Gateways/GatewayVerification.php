<?php

namespace App\Modules\Finance\Gateways;

final class GatewayVerification
{
    public const SUCCESSFUL = 'successful';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    public function __construct(
        public readonly string $status,
        public readonly ?float $amount,
        public readonly ?string $currency,
        public readonly ?string $gatewayReference,
        public readonly ?string $paidAt,
        public readonly array $response,
    ) {}
}
