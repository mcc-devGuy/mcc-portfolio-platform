<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\PlatformAuthenticationService;
use App\Libraries\Platform\WorkspaceLifecycleService;
use Throwable;

final class Workspace extends BaseController
{
    private function auth(): PlatformAuthenticationService
    {
        return new PlatformAuthenticationService(db_connect(), service('session'));
    }

    private function lifecycle(): WorkspaceLifecycleService
    {
        return new WorkspaceLifecycleService(db_connect());
    }

    private function requireUserId(): ?int
    {
        return $this->auth()->authenticatedUserId();
    }

    public function personal()
    {
        $userId = $this->requireUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        if ($this->request->getMethod(true) === 'POST') {
            try {
                $user = db_connect()->table('platform_users')->select('display_name')
                    ->where('id', $userId)->get()->getRowArray();
                $name = trim((string) $this->request->getPost('display_name'));
                if ($name === '') {
                    $name = (string) ($user['display_name'] ?? 'Personal workspace');
                }
                $organisationId = $this->lifecycle()->ensurePersonalWorkspace(
                    $userId,
                    $name,
                    (string) ($this->request->getPost('country') ?: 'DE'),
                    (string) ($this->request->getPost('locale') ?: 'de'),
                );
                return view('auth/message', ['message' => 'Your personal workspace is ready (workspace #' . $organisationId . ').']);
            } catch (Throwable $e) {
                log_message('error', 'Personal workspace provisioning failed: {message}', ['message' => $e->getMessage()]);
                return view('auth/message', ['message' => 'The workspace could not be created. Please try again or contact support.']);
            }
        }

        return view('workspace/personal');
    }

    public function business()
    {
        $userId = $this->requireUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        if ($this->request->getMethod(true) !== 'POST') {
            return view('workspace/business');
        }

        $rules = [
            'legal_name' => 'required|min_length[2]|max_length[200]',
            'display_name' => 'required|min_length[2]|max_length[200]',
            'country' => 'required|exact_length[2]',
            'locale' => 'required|in_list[de,en]',
        ];
        if (! $this->validate($rules)) {
            return view('workspace/business', ['errors' => $this->validator->getErrors()]);
        }

        try {
            $id = $this->lifecycle()->createBusinessWorkspace(
                $userId,
                (string) $this->request->getPost('legal_name'),
                (string) $this->request->getPost('display_name'),
                (string) $this->request->getPost('country'),
                (string) $this->request->getPost('locale'),
            );
            return view('auth/message', ['message' => 'Your business workspace has been created (workspace #' . $id . ').']);
        } catch (Throwable $e) {
            log_message('error', 'Business workspace provisioning failed: {message}', ['message' => $e->getMessage()]);
            return view('auth/message', ['message' => 'The business workspace could not be created. Please check the details and try again.']);
        }
    }

    public function invite()
    {
        $userId = $this->requireUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        if ($this->request->getMethod(true) !== 'POST') {
            return view('workspace/invite');
        }

        $rules = [
            'organisation_id' => 'required|is_natural_no_zero',
            'email' => 'required|valid_email|max_length[254]',
            'role' => 'required|in_list[organisation_member,organisation_admin]',
        ];
        if (! $this->validate($rules)) {
            return view('workspace/invite', ['errors' => $this->validator->getErrors()]);
        }

        try {
            $email = mb_strtolower(trim((string) $this->request->getPost('email')), 'UTF-8');
            $token = $this->lifecycle()->issueInvitation(
                $userId,
                (int) $this->request->getPost('organisation_id'),
                $email,
                (string) $this->request->getPost('role'),
            );
            $base = rtrim((string) env('app.baseURL'), '/');
            if ($base !== '') {
                $mailer = service('email');
                $mailer->setTo($email);
                $mailer->setSubject('You are invited to a McCarney workspace');
                $mailer->setMessage('Sign in to your McCarney account, then accept this invitation: '
                    . $base . '/workspace/invitation/accept?token=' . rawurlencode($token));
                $mailer->send();
                $mailer->clear(true);
            }
            return view('auth/message', ['message' => 'If the invitation was accepted for delivery, an invitation email will be sent.']);
        } catch (Throwable $e) {
            log_message('error', 'Workspace invitation failed: {message}', ['message' => $e->getMessage()]);
            return view('auth/message', ['message' => 'The invitation could not be created. Check your workspace access and try again.']);
        }
    }

    public function acceptInvitation()
    {
        $userId = $this->requireUserId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        $token = $this->request->getMethod(true) === 'POST'
            ? (string) $this->request->getPost('token')
            : (string) $this->request->getGet('token');

        if ($this->request->getMethod(true) !== 'POST') {
            return view('workspace/accept_invitation', ['token' => $token]);
        }

        $accepted = $this->lifecycle()->acceptInvitation($userId, $token);
        return view('auth/message', ['message' => $accepted
            ? 'You have joined the workspace. Its access permissions are now available to your account.'
            : 'This invitation is invalid, expired, revoked, already used, or was sent to a different email address.']);
    }
}
