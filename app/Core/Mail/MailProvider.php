<?php

namespace Leantime\Core\Mail;

/**
 * Delivers a composed message through one email provider's HTTPS API.
 *
 * Implementations are transport adapters only: they receive a fully built message and either
 * hand it to the provider or fail. Building the body, hooks and logging stay in Mailer.
 */
interface MailProvider
{
    /**
     * @throws MailProviderException when the provider rejects the message or cannot be reached
     */
    public function send(MailMessage $message): void;
}
