<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Model;

class LogisticsPickup extends Model
{
    protected $connection = 'logistics';
    protected $table = 'pickups';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'status_id',
        'customer_id',
        'pickup_date',
        'pickup_time',
        'from_location',
        'to_location',
        'item_description',
        'quantity',
        'weight'
    ];

    /**
     * Get related shipment
     */
    public function shipment()
    {
        return $this->hasOne(LogisticsShipment::class, 'pickup_id');
    }
}
