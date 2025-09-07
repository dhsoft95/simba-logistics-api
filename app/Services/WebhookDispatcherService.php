<?php

namespace App\Services;


namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class WebhookDispatcherService
{
    private $timeout;
    private $maxRetries;

    public function __construct()
    {
        $this->timeout = config('webhook.timeout', 30);
        $this->maxRetries = config('webhook.max_retries', 3);
    }

    /**
     * Dispatch webhook notification with retry logic
     */
    public function dispatch(string $webhookUrl, array $payload, string $clientCode): array
    {
        $startTime = microtime(true);

        try {
            $response = Http::timeout($this->timeout)
                ->withHeaders([
                    'User-Agent' => 'Simba-Logistics-API/1.0',
                    'Content-Type' => 'application/json',
                    'X-Webhook-Source' => 'simba-logistics',
                    'X-Client-Code' => $clientCode
                ])
                ->post($webhookUrl, $payload);

            $responseTime = round((microtime(true) - $startTime) * 1000); // milliseconds

            $this->logWebhookAttempt(
                $clientCode,
                $webhookUrl,
                $payload,
                $response->status(),
                $response->body(),
                $responseTime,
                true
            );

            return [
                'success' => $response->successful(),
                'status_code' => $response->status(),
                'response_time' => $responseTime,
                'response_body' => $response->body()
            ];

        } catch (\Exception $e) {
            $responseTime = round((microtime(true) - $startTime) * 1000);

            $this->logWebhookAttempt(
                $clientCode,
                $webhookUrl,
                $payload,
                0,
                $e->getMessage(),
                $responseTime,
                false
            );

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'response_time' => $responseTime
            ];
        }
    }

    /**
     * Dispatch webhook with retry logic for failed attempts
     */
    public function dispatchWithRetry(string $webhookUrl, array $payload, string $clientCode): bool
    {
        for ($attempt = 1; $attempt <= $this->maxRetries; $attempt++) {
            $result = $this->dispatch($webhookUrl, $payload, $clientCode);

            if ($result['success']) {
                return true;
            }

            if ($attempt < $this->maxRetries) {
                // Exponential backoff: wait 2^attempt seconds
                sleep(pow(2, $attempt));
            }
        }

        // All retries failed
        Log::error("Webhook failed after {$this->maxRetries} attempts", [
            'client_code' => $clientCode,
            'webhook_url' => $webhookUrl,
            'payload' => $payload
        ]);

        return false;
    }

    /**
     * Log webhook attempt for monitoring and debugging
     */
    private function logWebhookAttempt(
        string $clientCode,
        string $webhookUrl,
        array $payload,
        int $statusCode,
        string $responseBody,
        int $responseTime,
        bool $success
    ): void {
        DB::table('webhook_logs')->insert([
            'client_code' => $clientCode,
            'webhook_url' => $webhookUrl,
            'payload' => json_encode($payload),
            'status_code' => $statusCode,
            'response_body' => substr($responseBody, 0, 1000), // Truncate long responses
            'response_time_ms' => $responseTime,
            'success' => $success,
            'attempted_at' => now()
        ]);

        Log::info('Webhook Dispatch', [
            'client_code' => $clientCode,
            'status_code' => $statusCode,
            'response_time_ms' => $responseTime,
            'success' => $success,
            'waybill_number' => $payload['waybill_number'] ?? null
        ]);
    }
}
