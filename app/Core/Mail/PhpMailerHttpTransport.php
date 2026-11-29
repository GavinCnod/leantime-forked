<?php

namespace Leantime\Core\Mail;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * PHPMailer transport that hands the finished message to an HTTPS mail provider.
 *
 * Mailer builds a PHPMailer instance and calls isMail(); overriding mailSend() swaps only the
 * delivery step. The body template, hook dispatch and error logging stay upstream code, so
 * provider failures surface through the same ErrorInfo/Log::error path as php mail() failures.
 */
final class PhpMailerHttpTransport extends PHPMailer
{
    /** Refuse to load attachments larger than this into memory. */
    private const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly MailProvider $provider)
    {
        parent::__construct(false);
    }

    /**
     * Send the message through the HTTP provider.
     *
     * @param  string  $header  MIME header built by PHPMailer (unused)
     * @param  string  $body  MIME body built by PHPMailer (unused; the provider gets HTML/text)
     * @return bool
     *
     * @throws PHPMailerException when the provider rejects the message
     */
    protected function mailSend($header, $body)
    {
        try {
            $this->provider->send($this->buildMessage());
        } catch (MailProviderException $e) {
            throw new PHPMailerException('[mail:http] '.$e->getMessage(), self::STOP_CRITICAL, $e);
        }

        return true;
    }

    private function buildMessage(): MailMessage
    {
        $recipients = [];
        foreach ($this->getToAddresses() as $address) {
            if (! is_array($address)) {
                continue;
            }

            $recipients[] = [
                'address' => (string) ($address[0] ?? ''),
                'name' => (string) ($address[1] ?? ''),
            ];
        }

        return new MailMessage(
            from: (string) $this->From,
            fromName: (string) $this->FromName,
            to: $recipients,
            subject: (string) $this->Subject,
            html: (string) $this->Body,
            text: (string) $this->AltBody,
            attachments: $this->buildAttachments(),
        );
    }

    /**
     * @return array<int, MailAttachment>
     *
     * @throws PHPMailerException when an attachment is too large to load
     */
    private function buildAttachments(): array
    {
        $attachments = [];

        foreach ($this->getAttachments() as $attachment) {
            if (! is_array($attachment)) {
                continue;
            }

            $content = $this->attachmentContent($attachment);
            if ($content === null) {
                continue;
            }

            $disposition = (string) ($attachment[6] ?? 'attachment');
            $contentId = (string) ($attachment[7] ?? '');

            $attachments[] = new MailAttachment(
                filename: (string) ($attachment[1] ?? 'attachment'),
                content: base64_encode($content),
                contentType: (string) ($attachment[4] ?? 'application/octet-stream'),
                contentId: $disposition === 'inline' && $contentId !== '' ? $contentId : null,
            );
        }

        return $attachments;
    }

    /**
     * Read an attachment as raw bytes. PHPMailer stores [0 => path|string, 5 => isString].
     *
     * @param  array<int, mixed>  $attachment
     *
     * @throws PHPMailerException when the file is larger than the transport allows
     */
    private function attachmentContent(array $attachment): ?string
    {
        if ((bool) ($attachment[5] ?? false)) {
            return (string) ($attachment[0] ?? '');
        }

        $path = (string) ($attachment[0] ?? '');
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            return null;
        }

        if ((int) filesize($path) > self::MAX_ATTACHMENT_BYTES) {
            throw new PHPMailerException(
                'Attachment exceeds the 10 MB HTTP transport limit: '.$path,
                self::STOP_CRITICAL
            );
        }

        $content = file_get_contents($path);

        return $content === false ? null : $content;
    }
}
