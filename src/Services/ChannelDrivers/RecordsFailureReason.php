<?php

namespace Usamamuneerchaudhary\Notifier\Services\ChannelDrivers;

use Illuminate\Http\Client\Response;

/**
 * Implements ReportsFailureReason: return $this->failWith('...') from send().
 */
trait RecordsFailureReason
{
    protected ?string $failureReason = null;

    public function failureReason(): ?string
    {
        return $this->failureReason;
    }

    protected function failWith(string $reason): bool
    {
        $this->failureReason = $reason;

        return false;
    }

    /**
     * Replace a secret, such as a webhook URL whose path is its token, before a message is stored or logged.
     */
    protected function redact(string $message, ?string $secret): string
    {
        return $secret !== null && $secret !== '' ? str_replace($secret, '[webhook URL]', $message) : $message;
    }

    protected function failWithResponse(string $provider, Response $response): bool
    {
        $detail = $response->json('message') ?? $response->json('error.message') ?? null;

        return $this->failWith(trim("{$provider} returned HTTP {$response->status()}. ".(is_string($detail) ? $detail : '')));
    }
}
