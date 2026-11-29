<?php

declare(strict_types=1);

namespace Unit\app\Core\Mail;

use Leantime\Core\Configuration\Environment;
use Leantime\Core\Mail\HttpTransport;
use Leantime\Core\Mail\PhpMailerHttpTransport;
use Unit\TestCase;

final class HttpTransportTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('LEAN_EMAIL_HTTP_PROVIDER');
        putenv('LEAN_EMAIL_HTTP_API_KEY');
        putenv('LEAN_EMAIL_HTTP_ENDPOINT');

        parent::tearDown();
    }

    public function test_returns_null_without_configuration(): void
    {
        $this->assertNull(HttpTransport::create(new Environment));
    }

    public function test_returns_null_when_api_key_is_missing(): void
    {
        putenv('LEAN_EMAIL_HTTP_PROVIDER=resend');

        $this->assertNull(HttpTransport::create(new Environment));
    }

    public function test_builds_the_resend_transport(): void
    {
        putenv('LEAN_EMAIL_HTTP_PROVIDER=resend');
        putenv('LEAN_EMAIL_HTTP_API_KEY=re_test');

        $this->assertInstanceOf(PhpMailerHttpTransport::class, HttpTransport::create(new Environment));
    }

    public function test_smtp_takes_precedence(): void
    {
        putenv('LEAN_EMAIL_HTTP_PROVIDER=resend');
        putenv('LEAN_EMAIL_HTTP_API_KEY=re_test');

        $config = new Environment;
        $config->useSMTP = true;

        $this->assertNull(HttpTransport::create($config));
    }

    public function test_unknown_provider_falls_back_to_upstream_behaviour(): void
    {
        putenv('LEAN_EMAIL_HTTP_PROVIDER=unknown');
        putenv('LEAN_EMAIL_HTTP_API_KEY=re_test');

        $this->assertNull(HttpTransport::create(new Environment));
    }
}
