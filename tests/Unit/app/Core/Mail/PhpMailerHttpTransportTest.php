<?php

declare(strict_types=1);

namespace Unit\app\Core\Mail;

use Leantime\Core\Mail\MailMessage;
use Leantime\Core\Mail\MailProvider;
use Leantime\Core\Mail\MailProviderException;
use Leantime\Core\Mail\PhpMailerHttpTransport;
use Unit\TestCase;

final class PhpMailerHttpTransportTest extends TestCase
{
    public function test_hands_the_phpmailer_message_to_the_provider(): void
    {
        $logo = $this->temporaryLogo();

        try {
            $provider = $this->recordingProvider();
            $transport = new PhpMailerHttpTransport($provider);

            $transport->setFrom('no-reply@example.com', 'Leantime');
            $transport->addAddress('user@example.com', 'User');
            $transport->Subject = 'Hello';
            $transport->Body = '<p>Hi <img src="cid:companylogo"></p>';
            $transport->AltBody = 'Hi';
            $transport->addEmbeddedImage($logo, 'companylogo');

            $this->assertTrue($transport->send());
        } finally {
            @unlink($logo);
        }

        $message = $provider->message;
        $this->assertInstanceOf(MailMessage::class, $message);
        $this->assertSame('no-reply@example.com', $message->from);
        $this->assertSame('Leantime', $message->fromName);
        $this->assertSame([['address' => 'user@example.com', 'name' => 'User']], $message->to);
        $this->assertSame('Hello', $message->subject);
        $this->assertStringContainsString('cid:companylogo', $message->html);
        $this->assertSame('Hi', $message->text);

        $this->assertCount(1, $message->attachments);
        $this->assertSame('companylogo', $message->attachments[0]->contentId);
        $this->assertSame(base64_encode('png-bytes'), $message->attachments[0]->content);
    }

    public function test_provider_failure_returns_false_and_sets_error_info(): void
    {
        $provider = $this->recordingProvider();
        $provider->failure = new MailProviderException('Resend API returned 422: bad address');

        $transport = new PhpMailerHttpTransport($provider);
        $transport->setFrom('no-reply@example.com', 'Leantime');
        $transport->addAddress('user@example.com');
        $transport->Subject = 'Hello';
        $transport->Body = '<p>Hi</p>';

        // PHPMailer is constructed with exceptions disabled, so send() returns false and the
        // message ends up in ErrorInfo — the path Mailer already logs.
        $this->assertFalse($transport->send());
        $this->assertStringContainsString('[mail:http] Resend API returned 422', $transport->ErrorInfo);
    }

    private function recordingProvider(): RecordingMailProvider
    {
        return new RecordingMailProvider;
    }

    private function temporaryLogo(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lt-logo');
        file_put_contents($path, 'png-bytes');

        return $path;
    }
}

/**
 * Captures the message handed over by the transport, or fails on demand.
 */
final class RecordingMailProvider implements MailProvider
{
    public ?MailMessage $message = null;

    public ?MailProviderException $failure = null;

    public function send(MailMessage $message): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->message = $message;
    }
}
