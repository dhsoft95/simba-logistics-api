<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogisticsShipment extends Model
{
    protected $connection = 'logistics';
    protected $table = 'customers';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'name',
        'code',
        'contact_email',
        'sla_threshold_hours'
    ];

    /**
     * Get all shipments for this customer
     */
    public function shipments()
    {
        return $this->hasMany(LogisticsShipment::class, 'customer_id');
    }

    /**
     * Get SLA threshold in hours
     */
    public function getSlaThresholdAttribute()
    {
        return $this->sla_threshold_hours ?? 24; // Default 24 hours
    }
}
