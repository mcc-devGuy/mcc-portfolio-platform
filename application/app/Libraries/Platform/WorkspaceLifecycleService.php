<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

/**
 * Coordinates first-workspace setup and organisation invitation lifecycle.
 * All operations are tenant-scoped and invitation tokens are stored as hashes.
 */
final class WorkspaceLifecycleService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function ensurePersonalWorkspace(int $userId, string $displayName, string $country = 'DE', string $locale = 'de'): int
    {
        $existing = $this->db->table('organisation_memberships m')
            ->select('m.organisation_id')
            ->join('organisations o', 'o.id = m.organisation_id')
            ->where('m.user_id', $userId)
            ->where('m.membership_status', 'active')
            ->where('o.organisation_type', 'personal')
            ->where('o.organisation_status', 'active')
            ->where('o.deleted_at', null)
            ->orderBy('m.id', 'ASC')
            ->get()->getRowArray();

        if ($existing !== null) {
            return (int) $existing['organisation_id'];
        }

        return (new OrganisationProvisioningService($this->db))
            ->createPersonalWorkspace($userId, $displayName, $country, $locale);
    }

    public function createBusinessWorkspace(
        int $userId,
        string $legalName,
        string $displayName,
        string $country = 'DE',
        string $locale = 'de',
    ): int {
        return (new OrganisationProvisioningService($this->db))
            ->createBusinessWorkspace($userId, $legalName, $displayName, $country, $locale);
    }

    public function issueInvitation(
        int $actorUserId,
        int $organisationId,
        string $email,
        string $roleKey = 'organisation_member',
    ): string {
        $email = mb_strtolower(trim($email), 'UTF-8');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $organisationId < 1) {
            throw new \InvalidArgumentException('Enter a valid email address and organisation.');
        }

        $context = (new AuthorisationService($this->db))->resolveTenantContext($actorUserId, $organisationId);
        (new AuthorisationService($this->db))->assertPermission($context, 'organisation.members.manage');

        $role = $this->db->table('access_roles')
            ->where('role_key', $roleKey)
            ->where('scope_type', 'organisation')
            ->get()->getRowArray();

        if ($role === null || $roleKey === 'organisation_owner') {
            throw new \InvalidArgumentException('This role cannot be assigned through an invitation.');
        }

        $existingMember = $this->db->table('organisation_memberships m')
            ->join('platform_users u', 'u.id = m.user_id')
            ->where('m.organisation_id', $organisationId)
            ->where('u.email_normalized', $email)
            ->where('m.membership_status', 'active')
            ->countAllResults();

        if ($existingMember > 0) {
            throw new \InvalidArgumentException('This person is already an active member of the workspace.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $this->db->table('organisation_invitations')
                ->where('organisation_id', $organisationId)
                ->where('invited_email_normalized', $email)
                ->where('invitation_status', 'pending')
                ->update(['invitation_status' => 'revoked', 'revoked_at' => $now]);

            $token = bin2hex(random_bytes(32));
            $this->db->table('organisation_invitations')->insert([
                'organisation_id' => $organisationId,
                'invited_email_normalized' => $email,
                'invited_by_user_id' => $actorUserId,
                'intended_role_id' => (int) $role['id'],
                'token_hash' => hash('sha256', $token),
                'invitation_status' => 'pending',
                'expires_at' => date('Y-m-d H:i:s', time() + 7 * 86400),
                'created_at' => $now,
            ]);

            if ($this->db->transStatus() === false) {
                $error = $this->db->error();
                throw new RuntimeException('The invitation could not be created: ' . ($error['code'] ?? 'unknown') . ' ' . ($error['message'] ?? 'database transaction failed'));
            }
            $this->db->transCommit();
            return $token;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function acceptInvitation(int $userId, string $token): bool
    {
        if ($userId < 1 || ! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }

        $user = $this->db->table('platform_users')
            ->select('id, email_normalized')
            ->where('id', $userId)
            ->where('account_status', 'active')
            ->where('deleted_at', null)
            ->get()->getRowArray();

        if ($user === null) {
            return false;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $invitation = $this->db->query(
                'SELECT i.id, i.organisation_id, i.invited_email_normalized, i.intended_role_id
                 FROM organisation_invitations i
                 INNER JOIN organisations o ON o.id = i.organisation_id
                 WHERE i.token_hash = ? AND i.invitation_status = ?
                   AND i.revoked_at IS NULL AND i.expires_at > ?
                   AND o.organisation_status = ? AND o.deleted_at IS NULL
                 FOR UPDATE',
                [hash('sha256', $token), 'pending', $now, 'active'],
            )->getRowArray();

            if ($invitation === null || ! hash_equals($invitation['invited_email_normalized'], $user['email_normalized'])) {
                $this->db->transRollback();
                return false;
            }

            $membership = $this->db->table('organisation_memberships')
                ->where('organisation_id', (int) $invitation['organisation_id'])
                ->where('user_id', $userId)
                ->get()->getRowArray();

            if ($membership === null) {
                $this->db->table('organisation_memberships')->insert([
                    'organisation_id' => (int) $invitation['organisation_id'],
                    'user_id' => $userId,
                    'membership_status' => 'active',
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $membershipId = (int) $this->db->insertID();
            } elseif ($membership['membership_status'] === 'invited') {
                $membershipId = (int) $membership['id'];
                $this->db->table('organisation_memberships')->where('id', $membershipId)->update([
                    'membership_status' => 'active',
                    'joined_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $this->db->transRollback();
                return false;
            }

            if ($invitation['intended_role_id'] !== null) {
                $this->db->table('membership_roles')->ignore(true)->insert([
                    'membership_id' => $membershipId,
                    'role_id' => (int) $invitation['intended_role_id'],
                    'created_at' => $now,
                ]);
            }

            $this->db->table('organisation_invitations')->where('id', (int) $invitation['id'])->update([
                'invitation_status' => 'accepted',
                'accepted_at' => $now,
            ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Invitation acceptance failed.');
            }
            $this->db->transCommit();
            return true;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}
