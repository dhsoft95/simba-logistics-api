<?php

namespace App\Http\Controllers\API;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\WebhookDispatcherService;
use Illuminate\Http\JsonResponse;
class WebhookController extends Controller
{
    private $webhookDispatcher;

    public function __construct(WebhookDispatcherService $webhookDispatcher)
    {
        $this->webhookDispatcher = $webhookDispatcher;
    }

    /**
     * Configure webhook URL for authenticated client
     */
    public function configureWebhook(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'webhook_url' => 'required|url',
                'events' => 'sometimes|array',
                'events.*' => 'string|in:delivered,collected,failed'
            ]);

            $user = $request->user();

            // Update webhook configuration
            $user->update([
                'webhook_url' => $validated['webhook_url'],
                'webhook_events' => json_encode($validated['events'] ?? ['delivered', 'collected'])
            ]);

            return response()->json([
                'message' => 'Webhook configured successfully',
                'webhook_url' => $validated['webhook_url'],
                'events' => $validated['events'] ?? ['delivered', 'collected']
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Webhook configuration failed',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Test webhook connectivity
     */
    public function testWebhook(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (!$user->webhook_url) {
                return response()->json([
                    'error' => 'No webhook configured',
                    'message' => 'Please configure a webhook URL first'
                ], 400);
            }

            $testPayload = [
                'test' => true,
                'waybill_number' => 'TEST-' . time(),
                'shipment_type' => 'outbound',
                'event_type' => 'delivered',
                'event_timestamp' => now()->toISOString(),
                'status' => 'success',
                'sla_status' => 'within_sla',
                'message' => 'This is a test webhook notification',
                'client_code' => $user->client_code
            ];

            $result = $this->webhookDispatcher->dispatch(
                $user->webhook_url,
                $testPayload,
                $user->client_code
            );

            if ($result['success']) {
                return response()->json([
                    'message' => 'Webhook test successful',
                    'response_status' => $result['status_code'],
                    'response_time_ms' => $result['response_time']
                ]);
            } else {
                return response()->json([
                    'error' => 'Webhook test failed',
                    'details' => $result['error'],
                    'webhook_url' => $user->webhook_url
                ], 400);
            }

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Webhook test error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get webhook configuration and recent delivery logs
     */
    public function getWebhookStatus(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'webhook_configured' => !empty($user->webhook_url),
            'webhook_url' => $user->webhook_url,
            'events' => json_decode($user->webhook_events ?? '["delivered","collected"]', true),
            'last_test' => $user->webhook_last_test,
            'status' => $user->webhook_status ?? 'unknown'
        ]);
    }
}
