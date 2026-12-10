<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

/**
 * Immutable tenant context. Construct this only from the authenticated
 * principal and a server-side membership lookup, never request input alone.
 */
final class TenantContext
{
    public function __construct(
        public readonly int $userId,
        public readonly int $organisationId,
    ) {
        if ($userId < 1 || $organisationId < 1) {
            throw new \\InvalidArgumentException('A valid user and organisation are required.');
        }
    }
}
