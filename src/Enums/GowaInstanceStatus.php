<?php

declare(strict_types=1);

namespace Gowa\Laravel\Enums;

enum GowaInstanceStatus: string
{
    case Created = 'created';
    case Connecting = 'connecting';
    case Open = 'open';
    case Close = 'close';

    /**
     * Map a GOWA device state (disconnected, connecting, connected, logged_in)
     * to the local status. GOWA's "connected" is an open socket without a
     * session, for example while a QR code waits to be scanned, so only
     * logged_in counts as Open.
     */
    public static function fromGowaState(string $state): self
    {
        return match (strtolower($state)) {
            'logged_in'               => self::Open,
            'connected', 'connecting' => self::Connecting,
            default                   => self::Close,
        };
    }

    public function isConnected(): bool
    {
        return $this === self::Open;
    }

    public function label(): string
    {
        return match ($this) {
            self::Created    => 'Created',
            self::Connecting => 'Connecting',
            self::Open       => 'Connected',
            self::Close      => 'Disconnected',
        };
    }
}
