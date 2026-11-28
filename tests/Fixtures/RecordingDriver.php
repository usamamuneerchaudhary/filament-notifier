<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Fixtures;

use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Services\ChannelDrivers\ChannelDriverInterface;

class RecordingDriver implements ChannelDriverInterface
{
    /** @var array<int, int> */
    public static array $sent = [];

    public function send(Notification $notification): bool
    {
        static::$sent[] = $notification->id;

        return true;
    }

    public function validateSettings(array $settings): bool
    {
        return true;
    }
}
