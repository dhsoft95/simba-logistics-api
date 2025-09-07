<?php
// app/Console/Commands/CreateTestShipment.php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CreateTestShipment extends Command
{
    protected $signature = 'test:create-shipment {customer_id}';

    protected $description = 'Create test shipment data for webhook testing';

    public function handle()
    {
        $customerId = $this->argument('customer_id');
        $waybill = 'WB-TEST-' . time();

        // Insert test shipment with your actual table structure
        $shipmentId = DB::connection('logistics')->table('shipments')->insertGetId([
            'waybill' => $waybill,
            'customer_id' => $customerId,
            'status_id' => 'Delivered',
            'shipment_date' => now()->subDays(1)->format('Y-m-d'),
            'pickup_time' => '10:30:00',
            'receiving_date' => now()->format('Y-m-d'),
            'receiving_time' => '14:45:00',
            'pickup_address' => 'NPS Headquarters, Dodoma',
            'destination' => 'Branch Office, Dar es Salaam',
            'item_description' => 'IT Equipment - Laptops and Accessories',
            'quantity' => 3,
            'weight' => 7.5,
            'receiver_name' => 'John Mwalimu',
            'receiver_phone' => '+255123456789',
            'delivered_by' => 'Driver001',
            'remarks' => 'Delivered successfully to IT department',
            'grn' => 'GRN-' . time(),
            'shipment_key' => 'SK-' . uniqid(),
            'created_at' => now(),
            'updated_at' => now()
        ]);

        $this->info("Test shipment created!");
        $this->line("Shipment ID: {$shipmentId}");
        $this->line("Waybill: {$waybill}");
        $this->line("Customer ID: {$customerId}");
        $this->line("Status: Pending");

        $this->line('');
        $this->line('Now test:');
        $this->line("1. API: GET /api/v1/delivery-report/{$waybill}");
        $this->line("2. Webhook: php artisan webhooks:send");

        return 0;
    }
}
