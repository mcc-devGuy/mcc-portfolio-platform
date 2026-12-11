<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\Platform\PlatformAuthenticationService;
use App\Libraries\Platform\PlatformPrivilegedAccessService;
use App\Libraries\Platform\PlatformAccessDenied;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Enforces a resource-specific platform permission after authentication and MFA.
 * Unknown privileged resources are denied by default.
 */
final class PlatformRoleAuthorizationFilter implements FilterInterface
{
    private const RESOURCE_PERMISSIONS = [
        'platform-admin' => [
            'console' => 'platform.users.manage',
            'roles' => 'platform.roles.manage',
            'users' => 'platform.users.manage',
            'organisations' => 'platform.organisations.view',
            'products' => 'platform.products.manage',
            'audit' => 'platform.audit.view',
            'settings' => 'platform.settings.manage',
        ],
        'support' => [
            'console' => 'support.cases.view',
            'agents' => 'support.cases.manage',
            'cases' => 'support.cases.view',
            'accounts' => 'support.accounts.assist',
            'audit' => 'support.audit.view',
        ],
    ];

    public static function resolvePermission(string $path, string $method): ?string
    {
        $segments = array_values(array_filter(
            explode('/', trim($path, '/')),
            static fn (string $segment): bool => $segment !== '',
        ));
        $area = $segments[0] ?? '';
        $resource = $segments[1] ?? '';
        $permission = self::RESOURCE_PERMISSIONS[$area][$resource] ?? null;
        if ($area === 'support' && $resource === 'cases'
            && ! in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            $permission = 'support.cases.manage';
        }
        return $permission;
    }

    public function before(RequestInterface $request, $arguments = null)
    {
        $permission = self::resolvePermission(
            $request->getUri()->getPath(),
            $request->getMethod(),
        );

        if (! is_string($permission)) {
            return service('response')->setStatusCode(403)->setBody('Forbidden');
        }

        $auth = new PlatformAuthenticationService(db_connect(), service('session'));
        $userId = $auth->authenticatedUserId();
        $token = service('session')->get('platform_session_token');
        if ($userId === null || ! is_string($token)) {
            return service('response')->setStatusCode(403)->setBody('Forbidden');
        }

        try {
            (new PlatformPrivilegedAccessService(db_connect()))
                ->assertPlatformPermission($userId, $token, $permission);
        } catch (PlatformAccessDenied) {
            return service('response')->setStatusCode(403)->setBody('Forbidden');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
