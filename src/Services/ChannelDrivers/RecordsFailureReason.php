<?php

namespace Usamamuneerchaudhary\Notifier\Services\ChannelDrivers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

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
     * Replace a secret URL, such as a webhook URL whose path is its token, before a message is stored or logged.
     * Every URL on the same host is replaced, because HTTP clients can reformat the URL they report.
     */
    protected function redact(string $message, ?string $secret, string $label = '[webhook URL]'): string
    {
        if ($secret === null || $secret === '') {
            return $message;
        }

        $message = str_replace($secret, $label, $message);
        $host = parse_url($secret, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return $message;
        }

        return preg_replace('~https?://(?:[^\s/@]*@)?'.preg_quote($host, '~').'[^\s"\'<>]*~i', $label, $message) ?? $message;
    }

    /**
     * Record a provider's error response. JSON bodies give their message; other bodies,
     * such as Slack's "channel_not_found" or a proxy's HTML error page, are kept as
     * plain text (up to 200 characters).
     */
    protected function failWithResponse(string $provider, Response $response): bool
    {
        $detail = $response->json('message') ?? $response->json('error.message') ?? null;

        if (! is_string($detail) && $response->json() === null) {
            $detail = Str::limit($this->plainText($response->body()), 200, '');
        }

        return $this->failWith(trim("{$provider} returned HTTP {$response->status()}. ".(is_string($detail) ? $detail : '')));
    }

    /**
     * Remove extra whitespace and, when the body is markup, its tags, CSS and scripts.
     */
    private function plainText(string $body): string
    {
        if (str_starts_with(ltrim($body), '<')) {
            $body = preg_replace('~<(script|style)\b.*?</\1\s*>~is', ' ', $body) ?? $body;
            $body = strip_tags(str_replace('<', ' <', $body));
        }

        return Str::squish($body);
    }
}
