<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Customer-facing support requests. Every read and write is scoped to an
 * active organisation membership and the authenticated requesting user.
 */
final class CustomerSupportService
{
    private const TYPES = ['general', 'product_support', 'billing', 'account'];

    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function listWorkspaces(int $userId): array
    {
        return $this->db->table('organisation_memberships m')
            ->select('o.id, o.display_name, o.organisation_type')
            ->join('organisations o', 'o.id = m.organisation_id')
            ->where('m.user_id', $userId)
            ->where('m.membership_status', 'active')
            ->where('o.organisation_status', 'active')
            ->where('o.deleted_at', null)
            ->orderBy('o.display_name', 'ASC')
            ->get()->getResultArray();
    }

    public function createRequest(int $userId, int $organisationId, string $type, string $description, ?string $ipAddress = null): int
    {
        $type = trim($type);
        $description = trim($description);
        $length = mb_strlen($description, 'UTF-8');
        if (! in_array($type, self::TYPES, true) || $length < 10 || $length > 5000) {
            throw new InvalidArgumentException('Choose a valid request type and provide 10 to 5,000 characters.');
        }

        $membership = $this->activeMembership($userId, $organisationId);
        if ($membership === null) {
            throw new PlatformAccessDenied('An active workspace membership is required.');
        }

        // Basic application-level abuse control. Infrastructure rate limiting
        // remains a separate production release requirement.
        $recent = $this->db->table('service_requests')
            ->where('requested_by_user_id', $userId)
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 3600))
            ->countAllResults();
        if ($recent >= 5) {
            throw new PlatformAccessDenied('The support request limit has been reached.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $this->db->table('service_requests')->insert([
                'organisation_id' => $organisationId,
                'requested_by_user_id' => $userId,
                'related_product_id' => null,
                'related_assessment_id' => null,
                'service_type' => $type,
                'request_status' => 'new',
                'description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $requestId = (int) $this->db->insertID();
            $this->db->table('audit_events')->insert([
                'organisation_id' => $organisationId,
                'actor_user_id' => $userId,
                'event_key' => 'customer.support_request_created.' . bin2hex(random_bytes(8)),
                'subject_type' => 'service_request',
                'subject_id' => (string) $requestId,
                'ip_hash' => is_string($ipAddress) && $ipAddress !== '' ? hash('sha256', $ipAddress) : null,
                'metadata_json' => json_encode(['event_type' => 'customer.support_request_created', 'service_type' => $type], JSON_THROW_ON_ERROR),
                'occurred_at' => $now,
            ]);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The support request could not be saved.');
            }
            $this->db->transCommit();
            return $requestId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function listMyRequests(int $userId, int $limit = 50): array
    {
        $workspaces = $this->listWorkspaces($userId);
        $organisationIds = array_map(static fn (array $row): int => (int) $row['id'], $workspaces);
        if ($organisationIds === []) {
            return [];
        }

        return $this->db->table('service_requests sr')
            ->select('sr.id, sr.organisation_id, sr.service_type, sr.request_status, sr.created_at, sr.updated_at, o.display_name AS workspace_name')
            ->join('organisations o', 'o.id = sr.organisation_id')
            ->where('sr.requested_by_user_id', $userId)
            ->whereIn('sr.organisation_id', $organisationIds)
            ->where('o.deleted_at', null)
            ->orderBy('sr.created_at', 'DESC')
            ->limit(max(1, min($limit, 100)))
            ->get()->getResultArray();
    }

    public function getMyRequest(int $userId, int $requestId): array
    {
        $workspaces = $this->listWorkspaces($userId);
        $organisationIds = array_map(static fn (array $row): int => (int) $row['id'], $workspaces);
        if ($organisationIds === []) {
            throw new RuntimeException('Support request not found.');
        }

        $request = $this->db->table('service_requests sr')
            ->select('sr.id, sr.organisation_id, sr.service_type, sr.request_status, sr.description, sr.created_at, sr.updated_at, o.display_name AS workspace_name')
            ->join('organisations o', 'o.id = sr.organisation_id')
            ->where('sr.id', $requestId)
            ->where('sr.requested_by_user_id', $userId)
            ->whereIn('sr.organisation_id', $organisationIds)
            ->where('o.deleted_at', null)
            ->get()->getRowArray();
        if ($request === null) {
            throw new RuntimeException('Support request not found.');
        }
        return $request;
    }


    /** List only customer-visible conversation messages for a request the user owns. */
    public function listMyMessages(int $userId, int $requestId): array
    {
        $case = $this->ownedActiveCase($userId, $requestId);
        return $this->db->table('support_case_messages m')
            ->select('m.id, m.author_user_id, m.author_type, m.body, m.created_at, u.display_name AS author_name')
            ->join('platform_users u', 'u.id = m.author_user_id')
            ->where('m.service_request_id', $requestId)
            ->where('m.organisation_id', (int) $case['organisation_id'])
            ->orderBy('m.created_at', 'ASC')->orderBy('m.id', 'ASC')
            ->get()->getResultArray();
    }

    /** Append a customer-visible message; internal notes are stored elsewhere and never returned here. */
    public function addMyMessage(int $userId, int $requestId, string $body, ?string $ipAddress = null): int
    {
        $body = trim($body);
        $length = mb_strlen($body, 'UTF-8');
        if ($length < 1 || $length > 4000) {
            throw new InvalidArgumentException('Messages must contain between 1 and 4,000 characters.');
        }

        $recent = $this->db->table('support_case_messages')
            ->where('author_user_id', $userId)
            ->where('author_type', 'customer')
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 3600))
            ->countAllResults();
        if ($recent >= 20) {
            throw new PlatformAccessDenied('The message limit has been reached.');
        }

        $this->db->transBegin();
        try {
            $case = $this->ownedActiveCase($userId, $requestId, true);
            if ($case['request_status'] === 'closed') {
                throw new InvalidArgumentException('Closed support requests cannot receive new messages.');
            }
            $now = date('Y-m-d H:i:s');
            $this->db->table('support_case_messages')->insert([
                'service_request_id' => $requestId,
                'organisation_id' => (int) $case['organisation_id'],
                'author_user_id' => $userId,
                'author_type' => 'customer',
                'body' => $body,
                'created_at' => $now,
            ]);
            $messageId = (int) $this->db->insertID();
            if (in_array($case['request_status'], ['new', 'pending_customer', 'resolved'], true)) {
                $this->db->table('service_requests')->where('id', $requestId)
                    ->where('organisation_id', (int) $case['organisation_id'])
                    ->update(['request_status' => 'open', 'updated_at' => $now]);
            }
            $this->db->table('audit_events')->insert([
                'organisation_id' => (int) $case['organisation_id'],
                'actor_user_id' => $userId,
                'event_key' => 'customer.support_message_created.' . bin2hex(random_bytes(8)),
                'subject_type' => 'service_request',
                'subject_id' => (string) $requestId,
                'ip_hash' => is_string($ipAddress) && $ipAddress !== '' ? hash('sha256', $ipAddress) : null,
                'metadata_json' => json_encode(['event_type' => 'customer.support_message_created', 'message_id' => $messageId, 'character_count' => $length], JSON_THROW_ON_ERROR),
                'occurred_at' => $now,
            ]);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The support message could not be saved.');
            }
            $this->db->transCommit();
            return $messageId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function ownedActiveCase(int $userId, int $requestId, bool $lock = false): array
    {
        $builder = $this->db->table('service_requests sr')
            ->select('sr.id, sr.organisation_id, sr.request_status')
            ->join('organisation_memberships m', 'm.organisation_id = sr.organisation_id AND m.user_id = sr.requested_by_user_id')
            ->join('organisations o', 'o.id = sr.organisation_id')
            ->where('sr.id', $requestId)
            ->where('sr.requested_by_user_id', $userId)
            ->where('m.user_id', $userId)
            ->where('m.membership_status', 'active')
            ->where('o.organisation_status', 'active')
            ->where('o.deleted_at', null);
        $case = $builder->get()->getRowArray();
        if ($case === null) {
            throw new RuntimeException('Support request not found.');
        }
        if ($lock) {
            $case = $this->db->query(
                'SELECT sr.id, sr.organisation_id, sr.request_status
                 FROM service_requests sr
                 INNER JOIN organisation_memberships m ON m.organisation_id = sr.organisation_id AND m.user_id = sr.requested_by_user_id
                 INNER JOIN organisations o ON o.id = sr.organisation_id
                 WHERE sr.id = ? AND sr.requested_by_user_id = ? AND m.user_id = ?
                   AND m.membership_status = ? AND o.organisation_status = ? AND o.deleted_at IS NULL
                 FOR UPDATE',
                [$requestId, $userId, $userId, 'active', 'active'],
            )->getRowArray();
            if ($case === null) {
                throw new RuntimeException('Support request not found.');
            }
        }
        return $case;
    }

    private function activeMembership(int $userId, int $organisationId): ?array
    {
        return $this->db->table('organisation_memberships m')
            ->select('m.id')
            ->join('organisations o', 'o.id = m.organisation_id')
            ->where('m.user_id', $userId)
            ->where('m.organisation_id', $organisationId)
            ->where('m.membership_status', 'active')
            ->where('o.organisation_status', 'active')
            ->where('o.deleted_at', null)
            ->get()->getRowArray();
    }
}
