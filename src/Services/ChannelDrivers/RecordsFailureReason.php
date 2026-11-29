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

    protected function failWithResponse(string $provider, Response $response): bool
    {
        $detail = $response->json('message') ?? $response->json('error.message') ?? null;

        return $this->failWith(trim("{$provider} returned HTTP {$response->status()}. ".(is_string($detail) ? $detail : '')));
    }
}
