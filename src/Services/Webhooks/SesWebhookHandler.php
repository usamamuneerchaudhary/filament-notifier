<?php

namespace Usamamuneerchaudhary\Notifier\Services\Webhooks;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use OpenSSLAsymmetricKey;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Services\ThrottledLogger;

/**
 * Amazon SES events delivered through an SNS HTTP(S) subscription.
 *
 * Any AWS account can sign a valid SNS message, so only topics in `webhooks.ses.topic_arns` are accepted.
 */
class SesWebhookHandler implements WebhookHandler
{
    protected const MAX_CERTIFICATE_DOWNLOADS_PER_MINUTE = 10;

    /**
     * Check the topic, the certificate URL and the signature, in that order, so nothing is downloaded
     * for a topic that is not allowed.
     */
    public function verify(Request $request): bool
    {
        $message = $this->payload($request);

        if ($message === null || ! $this->isTopicAllowed($message)) {
            return false;
        }

        $certificateUrl = (string) ($message['SigningCertURL'] ?? '');
        $signature = base64_decode((string) ($message['Signature'] ?? ''), true);

        if ($signature === false || ! $this->isTrustedCertificateUrl($certificateUrl)) {
            return false;
        }

        $stringToSign = $this->stringToSign($message);
        if ($stringToSign === null) {
            return false;
        }

        $publicKey = $this->publicKey($certificateUrl);
        if ($publicKey === null) {
            return false;
        }

        $algorithm = ($message['SignatureVersion'] ?? '1') === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;

        return openssl_verify($stringToSign, $signature, $publicKey, $algorithm) === 1;
    }

    public function acknowledge(Request $request): bool
    {
        $message = $this->payload($request);

        if ($message === null || ($message['Type'] ?? null) !== 'SubscriptionConfirmation') {
            return false;
        }

        $subscribeUrl = (string) ($message['SubscribeURL'] ?? '');

        if ($this->isSnsUrl($subscribeUrl)) {
            Http::connectTimeout(3)->timeout(10)->get($subscribeUrl);
        }

        return true;
    }

    public function parse(Request $request): array
    {
        $message = $this->payload($request);

        if ($message === null || ($message['Type'] ?? null) !== 'Notification') {
            return [];
        }

        $event = json_decode((string) ($message['Message'] ?? ''), true);
        if (! is_array($event)) {
            return [];
        }

        $messageId = (string) data_get($event, 'mail.messageId', '');
        if ($messageId === '') {
            return [];
        }

        $type = $event['eventType'] ?? $event['notificationType'] ?? null;

        [$status, $error] = match ($type) {
            'Delivery' => [NotificationStatus::Delivered, null],
            'Bounce' => data_get($event, 'bounce.bounceType') === 'Permanent'
                ? [NotificationStatus::Bounced, (string) data_get($event, 'bounce.bouncedRecipients.0.diagnosticCode', 'Permanent bounce')]
                : [null, null],
            'Complaint' => [NotificationStatus::Complained, null],
            default => [null, null],
        };

        if ($status === null) {
            return [];
        }

        $timestamp = $message['Timestamp'] ?? null;

        return [new DeliveryReport($messageId, $status, $error ?: null, is_string($timestamp) ? Carbon::parse($timestamp) : null)];
    }

    /**
     * SNS posts JSON with a text/plain content type, so decode the raw body.
     * Every SNS field is a string; anything else is dropped.
     *
     * @return array<string, string>|null
     */
    protected function payload(Request $request): ?array
    {
        $decoded = json_decode($request->getContent(), true);

        return is_array($decoded) ? array_filter($decoded, 'is_string') : null;
    }

    /**
     * The certificate's public key, or null when it is not a certificate. A valid certificate is cached for a day.
     * Throws on a server error, so SNS retries the webhook, and stops with a 429 after too many downloads.
     *
     * @throws RequestException
     */
    protected function publicKey(string $certificateUrl): ?OpenSSLAsymmetricKey
    {
        $cacheKey = 'notifier:sns_certificate:'.md5($certificateUrl);
        $cached = Cache::get($cacheKey);
        $publicKey = is_string($cached) ? openssl_pkey_get_public($cached) : false;

        if ($publicKey !== false) {
            return $publicKey;
        }

        abort_unless(RateLimiter::attempt('notifier:sns_certificate_downloads', self::MAX_CERTIFICATE_DOWNLOADS_PER_MINUTE, fn (): bool => true), 429);

        $response = Http::connectTimeout(3)->timeout(10)->withoutRedirecting()->get($certificateUrl)->throwIfServerError();
        $publicKey = $response->successful() ? openssl_pkey_get_public($response->body()) : false;

        if ($publicKey === false) {
            return null;
        }

        Cache::put($cacheKey, $response->body(), now()->addDay());

        return $publicKey;
    }

    /**
     * Whether the message comes from a topic in the allow list. An empty list rejects everything.
     *
     * @param  array<string, string>  $message
     */
    protected function isTopicAllowed(array $message): bool
    {
        $allowed = array_filter((array) config('notifier.webhooks.ses.topic_arns', []));

        if ($allowed === []) {
            ThrottledLogger::log('warning', 'ses-topics-missing', 'Rejected an SES webhook because notifier.webhooks.ses.topic_arns is empty. Add your SNS topic ARN to accept it.');

            return false;
        }

        return in_array($message['TopicArn'] ?? null, $allowed, true);
    }

    /**
     * Whether the URL is where SNS publishes its signing certificates.
     */
    protected function isTrustedCertificateUrl(string $url): bool
    {
        return $this->isSnsUrl($url)
            && parse_url($url, PHP_URL_QUERY) === null
            && preg_match('~^/SimpleNotificationService-[0-9a-f]+\.pem$~D', (string) parse_url($url, PHP_URL_PATH)) === 1;
    }

    /**
     * Whether the URL is on a regional SNS endpoint. The region is matched strictly because
     * hosts such as sns.s3.amazonaws.com belong to other AWS services.
     */
    protected function isSnsUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && preg_match('/^sns\.[a-z]{2,4}(-[a-z]+)+-\d{1,2}\.amazonaws\.com(\.cn)?$/iD', $parts['host'] ?? '') === 1;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function stringToSign(array $message): ?string
    {
        $keys = match ($message['Type'] ?? null) {
            'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
            'SubscriptionConfirmation', 'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
            default => null,
        };

        if ($keys === null) {
            return null;
        }

        $string = '';
        foreach ($keys as $key) {
            if (isset($message[$key])) {
                $string .= $key."\n".$message[$key]."\n";
            }
        }

        return $string;
    }
}
