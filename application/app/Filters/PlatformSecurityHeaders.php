<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class PlatformSecurityHeaders implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->setHeader('X-Content-Type-Options', 'nosniff');
        $response->setHeader('X-Frame-Options', 'DENY');
        $response->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->setHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->setHeader('X-Permitted-Cross-Domain-Policies', 'none');

        // Report-only first: enforce a CSP only after staging has verified
        // every page and provider flow against the policy.
        $response->setHeader(
            'Content-Security-Policy-Report-Only',
            "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; "
            . "form-action 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: https:; font-src 'self' data:; connect-src 'self'",
        );

        $path = trim($request->getUri()->getPath(), '/');
        if ($path === 'login' || $path === 'register' || $path === 'forgot-password'
            || $path === 'reset-password' || $path === 'verify-email'
            || str_starts_with($path, 'account/') || str_starts_with($path, 'workspace/')
            || str_starts_with($path, 'auth/external/') || $path === 'mfa/challenge') {
            $response->setHeader('Cache-Control', 'private, no-store, max-age=0, must-revalidate');
            $response->setHeader('Pragma', 'no-cache');
            $response->setHeader('Expires', '0');
        }

        return $response;
    }
}
