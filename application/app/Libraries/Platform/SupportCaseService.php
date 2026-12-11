<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

/**
 * Narrow support workflow over customer-created service requests.
 * It never reads assessment answers, evidence or other tenant content.
 */
final class SupportCaseService
{
    private const STATUSES = ['new', 'open', 'pending_customer', 'resolved', 'closed'];

    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function listCases(int $actorId, ?string $sessionToken, int $page = 1, int $perPage = 25, string $status = '', string $query = ''): array
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.view');
        $page = max(1, min($page, 100000));
        $perPage = max(1, min($perPage, 100));
        if ($status !== '' && ! in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Unsupported support case status.');
        }

        $builder = $this->db->table('service_requests sr')
            ->select('sr.id, sr.organisation_id, sr.service_type, sr.request_status, sr.created_at, o.display_name AS organisation_name, u.display_name AS requester_name, u.email AS requester_email')
            ->join('organisations o', 'o.id = sr.organisation_id')
            ->join('platform_users u', 'u.id = sr.requested_by_user_id')
            ->where('o.deleted_at', null);
        if ($status !== '') {
            $builder->where('sr.request_status', $status);
        }
        if ($query !== '') {
            $builder->groupStart()
                ->like('sr.service_type', $query)
                ->orLike('o.display_name', $query)
                ->orLike('u.email', $query)
                ->orWhere('sr.id', ctype_digit($query) ? (int) $query : -1)
                ->groupEnd();
        }
        $count = clone $builder;
        $total = (int) $count->countAllResults();
        $items = $builder->orderBy('sr.created_at', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return ['items' => $items, 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    public function getCase(int $actorId, ?string $sessionToken, int $caseId): array
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.view');
        $case = $this->db->table('service_requests sr')
            ->select('sr.id, sr.organisation_id, sr.service_type, sr.request_status, sr.description, sr.created_at, sr.updated_at, o.display_name AS organisation_name, u.display_name AS requester_name, u.email AS requester_email, sr.related_product_id')
            ->join('organisations o', 'o.id = sr.organisation_id')
            ->join('platform_users u', 'u.id = sr.requested_by_user_id')
            ->where('sr.id', $caseId)
            ->where('o.deleted_at', null)
            ->get()->getRowArray();
        if ($case === null) {
            throw new RuntimeException('Support case not found.');
        }

        $assignmentQuery = $this->db->table('support_case_assignments sca')
            ->select('sca.id, sca.assigned_to_user_id, pu.display_name AS assigned_to_name, sca.assigned_by_user_id, sca.assigned_at, sca.unassigned_at')
            ->join('platform_users pu', 'pu.id = sca.assigned_to_user_id')
            ->where('sca.service_request_id', $caseId)
            ->where('sca.organisation_id', (int) $case['organisation_id'])
            ->orderBy('sca.assigned_at', 'DESC')
            ->get();
        if ($assignmentQuery === false) {
            $error = $this->db->error();
            throw new RuntimeException('Support assignment history query failed: ' . ($error['message'] ?? 'unknown database error'));
        }
        $case['assignments'] = $assignmentQuery->getResultArray();

        return $case;
    }

    /** Return only eligible support agents; this directory is not a general user search. */
    public function listSupportAgents(int $actorId, ?string $sessionToken): array
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.manage');
        return $this->db->query(
            'SELECT DISTINCT u.id, u.display_name, u.email
             FROM platform_users u
             INNER JOIN platform_user_roles pur ON pur.user_id = u.id AND pur.revoked_at IS NULL
             INNER JOIN access_roles r ON r.id = pur.role_id AND r.role_key = ? AND r.scope_type = ?
             INNER JOIN platform_user_mfa m ON m.user_id = u.id
             WHERE u.account_status = ? AND u.deleted_at IS NULL
             ORDER BY u.display_name ASC, u.id ASC',
            ['support_agent', 'platform', 'active'],
        )->getResultArray();
    }

    /** Internal notes are visible only through the protected support API. */
    public function listInternalNotes(int $actorId, ?string $sessionToken, int $caseId): array
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.view');
        $case = $this->db->table('service_requests')->select('id, organisation_id')->where('id', $caseId)->get()->getRowArray();
        if ($case === null) {
            throw new RuntimeException('Support case not found.');
        }
        return $this->db->table('support_case_internal_notes n')
            ->select('n.id, n.body, n.created_at, n.author_user_id, u.display_name AS author_name')
            ->join('platform_users u', 'u.id = n.author_user_id')
            ->where('n.service_request_id', $caseId)
            ->where('n.organisation_id', (int) $case['organisation_id'])
            ->orderBy('n.created_at', 'ASC')->orderBy('n.id', 'ASC')->get()->getResultArray();
    }

    /** Append a plain-text, immutable internal note; never copy its content to audit metadata. */
    public function addInternalNote(int $actorId, ?string $sessionToken, int $caseId, string $body, ?string $ipAddress = null): int
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.manage');
        $body = trim($body);
        $length = mb_strlen($body, 'UTF-8');
        if ($length < 1 || $length > 4000) {
            throw new \InvalidArgumentException('Internal notes must contain between 1 and 4000 characters.');
        }
        $this->db->transBegin();
        try {
            $case = $this->lockCase($caseId);
            $now = date('Y-m-d H:i:s');
            $this->db->table('support_case_internal_notes')->insert([
                'service_request_id' => $caseId,
                'organisation_id' => (int) $case['organisation_id'],
                'author_user_id' => $actorId,
                'body' => $body,
                'created_at' => $now,
            ]);
            $noteId = (int) $this->db->insertID();
            $this->writeAudit($actorId, (int) $case['organisation_id'], 'support.case.internal_note_added', $caseId, [
                'note_id' => $noteId,
                'character_count' => $length,
            ], $ipAddress, $now);
            $this->commitOrFail();
            return $noteId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }


    /** Customer-visible conversation only; deliberately excludes internal notes. */
    public function listPublicMessages(int $actorId, ?string $sessionToken, int $caseId): array
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.view');
        $case = $this->db->table('service_requests')->select('id, organisation_id')->where('id', $caseId)->get()->getRowArray();
        if ($case === null) {
            throw new RuntimeException('Support case not found.');
        }
        return $this->db->table('support_case_messages m')
            ->select('m.id, m.author_user_id, m.author_type, m.body, m.created_at, u.display_name AS author_name')
            ->join('platform_users u', 'u.id = m.author_user_id')
            ->where('m.service_request_id', $caseId)
            ->where('m.organisation_id', (int) $case['organisation_id'])
            ->orderBy('m.created_at', 'ASC')->orderBy('m.id', 'ASC')
            ->get()->getResultArray();
    }

    /** Send a customer-visible reply. Internal notes remain a separate resource. */
    public function addPublicReply(int $actorId, ?string $sessionToken, int $caseId, string $body, ?string $ipAddress = null): int
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.manage');
        $body = trim($body);
        $length = mb_strlen($body, 'UTF-8');
        if ($length < 1 || $length > 4000) {
            throw new \InvalidArgumentException('Replies must contain between 1 and 4,000 characters.');
        }
        $this->db->transBegin();
        try {
            $case = $this->lockCase($caseId);
            if ($case['request_status'] === 'closed') {
                throw new \InvalidArgumentException('Closed support cases cannot receive replies.');
            }
            $now = date('Y-m-d H:i:s');
            $this->db->table('support_case_messages')->insert([
                'service_request_id' => $caseId,
                'organisation_id' => (int) $case['organisation_id'],
                'author_user_id' => $actorId,
                'author_type' => 'support',
                'body' => $body,
                'created_at' => $now,
            ]);
            $messageId = (int) $this->db->insertID();
            (new PlatformNotificationService($this->db))->notifySupportReply((int) $case['requested_by_user_id'], $caseId, $messageId, $now);
            if (in_array($case['request_status'], ['new', 'open', 'resolved'], true)) {
                $this->db->table('service_requests')->where('id', $caseId)
                    ->where('organisation_id', (int) $case['organisation_id'])
                    ->update(['request_status' => 'pending_customer', 'updated_at' => $now]);
            }
            $this->writeAudit($actorId, (int) $case['organisation_id'], 'support.case.public_reply_added', $caseId, [
                'message_id' => $messageId,
                'character_count' => $length,
            ], $ipAddress, $now);
            $this->commitOrFail();
            return $messageId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function assign(int $actorId, ?string $sessionToken, int $caseId, int $assigneeId, ?string $ipAddress = null): void
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.manage');
        $this->db->transBegin();
        try {
            $case = $this->lockCase($caseId);
            $assignee = $this->db->query(
                'SELECT u.id FROM platform_users u
                 INNER JOIN platform_user_roles pur ON pur.user_id = u.id AND pur.revoked_at IS NULL
                 INNER JOIN access_roles r ON r.id = pur.role_id AND r.role_key = ? AND r.scope_type = ?
                 INNER JOIN platform_user_mfa m ON m.user_id = u.id
                 WHERE u.id = ? AND u.account_status = ? AND u.deleted_at IS NULL
                 LIMIT 1 FOR UPDATE',
                ['support_agent', 'platform', $assigneeId, 'active'],
            )->getRowArray();
            if ($assignee === null) {
                throw new PlatformAccessDenied('The assignee must be an active MFA-enrolled support agent.');
            }

            $now = date('Y-m-d H:i:s');
            $this->db->table('support_case_assignments')
                ->where('service_request_id', $caseId)
                ->where('organisation_id', (int) $case['organisation_id'])
                ->where('unassigned_at', null)
                ->update(['unassigned_at' => $now]);
            $this->db->table('support_case_assignments')->insert([
                'service_request_id' => $caseId,
                'organisation_id' => (int) $case['organisation_id'],
                'assigned_to_user_id' => $assigneeId,
                'assigned_by_user_id' => $actorId,
                'assigned_at' => $now,
                'unassigned_at' => null,
            ]);
            $this->writeAudit($actorId, (int) $case['organisation_id'], 'support.case.assigned', $caseId, [
                'assigned_to_user_id' => $assigneeId,
            ], $ipAddress, $now);
            $this->commitOrFail();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function changeStatus(int $actorId, ?string $sessionToken, int $caseId, string $newStatus, ?string $ipAddress = null): void
    {
        $this->assertPermission($actorId, $sessionToken, 'support.cases.manage');
        $allowed = [
            'new' => ['open'],
            'open' => ['pending_customer', 'resolved'],
            'pending_customer' => ['open', 'resolved'],
            'resolved' => ['open', 'closed'],
            'closed' => [],
        ];
        $this->db->transBegin();
        try {
            $case = $this->lockCase($caseId);
            $current = (string) $case['request_status'];
            if (! in_array($newStatus, $allowed[$current] ?? [], true)) {
                throw new \InvalidArgumentException('The requested support case transition is not permitted.');
            }
            $now = date('Y-m-d H:i:s');
            $this->db->table('service_requests')->where('id', $caseId)
                ->where('organisation_id', (int) $case['organisation_id'])
                ->update(['request_status' => $newStatus, 'updated_at' => $now]);
            $this->writeAudit($actorId, (int) $case['organisation_id'], 'support.case.status_changed', $caseId, [
                'from' => $current,
                'to' => $newStatus,
            ], $ipAddress, $now);
            $this->commitOrFail();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function assertPermission(int $actorId, ?string $sessionToken, string $permission): void
    {
        (new PlatformPrivilegedAccessService($this->db))->assertPlatformPermission($actorId, $sessionToken, $permission);
    }

    private function lockCase(int $caseId): array
    {
        $case = $this->db->query(
            'SELECT id, organisation_id, requested_by_user_id, request_status FROM service_requests WHERE id = ? FOR UPDATE',
            [$caseId],
        )->getRowArray();
        if ($case === null) {
            throw new RuntimeException('Support case not found.');
        }
        return $case;
    }

    private function writeAudit(int $actorId, int $organisationId, string $event, int $caseId, array $metadata, ?string $ip, string $now): void
    {
        $this->db->table('audit_events')->insert([
            'organisation_id' => $organisationId,
            'actor_user_id' => $actorId,
            'event_key' => $event . '.' . bin2hex(random_bytes(8)),
            'subject_type' => 'service_request',
            'subject_id' => (string) $caseId,
            'ip_hash' => is_string($ip) && $ip !== '' ? hash('sha256', $ip) : null,
            'metadata_json' => json_encode(['event_type' => $event] + $metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => $now,
        ]);
    }

    private function commitOrFail(): void
    {
        if ($this->db->transStatus() === false) {
            throw new RuntimeException('The support case change could not be committed.');
        }
        $this->db->transCommit();
    }
}
