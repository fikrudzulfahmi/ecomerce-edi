<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\WebhookRejectedException;
use App\Services\Payment\KomerceWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class KomerceWebhookController
{
    public function __construct(private readonly KomerceWebhookService $webhooks) {}

    public function __invoke(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $payload = json_decode($rawBody, true);
        $payload = is_array($payload) ? $payload : $request->all();
        $signature = (string) $request->header('X-Callback-Api-Key', '');

        try {
            $this->webhooks->handle($rawBody, $payload, $signature);
        } catch (WebhookRejectedException $e) {
            Log::warning('Webhook Komerce ditolak', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        } catch (Throwable $e) {
            Log::error('Webhook Komerce gagal diproses', [
                'error' => $e->getMessage(),
                'payload' => $payload,
            ]);

            // 500 membuat Komerce mengirim ulang callback.
            return response()->json(['message' => 'Failed to process.'], 500);
        }

        return response()->json(['message' => 'OK']);
    }
}
