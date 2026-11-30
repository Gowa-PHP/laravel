<?php

declare(strict_types=1);

use Gowa\Laravel\Enums\GowaInstanceStatus;
use Gowa\Laravel\Enums\GowaMessageDirection;
use Gowa\Laravel\Enums\GowaMessageStatus;
use Gowa\Laravel\Facades\Gowa;
use Gowa\Laravel\Models\GowaConversation;
use Gowa\Laravel\Models\GowaInstance;
use Gowa\Laravel\Models\GowaMessage;
use Gowa\Laravel\Models\GowaWebhookCall;
use Gowa\Laravel\Webhook\Events\GowaMessageReceived;
use Gowa\Sdk\Dto\SentMessage;
use Gowa\Sdk\GowaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

test('incoming webhook message auto-creates conversation and message in database', function () {
    $instance = GowaInstance::create([
        'name'           => 'Sales Instance',
        'device_id'      => 'dev-sync-1',
        'status'         => GowaInstanceStatus::Open,
        'webhook_secret' => null,
    ]);

    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'                  => 'WAMID.SYNC.001',
            'chat_id'             => '5511999991111@s.whatsapp.net',
            'sender_display_name' => 'Alice',
            'body'                => 'Hello from WhatsApp!',
            'timestamp'           => '2026-09-01T10:00:00Z',
        ],
    ];

    $response = postWebhook('dev-sync-1', $payload);
    $response->assertOk();

    // Verify conversation
    $conversation = GowaConversation::where('instance_id', $instance->id)
        ->where('contact_jid', '5511999991111@s.whatsapp.net')
        ->first();

    expect($conversation)->not->toBeNull()
        ->and($conversation->contact_name)->toBe('Alice')
        ->and($conversation->contact_phone)->toBe('5511999991111');

    // Verify message
    $message = GowaMessage::where('instance_id', $instance->id)
        ->where('message_id', 'WAMID.SYNC.001')
        ->first();

    expect($message)->not->toBeNull()
        ->and($message->conversation_id)->toBe($conversation->id)
        ->and($message->direction)->toBe(GowaMessageDirection::Inbound)
        ->and($message->status)->toBe(GowaMessageStatus::Delivered)
        ->and($message->body)->toBe('Hello from WhatsApp!');

    // Verify instance last_seen_at updated
    $instance->refresh();
    expect($instance->last_seen_at)->not->toBeNull();
});

test('incoming webhook message.ack updates message status to read or delivered', function () {
    $instance = GowaInstance::create([
        'name'      => 'Sales Instance',
        'device_id' => 'dev-sync-2',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $message = GowaMessage::create([
        'instance_id' => $instance->id,
        'message_id'  => 'OUT.MSG.001',
        'direction'   => GowaMessageDirection::Outbound,
        'status'      => GowaMessageStatus::Sent,
        'type'        => 'text',
        'body'        => 'Outbound message',
        'sent_at'     => now(),
    ]);

    // Send Read Ack
    $payload = [
        'event'   => 'message.ack',
        'payload' => [
            'ids'          => ['OUT.MSG.001'],
            'receipt_type' => 'read',
            'chat_id'      => '5511999992222@s.whatsapp.net',
        ],
    ];

    $response = postWebhook('dev-sync-2', $payload);
    $response->assertOk();

    $message->refresh();
    expect($message->status)->toBe(GowaMessageStatus::Read)
        ->and($message->read_at)->not->toBeNull();
});

test('outbound message via Gowa::to auto-creates conversation and message in database', function () {
    $instance = GowaInstance::create([
        'name'      => 'Sales Instance',
        'device_id' => 'dev-sync-3',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $client = Mockery::mock(GowaClient::class);
    $client->shouldReceive('sendText')
        ->once()
        ->with('dev-sync-3', '5511999993333', 'Test outbound sync', null)
        ->andReturn(new SentMessage('OUT.SENT.999'));

    $res = Gowa::from('dev-sync-3')
        ->to('5511999993333')
        ->text('Test outbound sync')
        ->send($client);

    expect($res->providerMessageId)->toBe('OUT.SENT.999');

    // Verify conversation
    $conversation = GowaConversation::where('instance_id', $instance->id)
        ->where('contact_jid', '5511999993333@s.whatsapp.net')
        ->first();

    expect($conversation)->not->toBeNull()
        ->and($conversation->contact_phone)->toBe('5511999993333');

    // Verify outbound message
    $message = GowaMessage::where('instance_id', $instance->id)
        ->where('message_id', 'OUT.SENT.999')
        ->first();

    expect($message)->not->toBeNull()
        ->and($message->conversation_id)->toBe($conversation->id)
        ->and($message->direction)->toBe(GowaMessageDirection::Outbound)
        ->and($message->status)->toBe(GowaMessageStatus::Sent)
        ->and($message->body)->toBe('Test outbound sync');
});

test('auto_sync can be disabled via config', function () {
    config(['gowa.webhook.auto_sync' => false]);

    $instance = GowaInstance::create([
        'name'      => 'Disabled Sync',
        'device_id' => 'dev-disabled',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'      => 'WAMID.NO.SYNC',
            'chat_id' => '5511999994444@s.whatsapp.net',
            'body'    => 'Should not be stored in DB',
        ],
    ];

    $response = postWebhook('dev-disabled', $payload);
    $response->assertOk();

    expect(GowaConversation::where('instance_id', $instance->id)->count())->toBe(0)
        ->and(GowaMessage::where('instance_id', $instance->id)->count())->toBe(0);
});

test('webhook logging logs request when enabled', function () {
    config([
        'gowa.webhook.log_requests' => true,
    ]);

    Log::spy();

    $instance = GowaInstance::create([
        'name'      => 'Log Instance',
        'device_id' => 'dev-log',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'      => 'WAMID.LOG',
            'chat_id' => '5511999995555@s.whatsapp.net',
            'body'    => 'Log message',
        ],
    ];

    $response = postWebhook('dev-log', $payload);
    $response->assertOk();

    Log::shouldHaveReceived('info')
        ->once()
        ->withArgs(function ($msg, $context) {
            return str_contains($msg, 'GOWA Webhook Received')
                && ($context['event'] ?? '') === 'message';
        });
});

test('incoming webhook records audit call in gowa_webhook_calls table', function () {
    $instance = GowaInstance::create([
        'name'      => 'Audit Instance',
        'device_id' => 'dev-audit',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'      => 'WAMID.AUDIT.123',
            'chat_id' => '5511999996666@s.whatsapp.net',
            'body'    => 'Audit message body',
        ],
    ];

    $response = postWebhook('dev-audit', $payload);
    $response->assertOk();

    $call = \Gowa\Laravel\Models\GowaWebhookCall::where('device_id', 'dev-audit')->first();

    expect($call)->not->toBeNull()
        ->and($call->instance_id)->toBe($instance->id)
        ->and($call->event)->toBe('message')
        ->and($call->payload)->toEqual($payload)
        ->and($call->processed)->toBeTrue();

    // Verify relation on instance
    expect($instance->webhookCalls()->count())->toBe(1);
});

test('record_calls can be disabled via config', function () {
    config(['gowa.webhook.record_calls' => false]);

    $instance = GowaInstance::create([
        'name'      => 'No Record Instance',
        'device_id' => 'dev-no-record',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'      => 'WAMID.NO.RECORD',
            'chat_id' => '5511999997777@s.whatsapp.net',
            'body'    => 'Do not record in DB',
        ],
    ];

    $response = postWebhook('dev-no-record', $payload);
    $response->assertOk();

    expect(\Gowa\Laravel\Models\GowaWebhookCall::where('device_id', 'dev-no-record')->count())->toBe(0);
});

test('audit call keeps the real device_id, url and headers when the device has no instance row', function () {
    withGlobalSecret();

    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'      => 'WAMID.STATELESS.1',
            'chat_id' => '5511999995555@s.whatsapp.net',
            'body'    => 'From an unregistered device',
        ],
    ];

    postWebhook('dev-stateless', $payload)->assertOk();

    $call = \Gowa\Laravel\Models\GowaWebhookCall::where('device_id', 'dev-stateless')->first();

    expect($call)->not->toBeNull()
        ->and($call->instance_id)->toBeNull()
        ->and($call->event)->toBe('message')
        ->and($call->url)->toContain('/webhooks/gowa/dev-stateless')
        ->and($call->headers)->toHaveKey('x-hub-signature-256')
        ->and($call->payload)->toEqual($payload);
});

test('audit call does not store credential headers', function () {
    $secret = withGlobalSecret();

    $body = (string) json_encode(['event' => 'unknown']);
    $this->call(
        'POST',
        '/webhooks/gowa/dev-headers',
        [],
        [],
        [],
        [
            'HTTP_X_HUB_SIGNATURE_256' => signWebhook($body, $secret),
            'HTTP_AUTHORIZATION'       => 'Bearer secret-token',
            'HTTP_X_GOWA_SECRET'       => 'confidential-secret',
            'HTTP_X_API_KEY'           => 'my-secret-key',
            'HTTP_COOKIE'              => 'session=abc',
            'HTTP_PROXY_AUTHORIZATION' => 'Basic secret-proxy',
            'HTTP_X_CUSTOM_HEADER'     => 'allowed-header-value',
            'CONTENT_TYPE'             => 'application/json',
        ],
        $body,
    )->assertOk();

    $call = \Gowa\Laravel\Models\GowaWebhookCall::where('device_id', 'dev-headers')->first();

    expect($call)->not->toBeNull()
        ->and($call->headers)->toHaveKey('x-custom-header')
        ->and($call->headers)->not->toHaveKey('authorization')
        ->and($call->headers)->not->toHaveKey('cookie')
        ->and($call->headers)->not->toHaveKey('proxy-authorization')
        ->and($call->headers)->not->toHaveKey('x-gowa-secret')
        ->and($call->headers)->not->toHaveKey('x-api-key');
});

class FailingWebhookCallModel extends \Gowa\Laravel\Models\GowaWebhookCall
{
    public static function create(array $attributes = [])
    {
        throw new \RuntimeException('Database connection lost during audit recording');
    }
}

test('audit creation failure is rethrown and prevents event dispatch', function () {
    Event::fake();
    withGlobalSecret();
    config(['gowa.models.webhook_call' => FailingWebhookCallModel::class]);

    $body = (string) json_encode(['event' => 'message', 'payload' => ['id' => 'W1', 'chat_id' => '123@s.whatsapp.net', 'body' => 'hi']]);
    $secret = config('gowa.webhook.secret');

    $caughtException = null;

    try {
        $this->withoutExceptionHandling()->call(
            'POST',
            '/webhooks/gowa/dev-fail',
            [],
            [],
            [],
            [
                'HTTP_X_HUB_SIGNATURE_256' => signWebhook($body, $secret),
                'CONTENT_TYPE'             => 'application/json',
            ],
            $body,
        );
    } catch (\RuntimeException $e) {
        $caughtException = $e;
    }

    expect($caughtException)->not->toBeNull()
        ->and($caughtException->getMessage())->toBe('Database connection lost during audit recording');

    Event::assertNotDispatched(GowaWebhookReceived::class);
    Event::assertNotDispatched(GowaMessageReceived::class);
});

test('stateless webhook dispatches events with a null instanceId and the real deviceId', function () {
    Event::fake();
    withGlobalSecret();

    postWebhook('dev-no-row', [
        'event'   => 'message',
        'payload' => [
            'id'      => 'WAMID.NOROW.1',
            'chat_id' => '5511999994444@s.whatsapp.net',
            'body'    => 'hi',
        ],
    ])->assertOk();

    Event::assertDispatched(GowaMessageReceived::class, function ($e) {
        return $e->instanceId === null && $e->deviceId === 'dev-no-row';
    });
});

class ExplodingGowaMessage extends GowaMessage
{
    public static function updateOrCreate(array $attributes, array $values = [])
    {
        throw new RuntimeException('sync blew up');
    }
}

test('a listener that throws marks the audit call as failed with the exception', function () {
    GowaInstance::create([
        'name'      => 'Failing Instance',
        'device_id' => 'dev-explode',
        'status'    => GowaInstanceStatus::Open,
    ]);

    config(['gowa.models.message' => ExplodingGowaMessage::class]);

    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'      => 'WAMID.EXPLODE.1',
            'chat_id' => '5511999993333@s.whatsapp.net',
            'body'    => 'this will fail to sync',
        ],
    ];

    try {
        postWebhook('dev-explode', $payload);
    } catch (Throwable) {
        // the sync queue driver rethrows; the audit row is what we care about
    }

    $call = \Gowa\Laravel\Models\GowaWebhookCall::where('device_id', 'dev-explode')->first();

    expect($call)->not->toBeNull()
        ->and($call->processed)->toBeFalse()
        ->and($call->exception)->toContain('sync blew up');
});

test('incoming webhook parses numeric unix epoch timestamp correctly', function () {
    $instance = GowaInstance::create([
        'name'      => 'Timestamp Test',
        'device_id' => 'dev-time-1',
        'status'    => GowaInstanceStatus::Open,
    ]);

    // 1725368400 is 2024-09-03
    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'        => 'WAMID.TIME.001',
            'chat_id'   => '5511999990001@s.whatsapp.net',
            'body'      => 'Numeric timestamp test',
            'timestamp' => '1725368400',
        ],
    ];

    postWebhook('dev-time-1', $payload)->assertOk();

    $message = GowaMessage::where('message_id', 'WAMID.TIME.001')->first();

    expect($message)->not->toBeNull()
        ->and($message->sent_at->year)->toBe(2024)
        ->and($message->sent_at->month)->toBe(9)
        ->and($message->sent_at->day)->toBe(3);
});

test('contact_name is preserved when subsequent messages lack display name', function () {
    $instance = GowaInstance::create([
        'name'      => 'Contact Name Test',
        'device_id' => 'dev-contact-name',
        'status'    => GowaInstanceStatus::Open,
    ]);

    // 1st message with sender_display_name
    postWebhook('dev-contact-name', [
        'event'   => 'message',
        'payload' => [
            'id'                  => 'WAMID.NAME.001',
            'chat_id'             => '5511999990002@s.whatsapp.net',
            'sender_display_name' => 'Alice Bob',
            'body'                => 'Hello with name',
        ],
    ])->assertOk();

    $conv = GowaConversation::where('contact_jid', '5511999990002@s.whatsapp.net')->first();
    expect($conv->contact_name)->toBe('Alice Bob');

    // 2nd message without sender_display_name
    postWebhook('dev-contact-name', [
        'event'   => 'message',
        'payload' => [
            'id'      => 'WAMID.NAME.002',
            'chat_id' => '5511999990002@s.whatsapp.net',
            'body'    => 'Hello without name',
        ],
    ])->assertOk();

    $conv->refresh();
    expect($conv->contact_name)->toBe('Alice Bob');
});

test('device echo message is synced as outbound and sent', function () {
    $instance = GowaInstance::create([
        'name'      => 'Echo Test',
        'device_id' => 'dev-echo-1',
        'status'    => GowaInstanceStatus::Open,
    ]);

    postWebhook('dev-echo-1', [
        'event'   => 'message',
        'payload' => [
            'id'         => 'WAMID.ECHO.001',
            'chat_id'    => '5511999990003@s.whatsapp.net',
            'is_from_me' => true,
            'body'       => 'Sent from my physical phone',
        ],
    ])->assertOk();

    $msg = GowaMessage::where('message_id', 'WAMID.ECHO.001')->first();

    expect($msg)->not->toBeNull()
        ->and($msg->direction)->toBe(GowaMessageDirection::Outbound)
        ->and($msg->status)->toBe(GowaMessageStatus::Sent)
        ->and($msg->body)->toBe('Sent from my physical phone');
});

test('late delivered ack does not regress message status from read to delivered', function () {
    $instance = GowaInstance::create([
        'name'      => 'Ack Order Test',
        'device_id' => 'dev-ack-order',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $message = GowaMessage::create([
        'instance_id' => $instance->id,
        'message_id'  => 'OUT.ORDER.001',
        'direction'   => GowaMessageDirection::Outbound,
        'status'      => GowaMessageStatus::Sent,
        'type'        => 'text',
        'body'        => 'Testing out of order acks',
        'sent_at'     => now(),
    ]);

    // 1. Read ack arrives first
    postWebhook('dev-ack-order', [
        'event'   => 'message.ack',
        'payload' => [
            'ids'          => ['OUT.ORDER.001'],
            'receipt_type' => 'read',
            'chat_id'      => '5511999990004@s.whatsapp.net',
        ],
    ])->assertOk();

    $message->refresh();
    expect($message->status)->toBe(GowaMessageStatus::Read)
        ->and($message->read_at)->not->toBeNull()
        ->and($message->delivered_at)->not->toBeNull();

    // 2. Late delivered ack arrives
    postWebhook('dev-ack-order', [
        'event'   => 'message.ack',
        'payload' => [
            'ids'          => ['OUT.ORDER.001'],
            'receipt_type' => 'delivered',
            'chat_id'      => '5511999990004@s.whatsapp.net',
        ],
    ])->assertOk();

    $message->refresh();
    // Status must remain Read and not regress to Delivered
    expect($message->status)->toBe(GowaMessageStatus::Read);
});

test('outbound message via Notification channel auto-creates message in database', function () {
    $instance = GowaInstance::create([
        'name'      => 'Notif Channel Sync',
        'device_id' => 'dev-notif-sync',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $client = Mockery::mock(GowaClient::class);
    $client->shouldReceive('sendText')
        ->once()
        ->with('dev-notif-sync', '5511999998888', 'Hello from Notification!', null)
        ->andReturn(new SentMessage('NOTIF.SENT.123'));

    $channel = new \Gowa\Laravel\Notifications\GowaChannel($client);

    $notifiable = new class () {
        public function routeNotificationForGowa(): array
        {
            return ['device' => 'dev-notif-sync', 'to' => '5511999998888'];
        }
    };

    $notification = new class () extends \Illuminate\Notifications\Notification {
        public function toGowa(mixed $notifiable): \Gowa\Laravel\Notifications\GowaMessage
        {
            return \Gowa\Laravel\Notifications\GowaMessage::create('Hello from Notification!');
        }
    };

    $channel->send($notifiable, $notification);

    $msg = GowaMessage::where('message_id', 'NOTIF.SENT.123')->first();

    expect($msg)->not->toBeNull()
        ->and($msg->instance_id)->toBe($instance->id)
        ->and($msg->direction)->toBe(GowaMessageDirection::Outbound)
        ->and($msg->status)->toBe(GowaMessageStatus::Sent)
        ->and($msg->body)->toBe('Hello from Notification!');
});

test('outbound message auto_sync can be disabled via config', function () {
    config(['gowa.auto_sync.outbound' => false]);

    $instance = GowaInstance::create([
        'name'      => 'No Outbound Sync',
        'device_id' => 'dev-no-out-sync',
        'status'    => GowaInstanceStatus::Open,
    ]);

    $client = Mockery::mock(GowaClient::class);
    $client->shouldReceive('sendText')
        ->once()
        ->with('dev-no-out-sync', '5511999993333', 'No sync test', null)
        ->andReturn(new SentMessage('NO.SYNC.999'));

    Gowa::from('dev-no-out-sync')->to('5511999993333')->text('No sync test')->send($client);

    expect(GowaMessage::where('message_id', 'NO.SYNC.999')->count())->toBe(0);
});

test('auto-downloaded media is stored with its GOWA URL and media_info MIME type', function () {
    config(['gowa.base_url' => 'https://gowa.example.com/']);
    $instance = GowaInstance::create(['name' => 'Media', 'device_id' => 'dev-media', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-media', [
        'event'   => 'message',
        'payload' => [
            'id'         => 'WAMID.MEDIA.PATH',
            'chat_id'    => '5511999991111@s.whatsapp.net',
            'image'      => 'statics/media/1752404751-ad9e37ac.jpe',
            'media_info' => ['mime_type' => 'image/jpeg', 'file_length' => 204800],
        ],
    ])->assertOk();

    $message = GowaMessage::where('instance_id', $instance->id)->where('message_id', 'WAMID.MEDIA.PATH')->first();

    expect($message?->type)->toBe('image')
        ->and($message?->media_url)->toBe('https://gowa.example.com/statics/media/1752404751-ad9e37ac.jpe')
        ->and($message?->media_mime)->toBe('image/jpeg');
});

test('voice notes are detected from media_info when auto-download sends path and caption', function () {
    /** @var GowaMessageReceived|null $captured */
    $captured = null;
    Event::listen(GowaMessageReceived::class, function (GowaMessageReceived $event) use (&$captured) {
        $captured = $event;
    });
    GowaInstance::create(['name' => 'Voice', 'device_id' => 'dev-voice', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-voice', [
        'event'   => 'message',
        'payload' => [
            'id'         => 'WAMID.PTT',
            'chat_id'    => '5511999991111@s.whatsapp.net',
            'audio'      => ['path' => 'statics/media/ptt.oga', 'caption' => ''],
            'media_info' => ['mime_type' => 'audio/ogg; codecs=opus', 'ptt' => true],
        ],
    ])->assertOk();

    expect($captured?->isVoiceNote())->toBeTrue()
        ->and($captured?->mediaPath())->toBe('statics/media/ptt.oga')
        ->and($captured?->mediaMime())->toBe('audio/ogg; codecs=opus');
});

test('a global webhook is attributed to the instance named by session_id', function () {
    $sales = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-sales', 'status' => GowaInstanceStatus::Open]);
    $support = GowaInstance::create(['name' => 'Support', 'device_id' => 'dev-support', 'status' => GowaInstanceStatus::Open]);

    // Every device posts to the same URL; only the envelope says which one sent it.
    postWebhook('dev-sales', [
        'event'      => 'message',
        'device_id'  => '5511900000002@s.whatsapp.net',
        'session_id' => 'dev-support',
        'payload'    => ['id' => 'WAMID.SUPPORT.1', 'chat_id' => '5511999991111@s.whatsapp.net', 'body' => 'oi'],
    ])->assertOk();

    expect(GowaMessage::where('message_id', 'WAMID.SUPPORT.1')->value('instance_id'))->toBe($support->id)
        ->and(GowaMessage::where('instance_id', $sales->id)->count())->toBe(0);
});

test('a device with its own secret only accepts that secret, on any URL', function () {
    withGlobalSecret('global-secret');
    GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-sales', 'status' => GowaInstanceStatus::Open]);
    $support = GowaInstance::create(['name' => 'Support', 'device_id' => 'dev-support', 'status' => GowaInstanceStatus::Open, 'webhook_secret' => 'support-secret']);

    $payload = fn(string $id) => [
        'event'      => 'message',
        'session_id' => 'dev-support',
        'payload'    => ['id' => $id, 'chat_id' => '5511999991111@s.whatsapp.net', 'body' => 'oi'],
    ];

    postWebhook('dev-sales', $payload('VIA.SALES.GLOBAL'), 'global-secret')->assertForbidden();
    postWebhook('dev-sales', $payload('VIA.SALES.OWN'), 'support-secret')->assertOk();
    postWebhook('dev-support', $payload('OWN.GLOBAL'), 'global-secret')->assertForbidden();
    postWebhook('dev-support', $payload('OWN.OWN'), 'support-secret')->assertOk();

    expect(GowaMessage::where('instance_id', $support->id)->pluck('message_id')->sort()->values()->all())
        ->toBe(['OWN.OWN', 'VIA.SALES.OWN']);
});

test('with merge_global, deliveries reaching another URL carry the global secret', function () {
    withGlobalSecret('global-secret');
    config(['gowa.webhook.merge_global' => true]);
    GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-sales', 'status' => GowaInstanceStatus::Open]);
    $support = GowaInstance::create(['name' => 'Support', 'device_id' => 'dev-support', 'status' => GowaInstanceStatus::Open, 'webhook_secret' => 'support-secret']);

    $payload = fn(string $id) => [
        'event'      => 'message',
        'session_id' => 'dev-support',
        'payload'    => ['id' => $id, 'chat_id' => '5511999991111@s.whatsapp.net', 'body' => 'oi'],
    ];

    // GOWA signs global targets with the global secret, the device URL with the device's.
    postWebhook('dev-sales', $payload('GLOBAL.1'), 'global-secret')->assertOk();
    postWebhook('dev-sales', $payload('GLOBAL.2'), 'support-secret')->assertForbidden();
    postWebhook('dev-support', $payload('OWN.1'), 'support-secret')->assertOk();
    postWebhook('dev-support', $payload('OWN.2'), 'global-secret')->assertForbidden();

    expect(GowaMessage::where('instance_id', $support->id)->pluck('message_id')->sort()->values()->all())
        ->toBe(['GLOBAL.1', 'OWN.1']);
});

test('an unknown session_id is not attributed to the device in the URL', function () {
    $sales = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-sales', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-sales', [
        'event'      => 'device.logged_out',
        'session_id' => 'dev-unregistered',
        'payload'    => ['code' => 401],
    ])->assertOk();

    postWebhook('dev-sales', [
        'event'      => 'message',
        'session_id' => 'dev-unregistered',
        'payload'    => ['id' => 'WAMID.OTHER.1', 'chat_id' => '5511999991111@s.whatsapp.net', 'body' => 'oi'],
    ])->assertOk();

    expect($sales->refresh()->status)->toBe(GowaInstanceStatus::Open)
        ->and(GowaMessage::where('message_id', 'WAMID.OTHER.1')->exists())->toBeFalse()
        ->and(GowaWebhookCall::where('device_id', 'dev-unregistered')->whereNull('instance_id')->count())->toBe(2);
});

test('device.logged_out closes the instance and keeps the reason', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-out', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-out', [
        'event'      => 'device.logged_out',
        'session_id' => 'dev-out',
        'payload'    => ['code' => 401, 'reason' => 'logged out from another device', 'on_connect' => true],
    ])->assertOk();

    $instance->refresh();
    expect($instance->status)->toBe(GowaInstanceStatus::Close)
        ->and($instance->meta['device_event']['event'])->toBe('device.logged_out')
        ->and($instance->meta['device_event']['payload']['code'])->toBe(401);
});

test('device.reachout_timelock is recorded without closing the instance', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-lock', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-lock', ['event' => 'device.reachout_timelock', 'payload' => ['is_active' => true]])->assertOk();

    $instance->refresh();
    expect($instance->status)->toBe(GowaInstanceStatus::Open)
        ->and($instance->meta['device_event']['event'])->toBe('device.reachout_timelock');
});

test('an incoming message marks a paired instance as open', function () {
    $instance = GowaInstance::create(['name' => 'New', 'device_id' => 'dev-new', 'status' => GowaInstanceStatus::Created]);

    postWebhook('dev-new', [
        'event'   => 'message',
        'payload' => ['id' => 'WAMID.FIRST', 'chat_id' => '5511999991111@s.whatsapp.net', 'body' => 'oi'],
    ])->assertOk();

    $instance->refresh();
    expect($instance->status)->toBe(GowaInstanceStatus::Open)
        ->and($instance->connected_at)->not->toBeNull();
});

test('played receipts mark the message read', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-played', 'status' => GowaInstanceStatus::Open]);
    $conversation = GowaConversation::create(['instance_id' => $instance->id, 'contact_jid' => '5511999991111@s.whatsapp.net', 'contact_phone' => '5511999991111']);
    GowaMessage::create([
        'instance_id'     => $instance->id,
        'conversation_id' => $conversation->id,
        'message_id'      => 'WAMID.VOICE.OUT',
        'direction'       => GowaMessageDirection::Outbound,
        'status'          => GowaMessageStatus::Delivered,
        'type'            => 'audio',
    ]);

    postWebhook('dev-played', [
        'event'   => 'message.ack',
        'payload' => ['ids' => ['WAMID.VOICE.OUT'], 'receipt_type' => 'played', 'chat_id' => '5511999991111@s.whatsapp.net'],
    ])->assertOk();

    $message = GowaMessage::where('message_id', 'WAMID.VOICE.OUT')->first();
    expect($message?->status)->toBe(GowaMessageStatus::Read)
        ->and($message?->read_at)->not->toBeNull();
});

test('group messages do not rename the conversation after the participant', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-group', 'status' => GowaInstanceStatus::Open]);

    foreach (['Alice' => 'G.1', 'Bob' => 'G.2'] as $name => $id) {
        postWebhook('dev-group', [
            'event'   => 'message',
            'payload' => [
                'id'                  => $id,
                'chat_id'             => '120363402106@g.us',
                'from'                => '5511999990000@s.whatsapp.net',
                'sender_display_name' => $name,
                'body'                => 'oi',
            ],
        ])->assertOk();
    }

    $conversation = GowaConversation::where('instance_id', $instance->id)->where('contact_jid', '120363402106@g.us')->first();
    expect($conversation?->contact_name)->toBeNull()
        ->and($conversation?->contact_phone)->toBe('120363402106');
});

test('a LID chat takes the contact phone from the sender', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-lid', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-lid', [
        'event'   => 'message',
        'payload' => [
            'id'      => 'LID.1',
            'chat_id' => '251556368777322@lid',
            'from'    => '5511999991111@s.whatsapp.net',
            'body'    => 'oi',
        ],
    ])->assertOk();

    expect(GowaConversation::where('instance_id', $instance->id)->value('contact_phone'))->toBe('5511999991111');
});

test('a message older than the last logout does not reopen the instance', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-late', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-late', [
        'event'     => 'device.logged_out',
        'timestamp' => '2026-11-30T12:00:00Z',
        'payload'   => ['code' => 401, 'reason' => 'logged out from another device'],
    ])->assertOk();

    postWebhook('dev-late', [
        'event'   => 'message',
        'payload' => ['id' => 'LATE.1', 'chat_id' => '5511999991111@s.whatsapp.net', 'body' => 'oi', 'timestamp' => '2026-11-30T11:59:00Z'],
    ])->assertOk();

    expect($instance->refresh()->status)->toBe(GowaInstanceStatus::Close);

    postWebhook('dev-late', [
        'event'   => 'message',
        'payload' => ['id' => 'NEW.1', 'chat_id' => '5511999991111@s.whatsapp.net', 'body' => 'oi', 'timestamp' => '2026-11-30T12:05:00Z'],
    ])->assertOk();

    expect($instance->refresh()->status)->toBe(GowaInstanceStatus::Open);
});

test('an older device event does not overwrite a newer one', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-order', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-order', ['event' => 'device.reachout_timelock', 'timestamp' => '2026-11-30T12:10:00Z', 'payload' => []])->assertOk();
    postWebhook('dev-order', ['event' => 'device.logged_out', 'timestamp' => '2026-11-30T12:00:00Z', 'payload' => ['code' => 401]])->assertOk();

    $instance->refresh();
    expect($instance->status)->toBe(GowaInstanceStatus::Open)
        ->and($instance->meta['device_event']['event'])->toBe('device.reachout_timelock');
});

test('an echo in a direct chat keeps the contact phone, not the account number', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-echo', 'status' => GowaInstanceStatus::Open]);

    postWebhook('dev-echo', [
        'event'   => 'message',
        'payload' => [
            'id'         => 'ECHO.1',
            'chat_id'    => '5511999991111@s.whatsapp.net',
            'from'       => '5511900000000@s.whatsapp.net',
            'is_from_me' => true,
            'body'       => 'oi',
        ],
    ])->assertOk();

    expect(GowaConversation::where('instance_id', $instance->id)->value('contact_phone'))->toBe('5511999991111');
});

test('a logout older than the last message does not close the instance', function () {
    $instance = GowaInstance::create(['name' => 'Sales', 'device_id' => 'dev-race', 'status' => GowaInstanceStatus::Open, 'meta' => ['owner' => 'kept']]);

    // Queued out of order: the 12:05 message is handled before the 12:00 logout.
    postWebhook('dev-race', [
        'event'   => 'message',
        'payload' => ['id' => 'RACE.1', 'chat_id' => '5511999991111@s.whatsapp.net', 'body' => 'oi', 'timestamp' => '2026-11-30T12:05:00Z'],
    ])->assertOk();
    postWebhook('dev-race', ['event' => 'device.logged_out', 'timestamp' => '2026-11-30T12:00:00Z', 'payload' => ['code' => 401]])->assertOk();

    $instance->refresh();
    expect($instance->status)->toBe(GowaInstanceStatus::Open)
        ->and($instance->meta['device_event']['event'])->toBe('device.logged_out')
        ->and($instance->meta['owner'])->toBe('kept');

    // A logout after the last message still closes it.
    postWebhook('dev-race', ['event' => 'device.logged_out', 'timestamp' => '2026-11-30T12:10:00Z', 'payload' => ['code' => 401]])->assertOk();

    expect($instance->refresh()->status)->toBe(GowaInstanceStatus::Close)
        ->and($instance->meta['last_message_at'])->toBe('2026-11-30T12:05:00+00:00');
});
