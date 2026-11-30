<?php

declare(strict_types=1);

namespace Gowa\Laravel\Facades;

use Gowa\Laravel\PendingMessage;
use Gowa\Sdk\GowaClient;
use Illuminate\Support\Facades\Facade;

/**
 * @see \Gowa\Sdk\GowaClient
 * @see \Gowa\Laravel\PendingMessage
 *
 * @method static \Gowa\Laravel\PendingMessage to(string $to)
 * @method static \Gowa\Laravel\PendingMessage from(string $deviceId)
 * @method static \Gowa\Laravel\PendingMessage disk(string $disk)
 * @method static \Gowa\Laravel\PendingMessage replyTo(string $messageId)
 * @method static \Gowa\Sdk\Dto\SentMessage sendText(string $deviceId, string $to, string $text, ?string $replyTo = null, array $mentions = [], ?int $duration = null, ?\Gowa\Sdk\Dto\ScheduleOptions $schedule = null)
 * @method static \Gowa\Sdk\Dto\SentMessage sendMedia(string $deviceId, string $to, \Gowa\Sdk\Dto\MediaPayload $media, ?string $replyTo = null, ?\Gowa\Sdk\Dto\ScheduleOptions $schedule = null)
 * @method static \Gowa\Sdk\Dto\SentMessage sendLocation(string $deviceId, string $to, \Gowa\Sdk\Dto\LocationPayload $location, ?string $replyTo = null)
 * @method static \Gowa\Sdk\Dto\SentMessage sendContacts(string $deviceId, string $to, array $contacts, ?string $replyTo = null)
 * @method static \Gowa\Sdk\Dto\SentMessage sendReaction(string $deviceId, string $to, string $providerMessageId, string $emoji)
 * @method static \Gowa\Sdk\Dto\SentMessage sendLink(string $deviceId, string $to, string $link, ?string $caption = null, ?string $replyTo = null)
 * @method static \Gowa\Sdk\Dto\SentMessage sendPoll(string $deviceId, string $to, string $question, array $options, int $maxSelections = 1, ?string $replyTo = null)
 * @method static \Gowa\Sdk\Dto\SentMessage sendSticker(string $deviceId, string $to, \Gowa\Sdk\Dto\MediaUpload $upload, ?string $replyTo = null)
 * @method static \Gowa\Sdk\Dto\SentMessage forwardMessage(string $deviceId, string $to, string $providerMessageId, ?\Gowa\Sdk\Dto\ScheduleOptions $schedule = null)
 * @method static \Gowa\Sdk\Dto\SentMessage editMessage(string $deviceId, string $to, string $providerMessageId, string $newText)
 * @method static void revokeMessage(string $deviceId, string $to, string $providerMessageId)
 * @method static void deleteMessage(string $deviceId, string $to, string $providerMessageId)
 * @method static void starMessage(string $deviceId, string $to, string $providerMessageId, bool $star = true)
 * @method static void markPlayed(string $deviceId, string $to, string $providerMessageId)
 * @method static void markRead(string $deviceId, string $to, string $providerMessageId, bool $withTyping = false)
 * @method static \Gowa\Sdk\Dto\RemoteMedia|null describeMedia(string $deviceId, string|array $phones, string $providerMessageId)
 * @method static void downloadMedia(string $mediaUrl, string $destinationPath, ?int $timeout = null)
 * @method static bool isConfigured()
 * @method static \Gowa\Sdk\Dto\Device createDevice(string $deviceId, string $webhookUrl, string $webhookSecret, array $events, bool $insecureSkipVerify = false)
 * @method static array webhook(string $deviceId)
 * @method static array updateWebhook(string $deviceId, string $webhookUrl, ?string $webhookSecret = null, ?array $events = null, ?bool $insecureSkipVerify = null)
 * @method static \Gowa\Sdk\Dto\Pairing startQrPairing(string $deviceId)
 * @method static \Gowa\Sdk\Dto\Pairing startCodePairing(string $deviceId, string $phone)
 * @method static \Gowa\Sdk\Dto\Device|null device(string $deviceId)
 * @method static array deviceStatus(string $deviceId)
 * @method static list<\Gowa\Sdk\Dto\Device> devices()
 * @method static list<\Gowa\Sdk\Dto\Device> listDevices()
 * @method static void deleteDevice(string $deviceId)
 * @method static void reconnectDevice(string $deviceId)
 * @method static void logout(string $deviceId)
 * @method static array fetchQrImage(string $qrLink)
 * @method static \Gowa\Sdk\Dto\Avatar|null avatar(string $deviceId, string $phone)
 * @method static bool checkUser(string $deviceId, string $phone)
 * @method static array requestChatHistory(string $deviceId, string $chatJid, int $count = 50)
 * @method static array listSchedules(string $deviceId, ?\Gowa\Sdk\Dto\ScheduleStatus $status = null, ?string $messageType = null, ?string $search = null, int $limit = 25, int $offset = 0)
 * @method static \Gowa\Sdk\Dto\Schedule getSchedule(string $deviceId, string $scheduleId)
 * @method static void pauseSchedule(string $deviceId, string $scheduleId)
 * @method static void resumeSchedule(string $deviceId, string $scheduleId)
 * @method static void cancelSchedule(string $deviceId, string $scheduleId)
 */
class Gowa extends Facade
{
    public static bool $runsMigrations = true;

    public static function ignoreMigrations(): void
    {
        static::$runsMigrations = false;
    }

    public static function isStateless(): bool
    {
        return (bool) (config('gowa.stateless', false) || config('gowa.driver_only', false));
    }

    public static function isDriverOnly(): bool
    {
        return static::isStateless();
    }

    protected static function getFacadeAccessor(): string
    {
        return GowaClient::class;
    }

    public static function to(string $to): PendingMessage
    {
        return (new PendingMessage())->to($to);
    }

    public static function from(string $deviceId): PendingMessage
    {
        return (new PendingMessage())->from($deviceId);
    }

    public static function disk(string $disk): PendingMessage
    {
        return (new PendingMessage())->disk($disk);
    }

    public static function replyTo(string $messageId): PendingMessage
    {
        return (new PendingMessage())->replyTo($messageId);
    }
}
