<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Modules\Payment\Contracts\GatewayCallbackHandler;
use App\Modules\Payment\Gateways\GatewayRegistry;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Provider-to-server callback (IPN). The browser redirect never reaches this controller and never
 * changes a payment. Responses are provider specific and never echo internal detail.
 */
final class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly GatewayCallbackHandler $handler,
        private readonly GatewayRegistry $gateways,
    ) {}

    public function handle(Request $request, string $gateway): JsonResponse|Response
    {
        try {
            $adapter = $this->gateways->resolve($gateway);
        } catch (BusinessException) {
            return response()->json(['message' => 'not found'], 404);
        }

        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all() ?: $request->post();

        $result = null;
        try {
            $result = $this->handler->handle($gateway, $payload);
        } catch (Throwable $e) {
            // Rolled back: tell the provider to retry. Nothing about the failure is exposed.
            Log::channel('payments')->error('Callback processing failed', ['gateway' => $gateway, 'exception' => $e::class]);
        }

        $http = $adapter->callbackResponse($result);

        return $http->body === null
            ? response()->noContent($http->status)
            : response()->json($http->body, $http->status);
    }
}
