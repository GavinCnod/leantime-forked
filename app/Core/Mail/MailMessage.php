<?php

namespace Leantime\Core\Mail;

/**
 * Transport-neutral view of a message, filled from the PHPMailer state Leantime has built.
 */
final class MailMessage
{
    /**
     * @param  array<int, array{address: string, name: string}>  $to
     * @param  array<int, MailAttachment>  $attachments
     */
    public function __construct(
        public readonly string $from,
        public readonly string $fromName,
        public readonly array $to,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $text,
        public readonly array $attachments = [],
    ) {}
}
