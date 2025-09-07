<?php
// app/Models/LogisticsShipment.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogisticsCustomer extends Model
{
    protected $connection = 'logistics'; // Separate database connection
    protected $table = 'shipments';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'waybill_number',
        'customer_id',
        'pickup_id',
        'status_id',
        'shipment_date',
        'delivery_date',
        'from_location',
        'to_location',
        'item_description',
        'quantity',
        'weight',
        'receiver_name',
        'notes'
    ];

    /**
     * Get shipment by waybill for specific customer
     */
    public static function getByWaybillForCustomer($waybillNumber, $customerId)
    {
        return self::where('waybill_number', $waybillNumber)
            ->where('customer_id', $customerId)
            ->first();
    }

    /**
     * Get delivery reports for customer with optional filters
     */
    public static function getDeliveryReportsForCustomer($customerId, $filters = [])
    {
        $query = self::where('customer_id', $customerId);

        // Apply filters
        if (isset($filters['status'])) {
            $query->where('status_id', $filters['status']);
        }

        if (isset($filters['date_from'])) {
            $query->where('shipment_date', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->where('shipment_date', '<=', $filters['date_to']);
        }

        if (isset($filters['event_type'])) {
            $statuses = $filters['event_type'] === 'delivered'
                ? ['Delivered']
                : ['Picked', 'Collected'];
            $query->whereIn('status_id', $statuses);
        }

        return $query->orderBy('shipment_date', 'desc');
    }

    /**
     * Calculate time scale in hours
     */
    public function getTimeScaleHoursAttribute()
    {
        if (!$this->pickup_date || !$this->delivery_date) {
            return null;
        }

        $pickup = \Carbon\Carbon::parse($this->pickup_date);
        $delivery = \Carbon\Carbon::parse($this->delivery_date);

        return $delivery->diffInHours($pickup);
    }

    /**
     * Determine shipment type based on your business logic
     */
    public function getShipmentTypeAttribute()
    {
        // You'll need to implement this based on your business rules
        // This could be based on branch_id, route, or specific field
        return 'outbound'; // Default - implement your logic
    }

    /**
     * Get related pickup information
     */
    public function pickup()
    {
        return $this->belongsTo(LogisticsPickup::class, 'pickup_id');
    }
}
