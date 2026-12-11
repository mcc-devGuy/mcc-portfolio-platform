<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\PlatformAuthenticationService;
use RuntimeException;
use Throwable;

final class AccountSessions extends BaseController
{
    private function auth(): PlatformAuthenticationService
    {
        return new PlatformAuthenticationService(db_connect(), service('session'));
    }

    public function index()
    {
        $auth = $this->auth();
        $userId = $auth->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        return view('account/sessions', [
            'sessions' => $auth->listSessions($userId),
            'status' => (string) $this->request->getGet('status'),
        ]);
    }

    public function revoke(int $sessionId)
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $auth = $this->auth();
        $userId = $auth->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        try {
            if (! $auth->revokeSession($userId, $sessionId)) {
                return redirect()->to('/account/sessions?status=not-found');
            }
            return redirect()->to('/account/sessions?status=revoked');
        } catch (Throwable $e) {
            log_message('error', 'Session revocation failed: {message}', ['message' => $e->getMessage()]);
            return redirect()->to('/account/sessions?status=failed');
        }
    }

    public function revokeOthers()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $auth = $this->auth();
        $userId = $auth->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        try {
            $auth->revokeOtherSessions($userId);
            return redirect()->to('/account/sessions?status=others-revoked');
        } catch (Throwable $e) {
            log_message('error', 'Other-session revocation failed: {message}', ['message' => $e->getMessage()]);
            return redirect()->to('/account/sessions?status=failed');
        }
    }

    public function revokeAll()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $auth = $this->auth();
        $userId = $auth->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        try {
            $auth->revokeAllSessions($userId);
            return redirect()->to('/login?session=revoked');
        } catch (Throwable $e) {
            log_message('error', 'All-session revocation failed: {message}', ['message' => $e->getMessage()]);
            return redirect()->to('/account/sessions?status=failed');
        }
    }
}
