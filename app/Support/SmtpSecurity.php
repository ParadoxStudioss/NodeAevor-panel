<?php

namespace Pterodactyl\Support;

final class SmtpSecurity
{
    /**
     * Laravel's Symfony transport reads scheme and require_tls, not the
     * legacy encryption key saved by the settings form and environment CLI.
     */
    public static function configure(array $smtp): array
    {
        $mode = strtolower(trim((string) ($smtp['encryption'] ?? '')));
        $implicit = (int) $smtp['port'] === 465 || in_array($mode, ['ssl', 'smtps'], true);
        $smtp['scheme'] = $implicit ? 'smtps' : 'smtp';
        $smtp['auto_tls'] = true;
        $smtp['require_tls'] = $implicit || !in_array($mode, ['', 'none'], true);

        return $smtp;
    }
}
