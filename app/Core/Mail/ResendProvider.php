<?php

namespace Leantime\Core\Mail;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Delivers messages through Resend's HTTPS API.
 *
 * @see https://resend.com/docs/api-reference/emails/send-email
 *
 * Resend is used instead of SMTP because Railway blocks outbound SMTP on the Hobby plan.
 */
final class ResendProvider implements MailProvider
{
    public const DEFAULT_ENDPOINT = 'https://api.resend.com/emails';

    private ClientInterface $client;

    /**
     * @param  string  $apiKey  Resend API key
     * @param  string|null  $endpoint  override for a proxy or regional endpoint
     * @param  int  $timeoutSeconds  total request timeout
     * @param  ClientInterface|null  $client  injected for tests; a default client is built otherwise
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly ?string $endpoint = null,
        private readonly int $timeoutSeconds = 15,
        ?ClientInterface $client = null,
    ) {
        $this->client = $client ?? new Client([
            'timeout' => $this->timeoutSeconds,
            'connect_timeout' => min(5, $this->timeoutSeconds),
            'http_errors' => false,
        ]);
    }

    /**
     * @throws MailProviderException when Resend rejects the message or cannot be reached
     */
    public function send(MailMessage $message): void
    {
        try {
            $response = $this->client->request('POST', $this->endpoint ?? self::DEFAULT_ENDPOINT, [
                'headers' => [
                    'Authorization' => 'Bearer '.$this->apiKey,
                    'Accept' => 'application/json',
                ],
                'json' => $this->payload($message),
            ]);
        } catch (GuzzleException $e) {
            throw new MailProviderException('Resend request failed: '.$e->getMessage(), 0, $e);
        }

        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return;
        }

        $raw = (string) $response->getBody();
        $decoded = json_decode($raw, true);
        $reason = is_array($decoded) && isset($decoded['message']) && is_string($decoded['message'])
            ? $decoded['message']
            : $raw;

        throw new MailProviderException(sprintf(
            'Resend API returned %d: %s',
            $status,
            mb_substr(trim($reason), 0, 500)
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MailMessage $message): array
    {
        $payload = [
            'from' => self::formatAddress($message->from, $message->fromName),
            'to' => array_map(
                static fn (array $recipient): string => self::formatAddress($recipient['address'], $recipient['name']),
                $message->to
            ),
            'subject' => $message->subject,
            'html' => $message->html,
        ];

        if ($message->text !== '') {
            $payload['text'] = $message->text;
        }

        if ($message->attachments !== []) {
            $payload['attachments'] = array_map(
                static function (MailAttachment $attachment): array {
                    $entry = [
                        'filename' => $attachment->filename,
                        'content' => $attachment->content,
                    ];

                    if ($attachment->contentType !== '') {
                        $entry['content_type'] = $attachment->contentType;
                    }

                    // Inline images are referenced from the HTML as cid:<content_id>.
                    if ($attachment->contentId !== null) {
                        $entry['content_id'] = $attachment->contentId;
                    }

                    return $entry;
                },
                $message->attachments
            );
        }

        return $payload;
    }

    private static function formatAddress(string $address, string $name): string
    {
        return $name !== '' ? sprintf('%s <%s>', $name, $address) : $address;
    }
}
