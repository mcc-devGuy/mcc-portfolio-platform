<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Session\Handlers\BaseHandler;
use CodeIgniter\Session\Handlers\FileHandler;

final class Session extends BaseConfig
{
    /** @var class-string<BaseHandler> */
    public string $driver = FileHandler::class;

    // Keep the cookie host-only; do not share authentication cookies with sibling hosts.
    public string $cookieName = '__Host-mcc_session';
    public int $expiration = 7200;
    public string $savePath = WRITEPATH . 'session';
    public bool $matchIP = false;
    public int $timeToUpdate = 300;
    public bool $regenerateDestroy = false;
    public ?string $DBGroup = null;
    public int $lockRetryInterval = 100_000;
    public int $lockMaxRetries = 300;
}
