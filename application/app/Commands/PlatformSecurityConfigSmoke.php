<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Cookie as CookieConfig;
use Config\Security as SecurityConfig;
use Config\Session as SessionConfig;
use RuntimeException;

final class PlatformSecurityConfigSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:security-config-smoke';
    protected $description = 'Verify secure host-only session cookie and session-based CSRF defaults.';
    protected $usage = 'platform:security-config-smoke';

    public function run(array $params)
    {
        $cookie = config(CookieConfig::class);
        $session = config(SessionConfig::class);
        $security = config(SecurityConfig::class);

        $checks = [
            'HTTPS-only cookies' => $cookie->secure === true,
            'Host-only cookie scope' => $cookie->domain === '',
            'Root cookie path' => $cookie->path === '/',
            'SameSite=Lax' => strtolower($cookie->samesite) === 'lax',
            'HttpOnly default' => $cookie->httponly === true,
            'Dedicated platform session cookie' => $session->cookieName === '__Host-mcc_session',
            'Session-based CSRF protection' => $security->csrfProtection === 'session',
            'Writable session storage path configured' => $session->savePath !== '',
        ];

        foreach ($checks as $label => $passed) {
            if (! $passed) {
                throw new RuntimeException('Security configuration check failed: ' . $label);
            }
            CLI::write('PASS ' . $label, 'green');
        }

        CLI::write('Platform security configuration smoke test passed.', 'green');
    }
}
