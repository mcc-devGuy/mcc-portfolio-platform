<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\PlatformAuthenticationService;
use App\Libraries\Platform\SupportCaseService;
use App\Libraries\Platform\PlatformAccessDenied;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class SupportCases extends BaseController
{
    private function actor(): array
    {
        $session = service('session');
        $userId = (new PlatformAuthenticationService(db_connect(), $session))->authenticatedUserId();
        $token = $session->get('platform_session_token');
        return [$userId, is_string($token) ? $token : null];
    }

    private function json(array $payload, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($payload);
    }

    private function service(): SupportCaseService
    {
        return new SupportCaseService(db_connect());
    }

    public function agents(): ResponseInterface
    {
        [$actorId, $token] = $this->actor();
        if ($actorId === null || $token === null) {
            return $this->json(['error' => 'forbidden'], 403);
        }
        try {
            return $this->json(['items' => $this->service()->listSupportAgents($actorId, $token)]);
        } catch (PlatformAccessDenied) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (Throwable $e) {
            log_message('error', 'Support agent directory failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function index(): ResponseInterface
    {
        [$actorId, $token] = $this->actor();
        if ($actorId === null || $token === null) {
            return $this->json(['error' => 'forbidden'], 403);
        }
        try {
            $page = filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
            $perPage = filter_var($this->request->getGet('per_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 25;
            return $this->json($this->service()->listCases(
                $actorId, $token, $page, $perPage,
                trim((string) $this->request->getGet('status')),
                trim((string) $this->request->getGet('q')),
            ));
        } catch (PlatformAccessDenied) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (InvalidArgumentException) {
            return $this->json(['error' => 'invalid_filter'], 400);
        } catch (Throwable $e) {
            log_message('error', 'Support case listing failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function show(int $caseId): ResponseInterface
    {
        [$actorId, $token] = $this->actor();
        if ($actorId === null || $token === null) {
            return $this->json(['error' => 'forbidden'], 403);
        }
        try {
            return $this->json($this->service()->getCase($actorId, $token, $caseId));
        } catch (PlatformAccessDenied) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (RuntimeException) {
            return $this->json(['error' => 'not_found'], 404);
        } catch (Throwable $e) {
            log_message('error', 'Support case detail failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }


    public function messages(int $caseId): ResponseInterface
    {
        [$actorId, $token] = $this->actor();
        if ($actorId === null || $token === null) {
            return $this->json(['error' => 'forbidden'], 403);
        }
        try {
            return $this->json(['items' => $this->service()->listPublicMessages($actorId, $token, $caseId)]);
        } catch (PlatformAccessDenied) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (RuntimeException) {
            return $this->json(['error' => 'not_found'], 404);
        } catch (Throwable $e) {
            log_message('error', 'Support public message listing failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function reply(int $caseId): ResponseInterface
    {
        [$actorId, $token] = $this->actor();
        if ($actorId === null || $token === null) {
            return $this->json(['error' => 'forbidden'], 403);
        }
        try {
            $body = $this->request->getPost('body');
            if (! is_string($body)) {
                return $this->json(['error' => 'invalid_message'], 400);
            }
            $id = $this->service()->addPublicReply($actorId, $token, $caseId, $body, $this->request->getIPAddress());
            return $this->json(['status' => 'created', 'message_id' => $id], 201);
        } catch (PlatformAccessDenied) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (InvalidArgumentException) {
            return $this->json(['error' => 'invalid_message_or_closed'], 400);
        } catch (RuntimeException) {
            return $this->json(['error' => 'not_found'], 404);
        } catch (Throwable $e) {
            log_message('error', 'Support public reply creation failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function notes(int $caseId): ResponseInterface
    {
        [$actorId, $token] = $this->actor();
        if ($actorId === null || $token === null) {
            return $this->json(['error' => 'forbidden'], 403);
        }
        try {
            return $this->json(['items' => $this->service()->listInternalNotes($actorId, $token, $caseId)]);
        } catch (PlatformAccessDenied) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (RuntimeException) {
            return $this->json(['error' => 'not_found'], 404);
        } catch (Throwable $e) {
            log_message('error', 'Support internal note listing failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function addNote(int $caseId): ResponseInterface
    {
        [$actorId, $token] = $this->actor();
        if ($actorId === null || $token === null) {
            return $this->json(['error' => 'forbidden'], 403);
        }
        try {
            $body = $this->request->getPost('body');
            if (! is_string($body)) {
                return $this->json(['error' => 'invalid_note'], 400);
            }
            $noteId = $this->service()->addInternalNote($actorId, $token, $caseId, $body, $this->request->getIPAddress());
            return $this->json(['status' => 'created', 'note_id' => $noteId], 201);
        } catch (PlatformAccessDenied) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (InvalidArgumentException) {
            return $this->json(['error' => 'invalid_note'], 400);
        } catch (RuntimeException) {
            return $this->json(['error' => 'not_found'], 404);
        } catch (Throwable $e) {
            log_message('error', 'Support internal note creation failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }

    public function assign(int $caseId): ResponseInterface
    {
        return $this->mutate($caseId, 'assign');
    }

    public function status(int $caseId): ResponseInterface
    {
        return $this->mutate($caseId, 'status');
    }

    private function mutate(int $caseId, string $operation): ResponseInterface
    {
        [$actorId, $token] = $this->actor();
        if ($actorId === null || $token === null) {
            return $this->json(['error' => 'forbidden'], 403);
        }
        try {
            if ($operation === 'assign') {
                $assignee = filter_var($this->request->getPost('assignee_user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($assignee === false) {
                    return $this->json(['error' => 'invalid_request'], 400);
                }
                $this->service()->assign($actorId, $token, $caseId, (int) $assignee, $this->request->getIPAddress());
                return $this->json(['status' => 'assigned'], 200);
            }
            $status = trim((string) $this->request->getPost('status'));
            $this->service()->changeStatus($actorId, $token, $caseId, $status, $this->request->getIPAddress());
            return $this->json(['status' => 'updated'], 200);
        } catch (PlatformAccessDenied) {
            return $this->json(['error' => 'forbidden'], 403);
        } catch (InvalidArgumentException) {
            return $this->json(['error' => 'invalid_transition'], 409);
        } catch (RuntimeException) {
            return $this->json(['error' => 'not_found_or_conflict'], 409);
        } catch (Throwable $e) {
            log_message('error', 'Support case mutation failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['error' => 'internal_error'], 500);
        }
    }
}
