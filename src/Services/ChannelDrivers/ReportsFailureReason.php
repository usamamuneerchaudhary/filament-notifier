<?php

namespace Usamamuneerchaudhary\Notifier\Services\ChannelDrivers;

/**
 * Optional interface for channel drivers that can say why send() returned false.
 *
 * The reason is stored on the notification's `error` column instead of a generic message.
 */
interface ReportsFailureReason
{
    public function failureReason(): ?string;
}
