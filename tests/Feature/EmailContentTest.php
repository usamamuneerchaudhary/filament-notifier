<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Models\NotificationSetting;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class EmailContentTest extends UserTestCase
{
    public function test_a_plain_text_template_escapes_values_in_the_html_part(): void
    {
        $email = $this->sendEmail('Hi {{name}}', ['name' => '<a href="https://evil.example">Verify</a>']);

        $this->assertStringContainsString('&lt;a href=', $email->getHtmlBody());
        $this->assertStringNotContainsString('<a ', $email->getHtmlBody());
        $this->assertStringNotContainsString('/notifier/track/click/', $email->getHtmlBody());
        $this->assertSame('Hi <a href="https://evil.example">Verify</a>', $email->getTextBody());
    }

    public function test_a_plain_text_template_keeps_its_line_breaks_and_open_tracking(): void
    {
        $email = $this->sendEmail("Hi {{name}},\n\nThanks & bye");

        $this->assertStringContainsString("Hi Jane Doe,<br />\n<br />\nThanks &amp; bye", $email->getHtmlBody());
        $this->assertStringContainsString('/notifier/track/open/', $email->getHtmlBody());
        $this->assertSame("Hi Jane Doe,\n\nThanks & bye", $email->getTextBody());
    }

    public function test_a_plain_text_template_is_sent_without_html_when_open_tracking_is_off(): void
    {
        NotificationSetting::set('analytics', ['enabled' => true, 'track_opens' => false, 'track_clicks' => true], 'analytics');

        $email = $this->sendEmail('Hi {{name}}', ['name' => '<b>Jane</b>']);

        $this->assertNull($email->getHtmlBody());
        $this->assertSame('Hi <b>Jane</b>', $email->getTextBody());
    }

    public function test_an_html_template_is_sent_as_html_with_tracked_links(): void
    {
        $email = $this->sendEmail('<p>Hi {{name}} <a href="https://example.com/a">a</a></p>', ['name' => '<b>Jane</b>']);

        $this->assertStringContainsString('<p>Hi &lt;b&gt;Jane&lt;/b&gt; <a href="https://app.test/notifier/track/click/', $email->getHtmlBody());
    }

    public function test_trusted_html_in_a_plain_template_makes_the_email_html_and_still_escapes_other_values(): void
    {
        $email = $this->sendEmail('{{{body}}} {{footer}} {{name}}', [
            'body' => '<p>Trusted</p>',
            'footer' => new HtmlString('<em>Footer</em>'),
            'name' => '<b>Jane</b>',
        ]);

        $this->assertStringContainsString('<p>Trusted</p> <em>Footer</em> &lt;b&gt;Jane&lt;/b&gt;', $email->getHtmlBody());
    }

    public function test_a_fallback_does_not_inherit_the_format_of_the_failed_email(): void
    {
        $this->makeChannel('email');
        $this->makeChannel('sms');
        $this->makeTemplate($this->makeEvent('order.shipped', ['channels' => ['email'], 'fallback.email' => 'sms']));

        Notifier::sendNow($this->makeUser(['email' => '']), 'order.shipped', ['order' => 5]);

        $fallback = Notification::where('channel', 'sms')->firstOrFail();

        $this->assertSame(['order', 'tracking_token'], array_keys($fallback->data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sendEmail(string $content, array $data = []): Email
    {
        $this->makeChannel('email');
        $this->makeTemplate($this->makeEvent(), $content);

        Notifier::sendNow($this->makeUser(), 'order.shipped', $data);

        return app('mailer')->getSymfonyTransport()->messages()->firstOrFail()->getOriginalMessage();
    }
}
