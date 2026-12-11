<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

final class Cookie extends BaseConfig
{
    public string $prefix = '';
    public int|string $expires = 0;
    public string $path = '/';

    // Empty domain deliberately creates a host-only cookie for apps.mc-carney.com.
    // Never set this to .mc-carney.com or another parent-domain value.
    public string $domain = '';

    public bool $secure = true;
    public bool $httponly = true;
    public string $samesite = 'Lax';
    public bool $raw = false;
}
