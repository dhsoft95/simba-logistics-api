<?php


namespace App\Services;

use App\Events\ShipmentStatusUpdated;
use App\Models\LogisticsShipment;
use Illuminate\Support\Facades\Log;

class ShipmentEventService
{
    /**
     * Trigger webhook when shipment status changes
     * Call this from your main logistics system when statuses update
     */
    public static function triggerStatusChange(int $shipmentId, string $newStatus, string $previousStatus = null): void
    {
        try {
            $shipment = LogisticsShipment::find($shipmentId);

            if (!$shipment) {
                Log::warning("Attempted to trigger webhook for non-existent shipment: {$shipmentId}");
                return;
            }

            // Get previous status if not provided
            if (!$previousStatus) {
                $previousStatus = $shipment->status_id;
            }

            // Only trigger if status actually changed
            if ($previousStatus !== $newStatus) {
                event(new ShipmentStatusUpdated($shipment, $previousStatus, $newStatus));

                Log::info('Shipment status change event triggered', [
                    'shipment_id' => $shipmentId,
                    'waybill_number' => $shipment->waybill_number,
                    'customer_id' => $shipment->customer_id,
                    'previous_status' => $previousStatus,
                    'new_status' => $newStatus
                ]);
            }

        } catch (\Exception $e) {
            Log::error('Failed to trigger shipment status change event', [
                'shipment_id' => $shipmentId,
                'new_status' => $newStatus,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Manually trigger webhook for testing
     */
    public static function triggerTestWebhook(string $waybillNumber, string $status): bool
    {
        try {
            $shipment = LogisticsShipment::where('waybill_number', $waybillNumber)->first();

            if (!$shipment) {
                return false;
            }

            event(new ShipmentStatusUpdated($shipment, $shipment->status_id, $status));
            return true;

        } catch (\Exception $e) {
            Log::error('Test webhook failed', [
                'waybill_number' => $waybillNumber,
                'status' => $status,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
}
