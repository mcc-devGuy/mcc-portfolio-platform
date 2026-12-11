<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\PlatformAuthenticationService;
use CodeIgniter\HTTP\RedirectResponse;

final class Auth extends BaseController
{
    private function auth(): PlatformAuthenticationService
    {
        return new PlatformAuthenticationService(db_connect(), service('session'));
    }

    public function register()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return view('auth/register');
        }
        $rules = [
            'display_name' => 'required|min_length[2]|max_length[160]',
            'email' => 'required|valid_email|max_length[254]',
            'password' => 'required|min_length[12]|max_length[1024]',
        ];
        if (! $this->validate($rules)) {
            return view('auth/register', ['errors' => $this->validator->getErrors()]);
        }
        try {
            $token = $this->auth()->register(
                (string) $this->request->getPost('email'),
                (string) $this->request->getPost('display_name'),
                (string) $this->request->getPost('password'),
            );
            if ($token !== '') {
                $this->sendTokenEmail(
                    (string) $this->request->getPost('email'),
                    'Verify your McCarney account',
                    'auth/verify-email',
                    $token,
                );
            }
        } catch (\InvalidArgumentException $e) {
            return view('auth/register', ['errors' => ['registration' => $e->getMessage()]]);
        }
        return view('auth/message', ['message' => 'If registration can be completed, an email with the next step will be sent.']);
    }

    public function verifyEmail()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return view('auth/verify_email', ['token' => (string) $this->request->getGet('token')]);
        }

        $token = (string) $this->request->getPost('token');
        $verified = $this->auth()->verifyEmail($token);
        return view('auth/message', ['message' => $verified
            ? 'Your email address is verified. You can now sign in.'
            : 'This verification link is invalid or has expired.']);
    }

    public function login()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return view('auth/login', [
                'externalProviders' => $this->externalProviders(),
                'externalError' => in_array((string) $this->request->getGet('external'), ['failed', 'unavailable'], true),
            ]);
        }
        $email = (string) $this->request->getPost('email');
        $password = (string) $this->request->getPost('password');
        if ($this->auth()->login($email, $password, (string) $this->request->getIPAddress())) {
            $mfa = new \App\Libraries\Platform\PlatformMfaService(db_connect(), service('session'));
            return redirect()->to($mfa->hasPendingLoginChallenge() ? '/mfa/challenge' : '/');
        }
        return view('auth/login', [
            'error' => 'Sign-in failed. Check your details, verify your email, or try again later.',
            'externalProviders' => $this->externalProviders(),
        ]);
    }

    public function logout()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->response->setStatusCode(405);
        }
        $this->auth()->logout();
        return redirect()->to('/');
    }

    public function forgotPassword()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return view('auth/forgot_password');
        }
        $email = (string) $this->request->getPost('email');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $token = $this->auth()->requestPasswordReset($email);
            if ($token !== '') {
                $this->sendTokenEmail($email, 'Reset your McCarney password', 'auth/reset-password', $token);
            }
        }
        return view('auth/message', ['message' => 'If an active account matches that address, password-reset instructions will be sent.']);
    }

    public function resetPassword()
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return view('auth/reset_password', ['token' => (string) $this->request->getGet('token')]);
        }
        $token = (string) $this->request->getPost('token');
        $password = (string) $this->request->getPost('password');
        if ($this->auth()->resetPassword($token, $password)) {
            return view('auth/message', ['message' => 'Your password has been updated. Please sign in again.']);
        }
        return view('auth/reset_password', ['token' => $token, 'error' => 'The reset link is invalid, expired, or the password does not meet the requirements.']);
    }

    /** @return list<array{key:string,label:string,enabled:bool}> */
    private function externalProviders(): array
    {
        $config = config(\Config\FederatedIdentity::class);
        $labels = ['google' => 'Google', 'microsoft' => 'Microsoft'];
        $providers = [];
        foreach ($config->providers as $key => $settings) {
            if (isset($labels[$key])) {
                $providers[] = [
                    'key' => $key,
                    'label' => $labels[$key],
                    'enabled' => (bool) ($settings['enabled'] ?? false),
                ];
            }
        }
        return $providers;
    }

    private function sendTokenEmail(string $email, string $subject, string $path, string $token): void
    {
        $base = rtrim((string) env('app.baseURL'), '/');
        if ($base === '') {
            return;
        }
        $url = $base . '/' . $path . '?token=' . rawurlencode($token);
        $mailer = service('email');
        $mailer->setTo($email);
        $mailer->setSubject($subject);
        $mailer->setMessage('Use this one-time link within the stated validity period: ' . $url);
        $mailer->send();
        $mailer->clear(true);
    }
}
