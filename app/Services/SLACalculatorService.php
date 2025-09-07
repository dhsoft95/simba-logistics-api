<?php
namespace App\Services;

use Carbon\Carbon;
use App\Models\LogisticsCustomer;

class SLACalculatorService
{
    /**
     * Calculate SLA status for a shipment
     */
    public function calculateSLAStatus($shipment): string
    {
        if (!$shipment->pickup_date || !$shipment->delivery_date) {
            return 'pending';
        }

        $pickupTime = Carbon::parse($shipment->pickup_date);
        $deliveryTime = Carbon::parse($shipment->delivery_date);
        $actualHours = $deliveryTime->diffInHours($pickupTime);

        // Get customer-specific SLA threshold
        $slaThreshold = $this->getSLAThreshold($shipment->customer_id);

        return $actualHours <= $slaThreshold ? 'within_sla' : 'out_of_sla';
    }

    /**
     * Get SLA threshold for customer
     */
    private function getSLAThreshold($customerId): int
    {
        $customer = LogisticsCustomer::find($customerId);

        // Default SLA thresholds by customer type or service level
        $defaultThresholds = [
            'express' => 4,   // 4 hours
            'standard' => 24, // 24 hours
            'economy' => 72,  // 72 hours
        ];

        return $customer->sla_threshold_hours ?? $defaultThresholds['standard'];
    }

    /**
     * Calculate total time scale in hours
     */
    public function calculateTimeScale($shipment): ?float
    {
        if (!$shipment->pickup_date || !$shipment->delivery_date) {
            return null;
        }

        $pickup = Carbon::parse($shipment->pickup_date);
        $delivery = Carbon::parse($shipment->delivery_date);

        return $delivery->diffInHours($pickup, true); // true for absolute value
    }
}
