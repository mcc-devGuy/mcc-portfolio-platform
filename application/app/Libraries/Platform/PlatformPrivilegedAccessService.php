<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

/**
 * Governs platform-wide role assignments. Tenant membership roles are handled
 * separately and cannot confer platform administration.
 */
final class PlatformPrivilegedAccessService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function hasMfaEnrolment(int $userId): bool
    {
        return $userId > 0
            && $this->db->table('platform_user_mfa')->where('user_id', $userId)->countAllResults() === 1;
    }

    public function hasPrivilegedSession(int $userId, ?string $sessionToken): bool
    {
        if ($userId < 1 || ! is_string($sessionToken) || ! preg_match('/^[a-f0-9]{64}$/', $sessionToken)) {
            return false;
        }

        return $this->db->query(
            'SELECT s.id FROM platform_user_sessions s
             INNER JOIN platform_users u ON u.id = s.user_id
             WHERE s.user_id = ? AND s.session_token_hash = ?
               AND s.mfa_verified = 1 AND s.revoked_at IS NULL
               AND s.expires_at > ? AND s.session_version = u.session_version
               AND u.account_status = ? AND u.deleted_at IS NULL',
            [$userId, hash('sha256', $sessionToken), date('Y-m-d H:i:s'), 'active'],
        )->getRowArray() !== null;
    }

    public function isPlatformAdministrator(int $userId): bool
    {
        return $this->db->table('platform_user_roles pur')
            ->join('access_roles r', 'r.id = pur.role_id')
            ->join('platform_users u', 'u.id = pur.user_id')
            ->where('pur.user_id', $userId)
            ->where('pur.revoked_at', null)
            ->where('r.role_key', 'platform_admin')
            ->where('r.scope_type', 'platform')
            ->where('u.account_status', 'active')
            ->where('u.deleted_at', null)
            ->countAllResults() > 0;
    }

    public function assertPlatformAdministrator(int $userId, ?string $sessionToken): void
    {
        if (! $this->hasPrivilegedSession($userId, $sessionToken) || ! $this->isPlatformAdministrator($userId)) {
            throw new PlatformAccessDenied('An active platform-administrator role and MFA-verified session are required.');
        }
    }

    /**
     * Assign a platform-scoped role. The actor must be an MFA-verified
     * platform administrator and the recipient must already have MFA enabled.
     */
    public function assignRole(
        int $actorUserId,
        ?string $actorSessionToken,
        int $targetUserId,
        int $roleId,
        ?string $ipAddress = null,
    ): void {
        if ($actorUserId === $targetUserId) {
            throw new PlatformAccessDenied('Administrators cannot grant platform roles to themselves.');
        }

        $this->db->transBegin();
        try {
            $this->assertPlatformAdministrator($actorUserId, $actorSessionToken);
            $role = $this->db->table('access_roles')
                ->where('id', $roleId)->where('scope_type', 'platform')
                ->get()->getRowArray();
            if ($role === null) {
                throw new PlatformAccessDenied('Only platform-scoped roles may be assigned through this service.');
            }

            $target = $this->db->table('platform_users')
                ->select('id')->where('id', $targetUserId)
                ->where('account_status', 'active')->where('deleted_at', null)
                ->get()->getRowArray();
            if ($target === null || ! $this->hasMfaEnrolment($targetUserId)) {
                throw new PlatformAccessDenied('The recipient must have an active account and MFA enrolled before receiving a platform role.');
            }

            $existing = $this->db->table('platform_user_roles')
                ->where('user_id', $targetUserId)->where('role_id', $roleId)
                ->where('revoked_at', null)->get()->getRowArray();
            if ($existing !== null) {
                throw new RuntimeException('This platform role is already assigned.');
            }

            $now = date('Y-m-d H:i:s');
            $this->db->table('platform_user_roles')->insert([
                'user_id' => $targetUserId,
                'role_id' => $roleId,
                'assigned_by_user_id' => $actorUserId,
                'assigned_at' => $now,
                'revoked_at' => null,
            ]);
            $this->writeAudit($actorUserId, 'platform.role.assigned', $targetUserId, [
                'role_key' => $role['role_key'],
                'target_user_id' => $targetUserId,
            ], $ipAddress, $now);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The platform role assignment could not be committed.');
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** Revoke a platform role without allowing the last administrator to be removed. */
    public function revokeRole(
        int $actorUserId,
        ?string $actorSessionToken,
        int $targetUserId,
        int $roleId,
        ?string $ipAddress = null,
    ): void {
        $this->db->transBegin();
        try {
            $this->assertPlatformAdministrator($actorUserId, $actorSessionToken);
            $role = $this->db->table('access_roles')
                ->where('id', $roleId)->where('scope_type', 'platform')
                ->get()->getRowArray();
            if ($role === null) {
                throw new PlatformAccessDenied('Only platform-scoped roles may be revoked through this service.');
            }

            if ($role['role_key'] === 'platform_admin') {
                $activeAdmins = $this->db->query(
                    'SELECT id FROM platform_user_roles WHERE role_id = ? AND revoked_at IS NULL FOR UPDATE',
                    [$roleId],
                )->getResultArray();
                if (count($activeAdmins) <= 1) {
                    throw new PlatformAccessDenied('The final active platform administrator cannot be removed.');
                }
            }

            $assignment = $this->db->table('platform_user_roles')
                ->where('user_id', $targetUserId)->where('role_id', $roleId)
                ->where('revoked_at', null)->get()->getRowArray();
            if ($assignment === null) {
                throw new RuntimeException('The active platform role assignment was not found.');
            }

            $now = date('Y-m-d H:i:s');
            $this->db->table('platform_user_roles')->where('id', (int) $assignment['id'])
                ->where('revoked_at', null)->update(['revoked_at' => $now]);
            $this->writeAudit($actorUserId, 'platform.role.revoked', $targetUserId, [
                'role_key' => $role['role_key'],
                'target_user_id' => $targetUserId,
            ], $ipAddress, $now);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The platform role revocation could not be committed.');
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function writeAudit(int $actorUserId, string $eventKey, int $targetUserId, array $metadata, ?string $ipAddress, string $now): void
    {
        $this->db->table('audit_events')->insert([
            'organisation_id' => null,
            'actor_user_id' => $actorUserId,
            'event_key' => $eventKey,
            'subject_type' => 'platform_user',
            'subject_id' => (string) $targetUserId,
            'ip_hash' => is_string($ipAddress) && $ipAddress !== '' ? hash('sha256', $ipAddress) : null,
            'metadata_json' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => $now,
        ]);
    }
}
