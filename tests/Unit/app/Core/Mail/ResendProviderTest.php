<?php

declare(strict_types=1);

namespace Unit\app\Core\Mail;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Leantime\Core\Mail\MailAttachment;
use Leantime\Core\Mail\MailMessage;
use Leantime\Core\Mail\MailProviderException;
use Leantime\Core\Mail\ResendProvider;
use Unit\TestCase;

final class ResendProviderTest extends TestCase
{
    public function test_posts_the_message_to_resend(): void
    {
        $history = [];
        $provider = $this->provider(new Response(200, [], '{"id":"abc"}'), $history);

        $provider->send($this->message());

        $this->assertCount(1, $history);
        $request = $history[0]['request'];

        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.resend.com/emails', (string) $request->getUri());
        $this->assertSame('Bearer re_test', $request->getHeaderLine('Authorization'));

        $payload = json_decode((string) $request->getBody(), true);

        $this->assertSame('Leantime <no-reply@example.com>', $payload['from']);
        $this->assertSame(['user@example.com'], $payload['to']);
        $this->assertSame('Hello', $payload['subject']);
        $this->assertSame('<p>Hi</p>', $payload['html']);
        $this->assertSame('Hi', $payload['text']);
    }

    public function test_maps_inline_images_to_content_id(): void
    {
        $history = [];
        $provider = $this->provider(new Response(200, [], '{"id":"abc"}'), $history);

        $provider->send($this->message());

        $payload = json_decode((string) $history[0]['request']->getBody(), true);

        $this->assertCount(1, $payload['attachments']);
        $this->assertSame('logo.png', $payload['attachments'][0]['filename']);
        $this->assertSame('companylogo', $payload['attachments'][0]['content_id']);
        $this->assertSame('image/png', $payload['attachments'][0]['content_type']);
        $this->assertSame(base64_encode('png-bytes'), $payload['attachments'][0]['content']);
    }

    public function test_reports_provider_rejection(): void
    {
        $history = [];
        $provider = $this->provider(
            new Response(422, [], '{"statusCode":422,"message":"Invalid `from` field"}'),
            $history
        );

        try {
            $provider->send($this->message());
            $this->fail('Expected a MailProviderException');
        } catch (MailProviderException $e) {
            $this->assertStringContainsString('422', $e->getMessage());
            $this->assertStringContainsString('Invalid `from` field', $e->getMessage());
        }
    }

    public function test_reports_network_failure(): void
    {
        $history = [];
        $provider = $this->provider(
            new ConnectException('Connection timed out', new Request('POST', 'https://api.resend.com/emails')),
            $history
        );

        try {
            $provider->send($this->message());
            $this->fail('Expected a MailProviderException');
        } catch (MailProviderException $e) {
            $this->assertStringContainsString('Resend request failed', $e->getMessage());
            $this->assertStringContainsString('Connection timed out', $e->getMessage());
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $history
     */
    private function provider(Response|\Throwable $result, array &$history): ResendProvider
    {
        $stack = HandlerStack::create(new MockHandler([$result]));
        $stack->push(Middleware::history($history));

        return new ResendProvider(
            're_test',
            null,
            5,
            new Client(['handler' => $stack, 'http_errors' => false])
        );
    }

    private function message(): MailMessage
    {
        return new MailMessage(
            from: 'no-reply@example.com',
            fromName: 'Leantime',
            to: [['address' => 'user@example.com', 'name' => '']],
            subject: 'Hello',
            html: '<p>Hi</p>',
            text: 'Hi',
            attachments: [
                new MailAttachment('logo.png', base64_encode('png-bytes'), 'image/png', 'companylogo'),
            ],
        );
    }
}
