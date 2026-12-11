<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\Platform\PlatformAuthenticationService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Requires the exact active browser session to have completed MFA. */
final class PlatformPrivilegedMfaFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = new PlatformAuthenticationService(db_connect(), service('session'));
        if ($auth->authenticatedUserId() === null) {
            return redirect()->to('/login');
        }
        if (! $auth->currentSessionHasMfa()) {
            return redirect()->to('/account/mfa');
        }
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
