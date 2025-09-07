<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class DataMapperService
{
    private $slaCalculator;

    public function __construct(SLACalculatorService $slaCalculator)
    {
        $this->slaCalculator = $slaCalculator;
    }

    /**
     * Map shipment data to API response format
     */
    public function mapShipmentToApiResponse($shipment): array
    {
        return [
            'waybill_number' => $shipment->waybill_number,
            'shipment_type' => $this->determineShipmentType($shipment),
            'event_type' => $this->mapEventType($shipment->status_id),
            'event_timestamp' => $this->formatTimestamp($shipment->updated_at),
            'status' => $this->mapStatus($shipment->status_id),
            'sla_status' => $this->slaCalculator->calculateSLAStatus($shipment),
            'pickup_date' => $shipment->pickup_date ? Carbon::parse($shipment->pickup_date)->toDateString() : null,
            'pickup_time' => $shipment->pickup_time,
            'from_location' => $shipment->from_location,
            'to_location' => $shipment->to_location,
            'item_description' => $shipment->item_description,
            'quantity' => $shipment->quantity,
            'weight' => $shipment->weight,
            'receiver_name' => $shipment->receiver_name,
            'delivery_date' => $shipment->delivery_date ? Carbon::parse($shipment->delivery_date)->toDateString() : null,
            'time_scale_hours' => $this->slaCalculator->calculateTimeScale($shipment),
            'notes' => $shipment->notes
        ];
    }

    /**
     * Determine shipment type based on business logic
     */
    private function determineShipmentType($shipment): string
    {
        // Implement based on your business rules
        // Could be based on route, branch, or specific field
        return 'outbound'; // Default implementation
    }

    /**
     * Map your internal status to API event type
     */
    private function mapEventType($status): string
    {
        $deliveredStatuses = ['Delivered', 'Completed'];
        $collectedStatuses = ['Picked', 'Collected', 'Verified'];

        if (in_array($status, $deliveredStatuses)) {
            return 'delivered';
        }

        if (in_array($status, $collectedStatuses)) {
            return 'collected';
        }

        return 'collected'; // Default for active statuses
    }

    /**
     * Map your internal status to API status
     */
    private function mapStatus($status): string
    {
        $successStatuses = ['Delivered', 'Completed'];
        $pendingStatuses = ['In Transit', 'Out For Delivery', 'Picked', 'Verified'];
        $failedStatuses = ['Failed', 'Returned', 'Cancelled'];

        if (in_array($status, $successStatuses)) {
            return 'success';
        }

        if (in_array($status, $failedStatuses)) {
            return 'failed';
        }

        return 'pending';
    }

    /**
     * Format timestamp to UTC ISO format as required by NPS
     */
    private function formatTimestamp($timestamp): ?string
    {
        if (!$timestamp) {
            return null;
        }

        return Carbon::parse($timestamp)->utc()->toISOString();
    }
}
