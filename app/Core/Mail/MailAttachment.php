<?php

namespace Leantime\Core\Mail;

/**
 * One file attached to an outgoing message.
 *
 * Inline images carry the content id their `cid:` reference in the HTML points to; regular
 * attachments leave it null. Content is already base64 encoded for the provider payload.
 */
final class MailAttachment
{
    public function __construct(
        public readonly string $filename,
        public readonly string $content,
        public readonly string $contentType,
        public readonly ?string $contentId = null,
    ) {}
}
