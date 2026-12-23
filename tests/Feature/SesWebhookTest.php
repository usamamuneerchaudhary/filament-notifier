<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\DataProvider;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class SesWebhookTest extends UserTestCase
{
    private const TOPIC = 'arn:aws:sns:us-east-1:123456789012:ses-events';

    private const CERTIFICATE_URL = 'https://sns.us-east-1.amazonaws.com/SimpleNotificationService-0a1b2c.pem';

    private OpenSSLAsymmetricKey $key;

    private string $certificate = '';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['notifier.webhooks.ses.topic_arns' => [self::TOPIC]]);

        $this->key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $this->key);
        openssl_x509_export(openssl_csr_sign($request, null, $this->key, 1), $this->certificate);
    }

    public function test_it_marks_a_notification_delivered(): void
    {
        Http::fake([self::CERTIFICATE_URL => Http::response($this->certificate)]);
        $notification = $this->notification();

        $this->webhook()->assertOk()->assertJsonPath('processed', 1);

        $this->assertSame(NotificationStatus::Delivered->value, $notification->fresh()->status);
    }

    public function test_it_rejects_every_topic_until_one_is_allowed(): void
    {
        Http::fake();
        config(['notifier.webhooks.ses.topic_arns' => []]);
        $notification = $this->notification();

        $this->webhook()->assertForbidden();

        $this->assertSame(NotificationStatus::Sent->value, $notification->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_it_rejects_another_accounts_topic(): void
    {
        Http::fake();

        $this->webhook(['TopicArn' => 'arn:aws:sns:us-east-1:999999999999:attacker'])->assertForbidden();

        Http::assertNothingSent();
    }

    #[DataProvider('untrustedCertificateUrls')]
    public function test_it_never_fetches_an_untrusted_certificate_url(string $url): void
    {
        Http::fake();

        $this->webhook(['SigningCertURL' => $url])->assertForbidden();

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function untrustedCertificateUrls(): array
    {
        return [
            'another host' => ['https://evil.example/SimpleNotificationService-0a1b2c.pem'],
            'an S3 bucket named sns' => ['https://sns.s3.amazonaws.com/SimpleNotificationService-0a1b2c.pem'],
            'a regional S3 bucket named sns' => ['https://sns.s3-us-west-2.amazonaws.com/SimpleNotificationService-0a1b2c.pem'],
            'another path' => ['https://sns.us-east-1.amazonaws.com/anything.pem'],
            'a query string' => ['https://sns.us-east-1.amazonaws.com/SimpleNotificationService-0a1b2c.pem?x=1'],
            'plain http' => ['http://sns.us-east-1.amazonaws.com/SimpleNotificationService-0a1b2c.pem'],
        ];
    }

    public function test_it_rejects_a_forged_signature(): void
    {
        Http::fake([self::CERTIFICATE_URL => Http::response($this->certificate)]);

        $this->webhook(['Signature' => base64_encode('forged')])->assertForbidden();
    }

    public function test_it_rejects_fields_that_are_not_strings(): void
    {
        Http::fake();

        $this->webhook(['SigningCertURL' => ['x']])->assertForbidden();
    }

    public function test_a_failed_certificate_download_is_retried_on_the_next_webhook(): void
    {
        Http::fakeSequence(self::CERTIFICATE_URL)->push('Service Unavailable', 503)->push($this->certificate);
        $notification = $this->notification();

        $this->webhook()->assertServerError();
        $this->webhook()->assertOk();

        $this->assertSame(NotificationStatus::Delivered->value, $notification->fresh()->status);
    }

    public function test_a_downloaded_certificate_is_reused(): void
    {
        Http::fake([self::CERTIFICATE_URL => Http::response($this->certificate)]);
        $this->notification();

        $this->webhook()->assertOk();
        $this->webhook()->assertOk();

        Http::assertSentCount(1);
    }

    public function test_it_limits_how_many_certificates_it_downloads(): void
    {
        Http::fake(['sns.us-east-1.amazonaws.com/*' => Http::response('Not found', 404)]);

        foreach (range(1, 12) as $number) {
            $response = $this->webhook(['SigningCertURL' => "https://sns.us-east-1.amazonaws.com/SimpleNotificationService-{$number}.pem"]);
        }

        $response->assertTooManyRequests();
        Http::assertSentCount(10);
    }

    public function test_it_confirms_a_subscription_to_an_allowed_topic(): void
    {
        $subscribeUrl = 'https://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription&Token=abc';
        Http::fake([
            self::CERTIFICATE_URL => Http::response($this->certificate),
            'sns.us-east-1.amazonaws.com/?Action=*' => Http::response('<ok/>'),
        ]);

        $this->webhook(['Type' => 'SubscriptionConfirmation', 'SubscribeURL' => $subscribeUrl, 'Token' => 'abc'])->assertOk();

        Http::assertSent(fn ($request): bool => $request->url() === $subscribeUrl);
    }

    /**
     * Post an SNS message signed with the test key. Overrides are applied before signing, except the signature.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function webhook(array $overrides = []): TestResponse
    {
        $message = array_merge([
            'Type' => 'Notification',
            'MessageId' => 'sns-1',
            'TopicArn' => self::TOPIC,
            'Timestamp' => '2026-12-01T10:00:00.000Z',
            'Message' => json_encode(['eventType' => 'Delivery', 'mail' => ['messageId' => 'ses-1']]),
            'SignatureVersion' => '2',
            'SigningCertURL' => self::CERTIFICATE_URL,
        ], $overrides);

        $signed = '';
        foreach (['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'] as $field) {
            if (isset($message[$field])) {
                $signed .= "{$field}\n{$message[$field]}\n";
            }
        }

        openssl_sign($signed, $signature, $this->key, OPENSSL_ALGO_SHA256);
        $message['Signature'] ??= base64_encode($signature);

        return $this->call('POST', '/notifier/webhooks/ses', server: ['CONTENT_TYPE' => 'text/plain'], content: json_encode($message));
    }

    private function notification(): Notification
    {
        $event = $this->makeEvent();

        return Notification::create([
            'notification_template_id' => $this->makeTemplate($event)->id,
            'user_id' => $this->makeUser()->id,
            'channel' => 'email',
            'event_key' => $event->key,
            'content' => 'Your order shipped',
            'status' => NotificationStatus::Sent->value,
            'provider_message_id' => 'ses-1',
        ]);
    }
}
