<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Gateway notifications. Unauthenticated ones are logged and refused; valid ones are re-verified with the gateway. */
class WebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, PaymentService $payments): JsonResponse
    {
        return $payments->handleWebhook($gateway, $request)
            ? response()->json(['status' => 'ok'])
            : response()->json(['title' => 'Webhook rejected', 'status' => 401], 401);
    }
}
