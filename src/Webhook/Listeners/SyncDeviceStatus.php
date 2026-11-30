<?php

declare(strict_types=1);

namespace Gowa\Laravel\Webhook\Listeners;

use Gowa\Laravel\Models\GowaWebhookCall;
use Gowa\Laravel\Webhook\Events\GowaWebhookReceived;
use Gowa\Laravel\Webhook\Support\InstanceStatusTracker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;

/**
 * Keeps the instance status in step with GOWA's device events.
 *
 * device.logged_out (unlinked from the phone, or banned) and
 * device.temporary_ban leave the device without a working session, so the
 * instance is closed. device.reachout_timelock only limits new chats and
 * leaves the status alone. The last device event is kept in meta.device_event.
 * Ordering and locking live in InstanceStatusTracker.
 */
class SyncDeviceStatus implements ShouldQueue
{
    public function handle(GowaWebhookReceived $event): void
    {
        if (! $event->event->isDeviceEvent() || $event->instanceId === null) {
            return;
        }

        if (! config('gowa.auto_sync.inbound', true) || ! config('gowa.webhook.auto_sync', true)) {
            return;
        }

        try {
            $this->sync($event);
        } catch (\Throwable $e) {
            GowaWebhookCall::markFailed($event->webhookCallId, $e);

            throw $e;
        }
    }

    private function sync(GowaWebhookReceived $event): void
    {
        $instanceModel = config('gowa.models.instance', \Gowa\Laravel\Models\GowaInstance::class);

        InstanceStatusTracker::recordDeviceEvent(
            $instanceModel,
            (int) $event->instanceId,
            $event->event,
            (array) ($event->raw['payload'] ?? []),
            self::occurredAt($event->raw),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private static function occurredAt(array $raw): Carbon
    {
        $timestamp = $raw['timestamp'] ?? null;

        try {
            return is_string($timestamp) && $timestamp !== '' ? Carbon::parse($timestamp) : now();
        } catch (\Throwable) {
            return now();
        }
    }
}
