<?php

declare(strict_types=1);

$isStateless = (bool) (env('GOWA_STATELESS', false) || env('GOWA_DRIVER_ONLY', false));

return [

    /*
    |--------------------------------------------------------------------------
    | GOWA Server
    |--------------------------------------------------------------------------
    |
    | Base URL of your go-whatsapp-web-multidevice server.
    | Leave empty to disable the GOWA driver.
    |
    */
    'base_url' => env('GOWA_BASE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    |
    | Basic auth — one credential covers all paired devices.
    |
    */
    'username' => env('GOWA_USERNAME'),
    'password' => env('GOWA_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Timeout
    |--------------------------------------------------------------------------
    |
    | HTTP timeout in seconds. Keep short: stalled server should not
    | hold up workers indefinitely.
    |
    */
    'timeout' => (int) env('GOWA_TIMEOUT', 15),

    /*
    |--------------------------------------------------------------------------
    | Stateless Mode
    |--------------------------------------------------------------------------
    |
    | When enabled, GOWA operates purely as an API client and event dispatcher:
    | - No package migrations are loaded.
    | - No package database queries or Eloquent models are executed.
    | - Auto-sync to package tables is disabled.
    | - Webhooks are validated via the global HMAC secret and dispatched
    |   as standard Laravel events for your application models to handle.
    |
    */
    'stateless'   => $isStateless,
    'driver_only' => $isStateless,

    /*
    |--------------------------------------------------------------------------
    | Package Migrations
    |--------------------------------------------------------------------------
    |
    | Set to false if you are using custom tables and do not want the package
    | default migrations to be automatically registered.
    | Automatically disabled when `stateless` is true.
    |
    */
    'migrations' => (bool) env('GOWA_MIGRATIONS', ! $isStateless),

    /*
    |--------------------------------------------------------------------------
    | Default Device ID
    |--------------------------------------------------------------------------
    |
    | Default GOWA device ID to use when sending messages if not explicitly
    | specified via `from($deviceId)` or in notification routing.
    | When omitted, the first connected instance in database is used.
    |
    */
    'default_device_id' => env('GOWA_DEFAULT_DEVICE_ID'),

    /*
    |--------------------------------------------------------------------------
    | Database Auto-Sync
    |--------------------------------------------------------------------------
    |
    | Automatically persist conversations and messages in the database.
    | `inbound`: record incoming messages and acks from webhooks.
    | `outbound`: record messages sent via Gowa Facade or Notification channel.
    | Automatically disabled when `stateless` is true.
    |
    */
    'auto_sync' => [
        'inbound'  => (bool) env('GOWA_AUTO_SYNC_INBOUND', env('GOWA_WEBHOOK_AUTO_SYNC', ! $isStateless)),
        'outbound' => (bool) env('GOWA_AUTO_SYNC_OUTBOUND', ! $isStateless),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook
    |--------------------------------------------------------------------------
    |
    | HMAC-SHA256 secret the GOWA server uses to sign webhook deliveries.
    | Set `path` to null/empty to skip route registration.
    | `auto_sync`: automatically persist inbound/outbound messages and acks in DB.
    | `record_calls`: record all webhook deliveries in `gowa_webhook_calls` table.
    | `log_requests`: log raw incoming webhook payloads to Laravel log.
    | `prune_after_days`: days before old webhook call logs are pruned.
    | `merge_global`: set when GOWA runs with WHATSAPP_WEBHOOK_DEVICE_MERGE_GLOBAL.
    |
    */
    'webhook' => [
        'secret'           => env('GOWA_WEBHOOK_SECRET'),
        'path'             => env('GOWA_WEBHOOK_PATH', 'webhooks/gowa'),
        'auto_sync'        => (bool) env('GOWA_WEBHOOK_AUTO_SYNC', ! $isStateless),
        'record_calls'     => (bool) env('GOWA_WEBHOOK_RECORD_CALLS', ! $isStateless),
        'log_requests'     => (bool) env('GOWA_LOG_WEBHOOKS', false),
        'log_channel'      => env('GOWA_LOG_CHANNEL'),
        'prune_after_days' => (int) env('GOWA_WEBHOOK_PRUNE_DAYS', 30),

        // Mirror GOWA's WHATSAPP_WEBHOOK_DEVICE_MERGE_GLOBAL. When GOWA also
        // sends device events to the global URL, those deliveries are signed
        // with the global secret, even for devices with their own. Off: a device
        // with its own webhook_secret only accepts that secret, on any URL.
        'merge_global' => (bool) env('GOWA_WEBHOOK_MERGE_GLOBAL', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | Override default Eloquent models. Extend the base model and point here.
    |
    */
    'models' => [
        'instance'     => \Gowa\Laravel\Models\GowaInstance::class,
        'conversation' => \Gowa\Laravel\Models\GowaConversation::class,
        'message'      => \Gowa\Laravel\Models\GowaMessage::class,
        'webhook_call' => \Gowa\Laravel\Models\GowaWebhookCall::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Table Names
    |--------------------------------------------------------------------------
    |
    */
    'table_names' => [
        'instances'     => 'gowa_instances',
        'conversations' => 'gowa_conversations',
        'messages'      => 'gowa_messages',
        'webhook_calls' => 'gowa_webhook_calls',
    ],

    /*
    |--------------------------------------------------------------------------
    | Teams
    |--------------------------------------------------------------------------
    |
    | When enabled, migrations include a `team_id` foreign key and models
    | scope queries to the current team.
    |
    */
    'teams' => [
        'enabled'     => (bool) env('GOWA_TEAMS', false),
        'foreign_key' => env('GOWA_TEAM_FOREIGN_KEY', 'team_id'),
    ],

];
