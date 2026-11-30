<?php

declare(strict_types=1);

namespace Gowa\Laravel\Webhook\Support;

use Carbon\CarbonInterface;
use Gowa\Laravel\Enums\GowaInstanceStatus;
use Gowa\Sdk\Webhook\Event;
use Illuminate\Support\Carbon;

/**
 * Decides an instance's status from webhook evidence.
 *
 * Listeners are queued, so messages and device events for one instance can be
 * handled out of order and by concurrent workers. Every decision therefore
 * runs in a transaction on a locked instance row, compares against the latest
 * evidence stored in meta (last_message_at, device_event.occurred_at), and
 * writes only the meta keys it owns.
 */
final class InstanceStatusTracker
{
    /**
     * A message proves the device had a working session when it was sent. It
     * reopens the instance unless a later device event (logout, ban) exists.
     */
    public static function recordMessage(string $instanceModel, int $instanceId, CarbonInterface $sentAt): void
    {
        self::locked($instanceModel, $instanceId, function ($instance) use ($sentAt): void {
            $meta = $instance->meta ?? [];
            $lastMessage = self::time($meta['last_message_at'] ?? null);
            if ($lastMessage === null || $sentAt->greaterThan($lastMessage)) {
                $meta['last_message_at'] = $sentAt->toIso8601String();
            }

            $values = ['meta' => $meta, 'last_seen_at' => now()];

            $deviceEventAt = self::time($meta['device_event']['occurred_at'] ?? null);
            if ($instance->status !== GowaInstanceStatus::Open
                && ($deviceEventAt === null || $sentAt->greaterThan($deviceEventAt))) {
                $values['status'] = GowaInstanceStatus::Open;
                $values['connected_at'] = now();
            }

            $instance->update($values);
        });
    }

    /**
     * Keep the newest device event. device.logged_out and device.temporary_ban
     * close the instance, unless a message sent after them shows it working.
     *
     * @param array<string, mixed> $payload
     */
    public static function recordDeviceEvent(
        string $instanceModel,
        int $instanceId,
        Event $event,
        array $payload,
        CarbonInterface $occurredAt,
    ): void {
        self::locked($instanceModel, $instanceId, function ($instance) use ($event, $payload, $occurredAt): void {
            $meta = $instance->meta ?? [];

            $previous = self::time($meta['device_event']['occurred_at'] ?? null);
            if ($previous !== null && $previous->greaterThan($occurredAt)) {
                return;
            }

            $meta['device_event'] = [
                'event'       => $event->value,
                'payload'     => $payload,
                'occurred_at' => $occurredAt->toIso8601String(),
            ];

            $values = ['meta' => $meta];

            $lastMessage = self::time($meta['last_message_at'] ?? null);
            $closes = in_array($event, [Event::DeviceLoggedOut, Event::DeviceTemporaryBan], true);
            if ($closes && ($lastMessage === null || ! $lastMessage->greaterThan($occurredAt))) {
                $values['status'] = GowaInstanceStatus::Close;
            }

            $instance->update($values);
        });
    }

    /**
     * @param class-string<\Illuminate\Database\Eloquent\Model> $instanceModel
     */
    private static function locked(string $instanceModel, int $instanceId, \Closure $callback): void
    {
        $instanceModel::query()->getConnection()->transaction(function () use ($instanceModel, $instanceId, $callback): void {
            $instance = $instanceModel::query()->whereKey($instanceId)->lockForUpdate()->first();

            if ($instance !== null) {
                $callback($instance);
            }
        });
    }

    private static function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
