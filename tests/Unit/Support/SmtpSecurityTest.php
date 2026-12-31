<?php

namespace Pterodactyl\Tests\Unit\Support;

use Pterodactyl\Tests\TestCase;
use Pterodactyl\Support\SmtpSecurity;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

final class SmtpSecurityTest extends TestCase
{
    public function testLaravelTransportHonorsEnvironmentAndSettingsOverrides(): void
    {
        $base = config('mail.mailers.smtp');
        foreach ([
            ['tls', 587, true, false],
            ['tls', '465', true, true],
            ['ssl', 2465, true, true],
            ['TLS', 2525, true, false],
            [null, 465, true, true],
            ['', 2525, false, false],
            [null, 25, false, false],
        ] as [$mode, $port, $required, $implicit]) {
            $base = SmtpSecurity::configure(array_replace($base, [
                'host' => 'smtp.example.test',
                'port' => $port,
                'encryption' => $mode,
            ]));
            $transport = $this->app->make('mail.manager')->createSymfonyTransport($base);
            self::assertInstanceOf(EsmtpTransport::class, $transport);
            self::assertTrue($transport->isAutoTls());
            self::assertSame($required, $transport->isTlsRequired());
            self::assertSame($implicit, $transport->getStream()->isTLS());
        }
    }
}
