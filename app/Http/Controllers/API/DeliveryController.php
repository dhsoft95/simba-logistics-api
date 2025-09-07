<?php
// app/Http/Controllers/API/DeliveryController.php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryController extends Controller
{
    /**
     * GET /api/v1/delivery-report/{waybill_number}
     * Main endpoint for NPS
     */
    public function getDeliveryReport(string $waybillNumber, Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();

        // Direct query to your logistics database
        $shipment = DB::connection('logistics')
            ->table('shipments')
            ->where('waybill', $waybillNumber)
            ->where('customer_id', $user->customer_id)
            ->first();

        if (!$shipment) {
            return response()->json([
                'error' => 'Shipment not found',
                'waybill_number' => $waybillNumber
            ], 404);
        }

        return response()->json([
            'waybill_number' => $shipment->waybill,
            'shipment_type' => 'outbound',
            'event_type' => $this->determineEventType($shipment->status_id),
            'event_timestamp' => now()->toISOString(),
            'status' => $this->mapStatus($shipment->status_id),
            'sla_status' => $this->calculateSLA($shipment),
            'pickup_date' => $shipment->shipment_date, // Using shipment_date as pickup date
            'pickup_time' => $shipment->pickup_time,
            'from_location' => $shipment->pickup_address, // Using pickup_address
            'to_location' => $shipment->destination,
            'item_description' => $shipment->item_description,
            'quantity' => (int) $shipment->quantity,
            'weight' => $shipment->weight ? (float) $shipment->weight : null,
            'receiver_name' => $shipment->receiver_name,
            'delivery_date' => $shipment->receiving_date, // Using receiving_date as delivery date
            'delivery_time' => $shipment->receiving_time, // Added delivery time
            'time_scale_hours' => $this->calculateHours($shipment),
            'notes' => $shipment->remarks, // Using remarks as notes
            'delivered_by' => $shipment->delivered_by, // Added delivered_by info
            'receiver_phone' => $shipment->receiver_phone, // Added receiver contact
            'grn' => $shipment->grn, // Added GRN if needed
            'shipment_key' => $shipment->shipment_key // Added internal reference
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

    private function mapStatus($status)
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

    private function calculateSLA($shipment)
    {
        // Check if we have both pickup and delivery dates
        if (!$shipment->shipment_date || !$shipment->receiving_date) {
            return 'pending';
        }

        try {
            $pickupDate = \Carbon\Carbon::parse($shipment->shipment_date);
            $deliveryDate = \Carbon\Carbon::parse($shipment->receiving_date);
            $hours = $pickupDate->diffInHours($deliveryDate);

            // Assuming 24-hour SLA for standard deliveries
            // You might want to make this configurable based on shipment_type or destination
            return $hours <= 24 ? 'within_sla' : 'out_of_sla';
        } catch (\Exception $e) {
            \Log::warning('SLA calculation failed', [
                'waybill' => $shipment->waybill,
                'pickup_date' => $shipment->shipment_date,
                'delivery_date' => $shipment->receiving_date,
                'error' => $e->getMessage()
            ]);
            return 'unknown';
        }
    }

    private function calculateHours($shipment)
    {
        if (!$shipment->shipment_date || !$shipment->receiving_date) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($shipment->shipment_date)
                ->diffInHours(\Carbon\Carbon::parse($shipment->receiving_date));
        } catch (\Exception $e) {
            \Log::warning('Hours calculation failed', [
                'waybill' => $shipment->waybill,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
}
