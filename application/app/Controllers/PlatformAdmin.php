<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\PlatformAdministrationService;
use App\Libraries\Platform\PlatformAuthenticationService;
use App\Libraries\Platform\PlatformPrivilegedAccessService;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Throwable;

final class PlatformAdmin extends BaseController
{
    private function currentUserId(): ?int
    {
        return (new PlatformAuthenticationService(db_connect(), service('session')))->authenticatedUserId();
    }

    private function json(array $payload, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($payload);
    }

    private function positiveInt(mixed $value, int $default = 1): int
    {
        $validated = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $validated === false ? $default : (int) $validated;
    }

    public function users(): ResponseInterface
    {
        if ($this->request->getMethod(true) !== 'GET') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }
        try {
            $result = (new PlatformAdministrationService(db_connect()))->listUsers(
                $this->positiveInt($this->request->getGet('page')),
                $this->positiveInt($this->request->getGet('per_page'), 25),
                trim((string) $this->request->getGet('q')),
                trim((string) $this->request->getGet('status')),
            );
            return $this->json($result);
        } catch (InvalidArgumentException $e) {
            return $this->json(['error' => 'invalid_filter'], 400);
        } catch (Throwable $e) {
            log_message('error', 'Platform user directory query failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function organisations(): ResponseInterface
    {
        if ($this->request->getMethod(true) !== 'GET') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }
        try {
            $result = (new PlatformAdministrationService(db_connect()))->listOrganisations(
                $this->positiveInt($this->request->getGet('page')),
                $this->positiveInt($this->request->getGet('per_page'), 25),
                trim((string) $this->request->getGet('q')),
                trim((string) $this->request->getGet('status')),
            );
            return $this->json($result);
        } catch (InvalidArgumentException $e) {
            return $this->json(['error' => 'invalid_filter'], 400);
        } catch (Throwable $e) {
            log_message('error', 'Platform organisation directory query failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function roles(): ResponseInterface
    {
        if ($this->request->getMethod(true) !== 'GET') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }
        try {
            return $this->json(['items' => (new PlatformAdministrationService(db_connect()))->listPlatformRoles()]);
        } catch (Throwable $e) {
            log_message('error', 'Platform role directory query failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function roleAssignments(): ResponseInterface
    {
        if ($this->request->getMethod(true) !== 'GET') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }
        $userId = filter_var($this->request->getGet('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) {
            return $this->json(['error' => 'invalid_request'], 400);
        }
        try {
            return $this->json(['items' => (new PlatformAdministrationService(db_connect()))->listRoleAssignments((int) $userId)]);
        } catch (Throwable $e) {
            log_message('error', 'Platform role assignment query failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function audit(): ResponseInterface
    {
        if ($this->request->getMethod(true) !== 'GET') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }
        try {
            return $this->json((new PlatformAdministrationService(db_connect()))->listAuditEvents(
                $this->positiveInt($this->request->getGet('page')),
                $this->positiveInt($this->request->getGet('per_page'), 50),
                trim((string) $this->request->getGet('event')),
                trim((string) $this->request->getGet('subject_type')),
            ));
        } catch (Throwable $e) {
            log_message('error', 'Platform audit query failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function assignRole(): ResponseInterface
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }
        $actorId = $this->currentUserId();
        $token = service('session')->get('platform_session_token');
        $targetId = filter_var($this->request->getPost('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $roleId = filter_var($this->request->getPost('role_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($actorId === null || ! is_string($token) || $targetId === false || $roleId === false) {
            return $this->json(['error' => 'invalid_request'], 400);
        }
        try {
            (new PlatformPrivilegedAccessService(db_connect()))->assignRole(
                $actorId, $token, (int) $targetId, (int) $roleId, $this->request->getIPAddress(),
            );
            return $this->json(['status' => 'assigned'], 201);
        } catch (\App\Libraries\Platform\PlatformAccessDenied $e) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (Throwable $e) {
            log_message('error', 'Platform role assignment failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'assignment_failed'], 409);
        }
    }

    public function revokeRole(): ResponseInterface
    {
        if ($this->request->getMethod(true) !== 'POST') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }
        $actorId = $this->currentUserId();
        $token = service('session')->get('platform_session_token');
        $targetId = filter_var($this->request->getPost('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $roleId = filter_var($this->request->getPost('role_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($actorId === null || ! is_string($token) || $targetId === false || $roleId === false) {
            return $this->json(['error' => 'invalid_request'], 400);
        }
        try {
            (new PlatformPrivilegedAccessService(db_connect()))->revokeRole(
                $actorId, $token, (int) $targetId, (int) $roleId, $this->request->getIPAddress(),
            );
            return $this->json(['status' => 'revoked']);
        } catch (\App\Libraries\Platform\PlatformAccessDenied $e) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (Throwable $e) {
            log_message('error', 'Platform role revocation failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'revocation_failed'], 409);
        }
    }
}
