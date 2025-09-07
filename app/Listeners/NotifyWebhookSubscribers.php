<?php

namespace App\Listeners;

use App\Events\ShipmentStatusUpdated;
use App\Jobs\ProcessWebhookNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class NotifyWebhookSubscribers implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the event.
     */
    public function handle(ShipmentStatusUpdated $event): void
    {
        $eventType = $this->determineEventType($event->newStatus);

        if ($eventType) {
            ProcessWebhookNotification::dispatch($event->shipment, $eventType);
        }
    }

    /**
     * Determine webhook event type from shipment status
     */
    private function determineEventType(string $status): ?string
    {
        $deliveredStatuses = ['Delivered', 'Completed'];
        $collectedStatuses = ['Picked', 'Collected', 'Verified'];

        if (in_array($status, $deliveredStatuses)) {
            return 'delivered';
        }

        if (in_array($status, $collectedStatuses)) {
            return 'collected';
        }

        return null; // Don't send webhook for other status changes
    }
}
