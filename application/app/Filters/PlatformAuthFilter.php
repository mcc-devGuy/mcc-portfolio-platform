<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\Platform\PlatformAuthenticationService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class PlatformAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = new PlatformAuthenticationService(db_connect(), service('session'));
        if ($auth->authenticatedUserId() !== null) {
            return null;
        }

        // Do not preserve arbitrary return URLs. A fixed local destination
        // avoids creating an open-redirect parameter at the login boundary.
        return redirect()->to('/login')->with('auth_required', true);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
