<?php

namespace Config;

use App\Filters\PlatformAuthFilter;
use App\Filters\PlatformSecurityHeaders;
use App\Filters\PlatformPrivilegedMfaFilter;
use App\Filters\PlatformRoleAuthorizationFilter;
use CodeIgniter\Config\Filters as BaseFilters;
use CodeIgniter\Filters\Cors;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\Filters\ForceHTTPS;
use CodeIgniter\Filters\Honeypot;
use CodeIgniter\Filters\InvalidChars;
use CodeIgniter\Filters\PageCache;
use CodeIgniter\Filters\PerformanceMetrics;
use CodeIgniter\Filters\SecureHeaders;

class Filters extends BaseFilters
{
    public array $aliases = [
        'csrf' => CSRF::class,
        'toolbar' => DebugToolbar::class,
        'honeypot' => Honeypot::class,
        'invalidchars' => InvalidChars::class,
        'secureheaders' => SecureHeaders::class,
        'cors' => Cors::class,
        'forcehttps' => ForceHTTPS::class,
        'pagecache' => PageCache::class,
        'performance' => PerformanceMetrics::class,
        'platformAuth' => PlatformAuthFilter::class,
        'platformSecurityHeaders' => PlatformSecurityHeaders::class,
        'platformPrivilegedMfa' => PlatformPrivilegedMfaFilter::class,
        'platformRoleAuthorization' => PlatformRoleAuthorizationFilter::class,
    ];

    public array $required = [
        'before' => [
            'forcehttps',
            'pagecache',
        ],
        'after' => [
            'pagecache',
            'performance',
            'toolbar',
        ],
    ];

    public array $globals = [
        'before' => [],
        'after' => [
            'platformSecurityHeaders',
        ],
    ];

    public array $methods = [];

    public array $filters = [
        'platformAuth' => [
            'before' => ['account/*', 'workspace/*', 'platform-admin/*', 'support/*'],
        ],
        'platformPrivilegedMfa' => [
            'before' => ['platform-admin/*', 'support/*'],
        ],
        'platformRoleAuthorization' => [
            'before' => ['platform-admin/*', 'support/*'],
        ],
    ];
}
