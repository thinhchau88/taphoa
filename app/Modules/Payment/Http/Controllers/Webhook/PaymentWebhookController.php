<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Modules\Payment\Contracts\GatewayCallbackHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly GatewayCallbackHandler $handler,
    ) {}

    public function handle(Request $request, string $gateway): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->all();
        $signature = (string) ($payload['signature'] ?? $payload['mac'] ?? $request->header('X-Signature', ''));

        $result = $this->handler->handle($gateway, $payload, $signature);

        return response()->json([
            'status' => $result->status->value,
            'acknowledged' => $result->acknowledged,
            'message' => $result->message,
        ], $result->acknowledged ? 200 : 400);
    }
}
