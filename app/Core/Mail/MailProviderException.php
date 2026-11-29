<?php

namespace Leantime\Core\Mail;

/**
 * A message could not be delivered through an HTTP mail provider.
 *
 * PhpMailerHttpTransport converts this into a PHPMailer exception, so the existing send()
 * error handling in Mailer (log + false return) keeps working unchanged.
 */
final class MailProviderException extends \RuntimeException {}
