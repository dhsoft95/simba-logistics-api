<?php
// app/Console/Commands/SendWebhooks.php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Models\User;
use Carbon\Carbon;

class SendWebhooks extends Command
{
    protected $signature = 'webhooks:send {--minutes=15 : Check updates from last X minutes} {--reset : Reset webhook cache}';
    protected $description = 'Send webhooks for shipment status changes';

    // Statuses that trigger webhooks
    private array $webhookStatuses = [
        'Delivered',
        'In Warehouse',
        'Out for Delivery',
        'Returned',
        'Misrouted',
        'In Transit'
    ];

    public function handle()
    {
        if ($this->option('reset')) {
            return $this->resetWebhookCache();
        }

        $minutes = $this->option('minutes');
        $recentUpdates = $this->getRecentShipmentUpdates($minutes);

        $this->info("Found {$recentUpdates->count()} recently updated shipments");

        $results = $this->processWebhooks($recentUpdates);

        $this->displayResults($results);
        $this->logResults($results, $minutes);
    }

    private function getRecentShipmentUpdates(int $minutes)
    {
        return DB::connection('logistics')
            ->table('shipments')
            ->whereIn('status_id', $this->webhookStatuses)
            ->where('updated_at', '>=', now()->subMinutes($minutes))
            ->whereNotNull('customer_id')
            ->orderBy('updated_at', 'desc')
            ->get();
    }

    private function processWebhooks($shipments): array
    {
        $results = [
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0
        ];

        foreach ($shipments as $shipment) {
            if ($this->hasWebhookBeenSent($shipment)) {
                $results['skipped']++;
                continue;
            }

            if ($this->sendWebhook($shipment)) {
                $this->markWebhookSent($shipment);
                $results['sent']++;
            } else {
                $results['failed']++;
            }
        }

        return $results;
    }

    private function hasWebhookBeenSent($shipment): bool
    {
        $cacheKey = "webhook_sent:{$shipment->waybill}:{$shipment->status_id}";
        return Cache::has($cacheKey);
    }

    private function markWebhookSent($shipment): void
    {
        $cacheKey = "webhook_sent:{$shipment->waybill}:{$shipment->status_id}";
        Cache::put($cacheKey, true, now()->addDays(7));
    }

    private function sendWebhook($shipment): bool
    {
        $client = $this->findWebhookClient($shipment->customer_id);

        if (!$client) {
            $this->warn("No active webhook client found for customer: {$shipment->customer_id}");
            return false;
        }

        $payload = $this->buildWebhookPayload($shipment, $client);

        return $this->deliverWebhook($client, $shipment, $payload);
    }

    private function findWebhookClient($customerId)
    {
        return User::where('customer_id', $customerId)
            ->whereNotNull('webhook_url')
            ->where('is_active', true)
            ->first();
    }

    private function buildWebhookPayload($shipment, $client): array
    {
        return [
            'waybill_number' => $shipment->waybill,
            'shipment_type' => $shipment->shipment_type ?? 'outbound',
            'event_type' => $this->determineEventType($shipment->status_id),
            'event_timestamp' => now()->toISOString(),
            'status' => $this->mapStatus($shipment->status_id),
            'sla_status' => $this->calculateSLA($shipment),
            'client_code' => $client->client_code,
            'pickup_date' => $shipment->shipment_date,
            'pickup_time' => $shipment->pickup_time,
            'from_location' => $shipment->pickup_address,
            'to_location' => $shipment->destination,
            'item_description' => $shipment->item_description,
            'quantity' => $shipment->quantity ? (int) $shipment->quantity : null,
            'weight' => $shipment->weight ? (float) $shipment->weight : null,
            'receiver_name' => $shipment->receiver_name,
            'receiver_phone' => $shipment->receiver_phone,
            'delivery_date' => $shipment->receiving_date,
            'delivery_time' => $shipment->receiving_time,
            'time_scale_hours' => $this->calculateHours($shipment),
            'delivered_by' => $shipment->delivered_by,
            'notes' => $shipment->remarks,
            'grn' => $shipment->grn,
            'shipment_key' => $shipment->shipment_key
        ];
    }

    private function deliverWebhook($client, $shipment, array $payload): bool
    {
        try {
            $response = Http::timeout(30)
                ->retry(3, 1000)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'Logistics-Webhook/1.0'
                ])
                ->post($client->webhook_url, $payload);

            if ($response->successful()) {
                $this->line("✓ Webhook sent to {$client->client_code} for {$shipment->waybill} (Status: {$shipment->status_id})");

                Log::info('Webhook sent successfully', [
                    'waybill' => $shipment->waybill,
                    'client_code' => $client->client_code,
                    'status' => $shipment->status_id,
                    'webhook_url' => $client->webhook_url,
                    'response_status' => $response->status()
                ]);

                return true;
            } else {
                throw new \Exception("HTTP {$response->status()}: {$response->body()}");
            }

        } catch (\Exception $e) {
            $this->error("✗ Webhook failed for {$client->client_code}: " . $e->getMessage());

            Log::error('Webhook delivery failed', [
                'waybill' => $shipment->waybill,
                'client_code' => $client->client_code,
                'webhook_url' => $client->webhook_url,
                'error' => $e->getMessage(),
                'payload' => $payload
            ]);

            return false;
        }
    }

    private function displayResults(array $results): void
    {
        $this->info("Webhook Summary: {$results['sent']} sent, {$results['failed']} failed, {$results['skipped']} skipped");
    }

    private function logResults(array $results, int $minutes): void
    {
        Log::info('Webhook batch completed', [
            'minutes_checked' => $minutes,
            'webhooks_sent' => $results['sent'],
            'webhooks_failed' => $results['failed'],
            'webhooks_skipped' => $results['skipped']
        ]);
    }

    private function resetWebhookCache(): int
    {
        $this->warn('Clearing webhook cache...');

        try {
            // Simple approach: just flush the entire cache
            Cache::flush();
            $this->info("Webhook cache cleared successfully");
            return 0;
        } catch (\Exception $e) {
            $this->error("Failed to clear cache: " . $e->getMessage());
            return 1;
        }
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

    private function calculateSLA($shipment): string
    {
        if (!$shipment->shipment_date) return 'pending';

        $slaHours = $this->getSlaHours($shipment);
        $pickupDate = Carbon::parse($shipment->shipment_date);

        if ($shipment->status_id === 'Delivered' && $shipment->receiving_date) {
            try {
                $deliveryDate = Carbon::parse($shipment->receiving_date);
                return $pickupDate->diffInHours($deliveryDate) <= $slaHours ? 'within_sla' : 'out_of_sla';
            } catch (\Exception $e) {
                Log::warning('SLA calculation failed', [
                    'waybill' => $shipment->waybill,
                    'error' => $e->getMessage()
                ]);
                return 'unknown';
            }
        }

        $hoursSincePickup = $pickupDate->diffInHours(now());
        return $hoursSincePickup <= $slaHours ? 'within_sla' : 'out_of_sla';
    }

    private function getSlaHours($shipment): int
    {
        return match(strtolower(trim($shipment->shipment_type ?? ''))) {
            'intra city' => 24,
            'upcountry' => 72,
            default => 48
        };
    }

    private function calculateHours($shipment): ?float
    {
        if (!$shipment->shipment_date || !$shipment->receiving_date) {
            return null;
        }

        try {
            return Carbon::parse($shipment->shipment_date)
                ->diffInHours(Carbon::parse($shipment->receiving_date));
        } catch (\Exception $e) {
            Log::warning('Hours calculation failed', [
                'waybill' => $shipment->waybill,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
}
