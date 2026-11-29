<?php

namespace Leantime\Core\Mail;

use Illuminate\Support\Facades\Log;
use Leantime\Core\Configuration\Environment;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Chooses the PHPMailer transport used by Mailer.
 *
 * Returns null unless LEAN_EMAIL_HTTP_PROVIDER and LEAN_EMAIL_HTTP_API_KEY are set, so an
 * installation without the new variables keeps upstream behaviour (php mail() or SMTP).
 * SMTP always wins: LEAN_EMAIL_USE_SMTP=true bypasses the HTTP transport entirely.
 *
 * The variables are read directly from the process environment rather than through
 * Environment, so this fork-only feature adds no properties to the upstream config classes.
 */
final class HttpTransport
{
    public static function create(Environment $config): ?PHPMailer
    {
        if (filter_var($config->useSMTP, FILTER_VALIDATE_BOOLEAN) === true) {
            return null;
        }

        $providerName = strtolower(self::env('LEAN_EMAIL_HTTP_PROVIDER'));
        $apiKey = self::env('LEAN_EMAIL_HTTP_API_KEY');

        if ($providerName === '') {
            return null;
        }

        if ($apiKey === '') {
            Log::warning('LEAN_EMAIL_HTTP_PROVIDER is set but LEAN_EMAIL_HTTP_API_KEY is empty; falling back to php mail().');

            return null;
        }

        $provider = match ($providerName) {
            'resend' => new ResendProvider($apiKey, self::env('LEAN_EMAIL_HTTP_ENDPOINT') ?: null),
            default => null,
        };

        if ($provider === null) {
            Log::warning('Unknown LEAN_EMAIL_HTTP_PROVIDER, falling back to php mail().', [
                'provider' => $providerName,
            ]);

            return null;
        }

        return new PhpMailerHttpTransport($provider);
    }

    private static function env(string $name): string
    {
        $value = getenv($name);

        if ($value === false) {
            $value = $_ENV[$name] ?? $_SERVER[$name] ?? '';
        }

        return is_string($value) ? trim($value) : '';
    }
}
