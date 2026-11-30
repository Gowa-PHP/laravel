<?php

declare(strict_types=1);

namespace Gowa\Laravel\Webhook\Listeners;

use Gowa\Laravel\Enums\GowaInstanceStatus;
use Gowa\Laravel\Models\GowaWebhookCall;
use Gowa\Laravel\Webhook\Events\GowaWebhookReceived;
use Gowa\Sdk\Webhook\Event;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;

/**
 * Keeps the instance status in step with GOWA's device events.
 *
 * device.logged_out (unlinked from the phone, or banned) and
 * device.temporary_ban leave the device without a working session, so the
 * instance is closed. device.reachout_timelock only limits new chats and
 * leaves the status alone. The last device event is kept in meta.device_event.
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

        /** @var \Gowa\Laravel\Models\GowaInstance|null $instance */
        $instance = $instanceModel::find($event->instanceId);
        if ($instance === null) {
            return;
        }

        // Queued listeners can run out of order: an older device event must not
        // overwrite a newer one. GOWA stamps device events in the envelope.
        $occurredAt = self::occurredAt($event->raw);
        $meta = $instance->meta ?? [];
        $previous = $meta['device_event']['occurred_at'] ?? null;
        if (is_string($previous) && Carbon::parse($previous)->greaterThan($occurredAt)) {
            return;
        }

        $meta['device_event'] = [
            'event'       => $event->event->value,
            'payload'     => (array) ($event->raw['payload'] ?? []),
            'occurred_at' => $occurredAt->toIso8601String(),
        ];

        $values = ['meta' => $meta];

        if (in_array($event->event, [Event::DeviceLoggedOut, Event::DeviceTemporaryBan], true)) {
            $values['status'] = GowaInstanceStatus::Close;
        }

        $instance->update($values);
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
