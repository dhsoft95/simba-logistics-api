<?php
// app/Jobs/SendShipmentWebhook.php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Models\User;
use Carbon\Carbon;

class SendShipmentWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;
    public int $backoff = 300; // 5 minutes between retries

    public function __construct(
        private readonly object $shipment,
        private readonly bool $forceResend = false
    ) {
        $this->onQueue('webhooks');
    }

    public function handle(): void
    {
        // Check if we've already sent this webhook (unless forced)
        if (!$this->forceResend && $this->hasWebhookBeenSent()) {
            Log::info('Webhook already sent, skipping', [
                'waybill' => $this->shipment->waybill,
                'status' => $this->shipment->status_id
            ]);
            return;
        }

        $client = $this->findWebhookClient();

        if (!$client) {
            Log::warning('No webhook client found', [
                'customer_id' => $this->shipment->customer_id,
                'waybill' => $this->shipment->waybill
            ]);
            return;
        }

        $payload = $this->buildWebhookPayload($client);

        $this->deliverWebhook($client, $payload);
    }

    private function hasWebhookBeenSent(): bool
    {
        $cacheKey = "webhook_sent:{$this->shipment->waybill}:{$this->shipment->status_id}";
        return Cache::has($cacheKey);
    }

    private function markWebhookSent(): void
    {
        $cacheKey = "webhook_sent:{$this->shipment->waybill}:{$this->shipment->status_id}";
        Cache::put($cacheKey, true, now()->addDays(7));
    }

    private function findWebhookClient()
    {
        return User::where('customer_id', $this->shipment->customer_id)
            ->whereNotNull('webhook_url')
            ->where('is_active', true)
            ->first();
    }

    private function buildWebhookPayload($client): array
    {
        return [
            'waybill_number' => $this->shipment->waybill,
            'shipment_type' => $this->shipment->shipment_type ?? 'outbound',
            'event_type' => $this->determineEventType($this->shipment->status_id),
            'event_timestamp' => now()->toISOString(),
            'status' => $this->mapStatus($this->shipment->status_id),
            'sla_status' => $this->calculateSLA(),
            'client_code' => $client->client_code,
            'pickup_date' => $this->shipment->shipment_date,
            'pickup_time' => $this->shipment->pickup_time,
            'from_location' => $this->shipment->pickup_address,
            'to_location' => $this->shipment->destination,
            'item_description' => $this->shipment->item_description,
            'quantity' => $this->shipment->quantity ? (int) $this->shipment->quantity : null,
            'weight' => $this->shipment->weight ? (float) $this->shipment->weight : null,
            'receiver_name' => $this->shipment->receiver_name,
            'receiver_phone' => $this->shipment->receiver_phone,
            'delivery_date' => $this->shipment->receiving_date,
            'delivery_time' => $this->shipment->receiving_time,
            'time_scale_hours' => $this->calculateHours(),
            'delivered_by' => $this->shipment->delivered_by,
            'notes' => $this->shipment->remarks,
            'grn' => $this->shipment->grn,
            'shipment_key' => $this->shipment->shipment_key
        ];
    }

    private function deliverWebhook($client, array $payload): void
    {
        try {
            $response = Http::timeout(30)
                ->retry(2, 1000)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'Logistics-Webhook/1.0',
                    'X-Webhook-Signature' => hash_hmac('sha256', json_encode($payload), config('app.key'))
                ])
                ->post($client->webhook_url, $payload);

            if ($response->successful()) {
                $this->markWebhookSent();

                Log::info('Webhook delivered successfully', [
                    'waybill' => $this->shipment->waybill,
                    'client_code' => $client->client_code,
                    'status' => $this->shipment->status_id,
                    'response_status' => $response->status(),
                    'response_time_ms' => $response->handlerStats()['total_time'] ?? null
                ]);

            } else {
                throw new \Exception("HTTP {$response->status()}: {$response->body()}");
            }

        } catch (\Exception $e) {
            Log::error('Webhook delivery failed', [
                'waybill' => $this->shipment->waybill,
                'client_code' => $client->client_code,
                'webhook_url' => $client->webhook_url,
                'error' => $e->getMessage(),
                'attempt' => $this->attempts()
            ]);

            // Re-throw to trigger job retry
            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Webhook job permanently failed', [
            'waybill' => $this->shipment->waybill,
            'customer_id' => $this->shipment->customer_id,
            'status' => $this->shipment->status_id,
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts()
        ]);
    }

    private function determineEventType($status): string
    {
        return match(trim($status ?? '')) {
            'Delivered' => 'delivered',
            'In Transit', 'Out for Delivery' => 'in_transit',
            'In Warehouse' => 'collected',
            'Returned', 'Misrouted' => 'exception',
            'pending' => 'pending',
            default => 'unknown'
        };
    }

    private function mapStatus($status): string
    {
        if (!$status) return 'pending';

        return match(trim($status)) {
            'Delivered' => 'success',
            'Returned', 'Misrouted' => 'failed',
            'In Transit', 'Out for Delivery', 'In Warehouse' => 'in_progress',
            'pending' => 'pending',
            'Unknown' => 'unknown',
            default => 'pending'
        };
    }

    private function calculateSLA(): string
    {
        if (!$this->shipment->shipment_date) return 'pending';

        $slaHours = $this->getSlaHours();
        $pickupDate = Carbon::parse($this->shipment->shipment_date);

        if ($this->shipment->status_id === 'Delivered' && $this->shipment->receiving_date) {
            try {
                $deliveryDate = Carbon::parse($this->shipment->receiving_date);
                return $pickupDate->diffInHours($deliveryDate) <= $slaHours ? 'within_sla' : 'out_of_sla';
            } catch (\Exception $e) {
                return 'unknown';
            }
        }

        $hoursSincePickup = $pickupDate->diffInHours(now());
        return $hoursSincePickup <= $slaHours ? 'within_sla' : 'out_of_sla';
    }

    private function getSlaHours(): int
    {
        return match(strtolower(trim($this->shipment->shipment_type ?? ''))) {
            'intra city' => 24,
            'upcountry' => 72,
            default => 48
        };
    }

    private function calculateHours(): ?float
    {
        if (!$this->shipment->shipment_date || !$this->shipment->receiving_date) {
            return null;
        }

        try {
            return Carbon::parse($this->shipment->shipment_date)
                ->diffInHours(Carbon::parse($this->shipment->receiving_date));
        } catch (\Exception $e) {
            return null;
        }
    }
}
