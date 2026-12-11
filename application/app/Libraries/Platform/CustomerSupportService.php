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
