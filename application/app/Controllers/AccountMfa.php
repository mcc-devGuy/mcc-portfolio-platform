<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\PlatformAuthenticationService;
use App\Libraries\Platform\PlatformMfaService;
use Throwable;

final class AccountMfa extends BaseController
{
    private function auth(): PlatformAuthenticationService
    {
        return new PlatformAuthenticationService(db_connect(), service('session'));
    }

    private function mfa(): PlatformMfaService
    {
        return new PlatformMfaService(db_connect(), service('session'));
    }

    public function index()
    {
        $userId = $this->auth()->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        $codes = service('session')->get('platform_mfa_recovery_display');
        service('session')->remove('platform_mfa_recovery_display');
        return view('account/mfa', [
            'enabled' => $this->mfa()->isEnabled($userId),
            'setup' => service('session')->get('platform_mfa_setup'),
            'recoveryCodes' => is_array($codes) ? $codes : [],
            'status' => (string) $this->request->getGet('status'),
            'error' => (string) $this->request->getGet('error'),
        ]);
    }

    public function setup()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $userId = $this->auth()->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        try {
            $user = db_connect()->table('platform_users')->select('email')
                ->where('id', $userId)->get()->getRowArray();
            $setup = $this->mfa()->beginSetup($userId, (string) ($user['email'] ?? 'account'));
            return view('account/mfa', [
                'enabled' => false,
                'setup' => ['secret' => $setup['secret'], 'created_at' => time()],
                'otpauthUri' => $setup['otpauth_uri'],
                'recoveryCodes' => [],
            ]);
        } catch (Throwable $e) {
            log_message('warning', 'MFA setup could not start: {message}', ['message' => $e->getMessage()]);
            return redirect()->to('/account/mfa?error=setup');
        }
    }

    public function confirm()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $userId = $this->auth()->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        $code = trim((string) $this->request->getPost('code'));
        try {
            $codes = $this->mfa()->confirmSetup($userId, $code);
            service('session')->set('platform_mfa_recovery_display', $codes);
            return redirect()->to('/account/mfa?status=enabled');
        } catch (Throwable $e) {
            log_message('warning', 'MFA confirmation failed: {message}', ['message' => $e->getMessage()]);
            return redirect()->to('/account/mfa?error=confirm');
        }
    }

    public function disable()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $userId = $this->auth()->authenticatedUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        if ($this->mfa()->disable($userId, trim((string) $this->request->getPost('code')))) {
            return redirect()->to('/account/mfa?status=disabled');
        }
        return redirect()->to('/account/mfa?error=disable');
    }

    public function challenge()
    {
        $mfa = $this->mfa();
        if (! $mfa->hasPendingLoginChallenge()) {
            return redirect()->to('/login');
        }
        if ($this->request->getMethod(true) !== 'POST') {
            return view('auth/mfa_challenge');
        }
        $code = trim((string) $this->request->getPost('code'));
        if ($mfa->completeLoginChallenge($code)) {
            return redirect()->to('/');
        }
        return view('auth/mfa_challenge', ['error' => 'The code is invalid, expired, or temporarily locked. Try again or use a recovery code.']);
    }
}
