<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;

/**
 * Server-side authorisation queries. Every tenant operation starts with an
 * active membership check. Partner access is a separate, explicit grant path.
 */
final class AuthorisationService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function resolveTenantContext(int $userId, int $organisationId): TenantContext
    {
        $membership = $this->db->table('organisation_memberships m')
            ->select('m.id')
            ->join('organisations o', 'o.id = m.organisation_id')
            ->join('platform_users u', 'u.id = m.user_id')
            ->where('m.user_id', $userId)
            ->where('m.organisation_id', $organisationId)
            ->where('m.membership_status', 'active')
            ->where('o.organisation_status', 'active')
            ->where('o.deleted_at', null)
            ->where('u.account_status', 'active')
            ->where('u.deleted_at', null)
            ->get()->getRowArray();

        if ($membership === null) {
            throw new PlatformAccessDenied('No active membership exists for this organisation.');
        }

        return new TenantContext($userId, $organisationId);
    }

    public function hasPermission(
        TenantContext $context,
        string $permissionKey,
        ?int $productId = null,
    ): bool {
        if ($permissionKey === '') {
            return false;
        }

        // Revalidate the selected organisation; TenantContext is not an auth token.
        $this->resolveTenantContext($context->userId, $context->organisationId);

        // Only organisation and partner roles belong in the membership-wide
        // assignment table. Platform and product roles must never inherit
        // organisation-wide authority through an accidental assignment.
        $baseRole = $this->db->table('organisation_memberships m')
            ->select('p.id')
            ->join('membership_roles mr', 'mr.membership_id = m.id')
            ->join('access_roles r', 'r.id = mr.role_id')
            ->join('role_permissions rp', 'rp.role_id = r.id')
            ->join('access_permissions p', 'p.id = rp.permission_id')
            ->where('m.user_id', $context->userId)
            ->where('m.organisation_id', $context->organisationId)
            ->where('m.membership_status', 'active')
            ->whereIn('r.scope_type', ['organisation', 'partner'])
            ->where('p.permission_key', $permissionKey)
            ->get()->getRowArray();

        if ($baseRole !== null) {
            return true;
        }

        if ($productId === null) {
            return false;
        }

        // Product assignments accept only product-scoped roles, and the
        // product identifier is mandatory for this permission path.
        $productRole = $this->db->table('organisation_memberships m')
            ->select('p.id')
            ->join('membership_product_roles mpr', 'mpr.membership_id = m.id')
            ->join('access_roles r', 'r.id = mpr.role_id')
            ->join('role_permissions rp', 'rp.role_id = r.id')
            ->join('access_permissions p', 'p.id = rp.permission_id')
            ->where('m.user_id', $context->userId)
            ->where('m.organisation_id', $context->organisationId)
            ->where('m.membership_status', 'active')
            ->where('r.scope_type', 'product')
            ->where('mpr.product_id', $productId)
            ->where('mpr.starts_at <=', date('Y-m-d H:i:s'))
            ->groupStart()
                ->where('mpr.expires_at', null)
                ->orWhere('mpr.expires_at >', date('Y-m-d H:i:s'))
            ->groupEnd()
            ->where('p.permission_key', $permissionKey)
            ->get()->getRowArray();

        return $productRole !== null;
    }

    public function assertPermission(
        TenantContext $context,
        string $permissionKey,
        ?int $productId = null,
    ): void {
        if (! $this->hasPermission($context, $permissionKey, $productId)) {
            throw new PlatformAccessDenied('The requested operation is not permitted.');
        }
    }

    /**
     * Checks partner access to a client organisation. Product-scoped access
     * requires an explicit row in partner_grant_products; no implicit access
     * is inferred from a relationship alone.
     */
    public function canAccessClientOrganisation(
        int $partnerUserId,
        int $partnerOrganisationId,
        int $clientOrganisationId,
        ?int $productId = null,
        string $requiredAccessLevel = 'read',
        ?string $sessionToken = null,
    ): bool {
        if (! $this->hasMfaVerifiedSession($partnerUserId, $sessionToken)) {
            return false;
        }

        $levels = ['read' => 1, 'write' => 2, 'admin' => 3];
        if (! isset($levels[$requiredAccessLevel])) {
            return false;
        }

        $partnerMembership = $this->db->table('organisation_memberships m')
            ->select('m.id')
            ->join('organisations o', 'o.id = m.organisation_id')
            ->join('platform_users u', 'u.id = m.user_id')
            ->where('m.user_id', $partnerUserId)
            ->where('m.organisation_id', $partnerOrganisationId)
            ->where('m.membership_status', 'active')
            ->where('o.organisation_status', 'active')
            ->where('o.deleted_at', null)
            ->where('u.account_status', 'active')
            ->where('u.deleted_at', null)
            ->get()->getRowArray();

        if ($partnerMembership === null) {
            return false;
        }

        // A grant does not bypass the partner employee's own partner-scoped
        // role permissions. Platform or product roles cannot substitute.
        $partnerPermission = $requiredAccessLevel === 'read'
            ? 'partner.client.view'
            : 'partner.assessment.manage';
        $hasPartnerRolePermission = $this->db->table('organisation_memberships m')
            ->select('p.id')
            ->join('membership_roles mr', 'mr.membership_id = m.id')
            ->join('access_roles r', 'r.id = mr.role_id')
            ->join('role_permissions rp', 'rp.role_id = r.id')
            ->join('access_permissions p', 'p.id = rp.permission_id')
            ->where('m.user_id', $partnerUserId)
            ->where('m.organisation_id', $partnerOrganisationId)
            ->where('m.membership_status', 'active')
            ->where('r.scope_type', 'partner')
            ->where('p.permission_key', $partnerPermission)
            ->get()->getRowArray();

        if ($hasPartnerRolePermission === null) {
            return false;
        }

        $grants = $this->db->table('partner_access_grants g')
            ->select('g.id, g.scope_type, g.scope_key, g.access_level')
            ->join('partner_client_relationships r', 'r.id = g.relationship_id')
            ->join('organisations po', 'po.id = r.partner_organisation_id')
            ->join('organisations co', 'co.id = r.client_organisation_id')
            ->where('po.organisation_status', 'active')
            ->where('po.deleted_at', null)
            ->where('co.organisation_status', 'active')
            ->where('co.deleted_at', null)
            ->where('r.partner_organisation_id', $partnerOrganisationId)
            ->where('r.client_organisation_id', $clientOrganisationId)
            ->where('r.relationship_status', 'active')
            ->groupStart()
                ->where('r.starts_at', null)
                ->orWhere('r.starts_at <=', date('Y-m-d H:i:s'))
            ->groupEnd()
            ->groupStart()
                ->where('r.ends_at', null)
                ->orWhere('r.ends_at >', date('Y-m-d H:i:s'))
            ->groupEnd()
            ->where('g.starts_at <=', date('Y-m-d H:i:s'))
            ->groupStart()
                ->where('g.expires_at', null)
                ->orWhere('g.expires_at >', date('Y-m-d H:i:s'))
            ->groupEnd()
            ->where('g.revoked_at', null)
            ->get()->getResultArray();

        foreach ($grants as $grant) {
            if (($levels[$grant['access_level']] ?? 0) < $levels[$requiredAccessLevel]) {
                continue;
            }

            if ($productId !== null) {
                if ($grant['scope_type'] !== 'product') {
                    continue;
                }

                $productGrant = $this->db->table('partner_grant_products')
                    ->where('grant_id', (int) $grant['id'])
                    ->where('product_id', $productId)
                    ->countAllResults();

                if ($productGrant > 0) {
                    return true;
                }
                continue;
            }

            if ($grant['scope_type'] === 'organisation') {
                return true;
            }
        }

        return false;
    }

    /** Partner access is bound to the exact current session, not merely an MFA-enabled account. */
    private function hasMfaVerifiedSession(int $userId, ?string $sessionToken): bool
    {
        if ($userId < 1 || ! is_string($sessionToken) || ! preg_match('/^[a-f0-9]{64}$/', $sessionToken)) {
            return false;
        }

        return $this->db->table('platform_user_sessions s')
            ->join('platform_users u', 'u.id = s.user_id')
            ->where('s.user_id', $userId)
            ->where('s.session_token_hash', hash('sha256', $sessionToken))
            ->where('s.mfa_verified', 1)
            ->where('s.revoked_at', null)
            ->where('s.expires_at >', date('Y-m-d H:i:s'))
            ->where('s.session_version = u.session_version', null, false)
            ->where('u.account_status', 'active')
            ->where('u.deleted_at', null)
            ->countAllResults() === 1;
    }

    public function assertClientAccess(
        int $partnerUserId,
        int $partnerOrganisationId,
        int $clientOrganisationId,
        ?int $productId = null,
        string $requiredAccessLevel = 'read',
        ?string $sessionToken = null,
    ): void {
        if (! $this->canAccessClientOrganisation(
            $partnerUserId,
            $partnerOrganisationId,
            $clientOrganisationId,
            $productId,
            $requiredAccessLevel,
            $sessionToken,
        )) {
            throw new PlatformAccessDenied('No active partner grant permits this client access.');
        }
    }
}
