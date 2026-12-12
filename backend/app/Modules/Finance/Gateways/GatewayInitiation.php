<?php

namespace App\Modules\Finance\Gateways;

final class GatewayInitiation
{
    public function __construct(
        public readonly ?string $gatewayReference,
        public readonly ?string $authorizationUrl,
        public readonly array $response,
    ) {}
}
