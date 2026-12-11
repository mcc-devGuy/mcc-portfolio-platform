<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\AuthorisationService;
use App\Libraries\Platform\OrganisationProvisioningService;
use App\Libraries\Platform\PlatformAccessDenied;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/**
 * Disposable database integration test for tenant core services.
 * Intended only for the CI MySQL database.
 */
final class PlatformCoreSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:smoke';
    protected $description = 'Smoke-test workspace provisioning and tenant authorisation.';
    protected $usage = 'platform:smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(6));
        $now = date('Y-m-d H:i:s');
        $past = date('Y-m-d H:i:s', time() - 3600);
        $future = date('Y-m-d H:i:s', time() + 3600);
        $userIds = [];
        $organisationIds = [];

        try {
            foreach (['partner', 'client'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email,
                    'email_normalized' => $email,
                    'account_status' => 'active',
                    'email_verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $userIds[$label] = (int) $db->insertID();
            }

            $provisioner = new OrganisationProvisioningService($db);
            $organisationIds['partner'] = $provisioner->createBusinessWorkspace(
                $userIds['partner'],
                'Smoke Partner ' . $suffix,
                'Smoke Partner ' . $suffix,
            );
            $organisationIds['client'] = $provisioner->createPersonalWorkspace(
                $userIds['client'],
                'Smoke Client ' . $suffix,
            );

            $authorisation = new AuthorisationService($db);
            $partnerSessionToken = bin2hex(random_bytes(32));
            $unverifiedSessionToken = bin2hex(random_bytes(32));
            foreach ([[$partnerSessionToken, 1], [$unverifiedSessionToken, 0]] as [$token, $mfaVerified]) {
                $db->table('platform_user_sessions')->insert([
                    'user_id' => $userIds['partner'],
                    'session_token_hash' => hash('sha256', $token),
                    'session_version' => 1,
                    'auth_method' => 'password',
                    'mfa_verified' => $mfaVerified,
                    'created_at' => $now,
                    'last_seen_at' => $now,
                    'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                    'revoked_at' => null,
                ]);
            }
            $context = $authorisation->resolveTenantContext(
                $userIds['partner'],
                $organisationIds['partner'],
            );

            $authorisation->assertPermission($context, 'organisation.manage');
            if ($authorisation->hasPermission($context, 'platform.manage')) {
                throw new RuntimeException('An organisation owner unexpectedly received platform administration.');
            }

            try {
                $authorisation->resolveTenantContext($userIds['partner'], $organisationIds['client']);
                throw new RuntimeException('A user resolved a tenant context for an organisation they do not belong to.');
            } catch (PlatformAccessDenied) {
                // Expected: cross-tenant context substitution is rejected.
            }

            $partnerMembership = $db->table('organisation_memberships')
                ->select('id')
                ->where('user_id', $userIds['partner'])
                ->where('organisation_id', $organisationIds['partner'])
                ->get()->getRowArray();
            if ($partnerMembership === null) {
                throw new RuntimeException('Partner membership is missing.');
            }
            $membershipId = (int) $partnerMembership['id'];

            $roleRows = $db->table('access_roles')->select('id, role_key')->get()->getResultArray();
            $roleIds = [];
            foreach ($roleRows as $roleRow) {
                $roleIds[$roleRow['role_key']] = (int) $roleRow['id'];
            }
            foreach (['partner_admin', 'platform_admin', 'product_manager', 'organisation_owner', 'organisation_member'] as $requiredRole) {
                if (! isset($roleIds[$requiredRole])) {
                    throw new RuntimeException('Required seeded role is missing: ' . $requiredRole);
                }
            }

            $db->table('membership_roles')->insert([
                'membership_id' => $membershipId,
                'role_id' => $roleIds['partner_admin'],
                'created_at' => $now,
            ]);

            $productRows = $db->table('products')->select('id, product_key')
                ->whereIn('product_key', ['fristenpilot', 'e_rechnung'])->get()->getResultArray();
            $productIds = [];
            foreach ($productRows as $productRow) {
                $productIds[$productRow['product_key']] = (int) $productRow['id'];
            }
            if (! isset($productIds['fristenpilot'], $productIds['e_rechnung'])) {
                throw new RuntimeException('The seeded products required for authorisation tests are missing.');
            }
            $productId = $productIds['fristenpilot'];
            $otherProductId = $productIds['e_rechnung'];

            // Role scope is security-significant: product/platform roles in the
            // membership-wide table must not grant organisation-wide authority.
            foreach (['platform_admin', 'product_manager'] as $misassignedRole) {
                $db->table('membership_roles')->insert([
                    'membership_id' => $membershipId,
                    'role_id' => $roleIds[$misassignedRole],
                    'created_at' => $now,
                ]);
            }
            if ($authorisation->hasPermission($context, 'platform.manage')) {
                throw new RuntimeException('A platform-scoped role assigned as a membership role granted platform authority.');
            }
            if ($authorisation->hasPermission($context, 'product.manage')) {
                throw new RuntimeException('A product-scoped role assigned as a membership role granted product authority.');
            }

            // An organisation role incorrectly placed in the product-role table
            // must not grant organisation-level authority within that product.
            $clientMembership = $db->table('organisation_memberships')
                ->select('id')
                ->where('user_id', $userIds['client'])
                ->where('organisation_id', $organisationIds['client'])
                ->get()->getRowArray();
            if ($clientMembership === null) {
                throw new RuntimeException('Client membership is missing.');
            }
            // Remove the owner's broad permission for this isolated negative
            // test, then retain only a basic member role.
            $db->table('membership_roles')->where('membership_id', (int) $clientMembership['id'])->delete();
            $db->table('membership_roles')->insert([
                'membership_id' => (int) $clientMembership['id'],
                'role_id' => $roleIds['organisation_member'],
                'created_at' => $now,
            ]);
            $clientContext = $authorisation->resolveTenantContext(
                $userIds['client'],
                $organisationIds['client'],
            );
            $db->table('membership_product_roles')->insert([
                'membership_id' => (int) $clientMembership['id'],
                'product_id' => $productId,
                'role_id' => $roleIds['organisation_owner'],
                'starts_at' => $now,
                'expires_at' => null,
                'created_at' => $now,
            ]);
            if ($authorisation->hasPermission($clientContext, 'organisation.manage', $productId)) {
                throw new RuntimeException('An organisation-scoped role assigned as a product role granted organisation authority.');
            }

            // A correctly scoped product role grants only its own product and
            // only while its assignment is active.
            $db->table('membership_product_roles')->insert([
                'membership_id' => $membershipId,
                'product_id' => $productId,
                'role_id' => $roleIds['product_manager'],
                'starts_at' => $now,
                'expires_at' => null,
                'created_at' => $now,
            ]);
            $productRoleAssignmentId = (int) $db->insertID();

            if (! $authorisation->hasPermission($context, 'product.manage', $productId)) {
                throw new RuntimeException('A valid product-scoped role was not recognised for its assigned product.');
            }
            if ($authorisation->hasPermission($context, 'product.manage')) {
                throw new RuntimeException('A product-scoped role granted permission without a product context.');
            }
            if ($authorisation->hasPermission($context, 'product.manage', $otherProductId)) {
                throw new RuntimeException('A product-scoped role granted permission to a different product.');
            }

            $db->table('membership_product_roles')
                ->where('id', $productRoleAssignmentId)
                ->update(['expires_at' => $past]);
            if ($authorisation->hasPermission($context, 'product.manage', $productId)) {
                throw new RuntimeException('An expired product role still granted access.');
            }

            // Partner access requires a partner-scoped role, an active
            // relationship, an active grant and an explicit product mapping.
            $db->table('partner_client_relationships')->insert([
                'partner_organisation_id' => $organisationIds['partner'],
                'client_organisation_id' => $organisationIds['client'],
                'relationship_status' => 'active',
                'requested_by_user_id' => $userIds['partner'],
                'approved_by_user_id' => $userIds['client'],
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $relationshipId = (int) $db->insertID();

            $db->table('partner_access_grants')->insert([
                'relationship_id' => $relationshipId,
                'granted_by_user_id' => $userIds['client'],
                'scope_type' => 'product',
                'scope_key' => null,
                'access_level' => 'write',
                'starts_at' => $now,
                'created_at' => $now,
            ]);
            $grantId = (int) $db->insertID();

            $db->table('partner_grant_products')->insert([
                'grant_id' => $grantId,
                'product_id' => $productId,
                'created_at' => $now,
            ]);

            $canAccess = fn (?int $targetProduct, string $level = 'read'): bool =>
                $authorisation->canAccessClientOrganisation(
                    $userIds['partner'],
                    $organisationIds['partner'],
                    $organisationIds['client'],
                    $targetProduct,
                    $level,
                    $partnerSessionToken,
                );

            if ($authorisation->canAccessClientOrganisation(
                $userIds['partner'], $organisationIds['partner'], $organisationIds['client'],
                $productId, 'read', $unverifiedSessionToken,
            )) {
                throw new RuntimeException('A password-only session incorrectly received partner client access.');
            }
            if (! $canAccess($productId, 'read') || ! $canAccess($productId, 'write')) {
                throw new RuntimeException('A valid product-scoped partner grant was not recognised.');
            }
            if ($canAccess($productId, 'admin')) {
                throw new RuntimeException('A write grant incorrectly authorised admin access.');
            }
            if ($canAccess($otherProductId, 'read')) {
                throw new RuntimeException('A product grant authorised access to a different product.');
            }
            if ($canAccess(null, 'read')) {
                throw new RuntimeException('A product-scoped grant incorrectly authorised organisation-wide access.');
            }

            // A platform role must not substitute for the partner-specific role.
            $db->table('membership_roles')
                ->where('membership_id', $membershipId)
                ->where('role_id', $roleIds['partner_admin'])
                ->delete();
            if ($canAccess($productId, 'read')) {
                throw new RuntimeException('A platform/product role incorrectly substituted for a partner-scoped role.');
            }
            $db->table('membership_roles')->insert([
                'membership_id' => $membershipId,
                'role_id' => $roleIds['partner_admin'],
                'created_at' => $now,
            ]);

            $db->table('partner_access_grants')->where('id', $grantId)->update(['expires_at' => $past]);
            if ($canAccess($productId, 'read')) {
                throw new RuntimeException('An expired partner grant still authorised access.');
            }
            $db->table('partner_access_grants')->where('id', $grantId)->update(['expires_at' => null, 'revoked_at' => $now]);
            if ($canAccess($productId, 'read')) {
                throw new RuntimeException('A revoked partner grant still authorised access.');
            }
            $db->table('partner_access_grants')->where('id', $grantId)->update(['revoked_at' => null]);

            $db->table('partner_client_relationships')->where('id', $relationshipId)
                ->update(['relationship_status' => 'suspended']);
            if ($canAccess($productId, 'read')) {
                throw new RuntimeException('A suspended partner/client relationship still authorised access.');
            }
            $db->table('partner_client_relationships')->where('id', $relationshipId)
                ->update(['relationship_status' => 'active', 'ends_at' => $past]);
            if ($canAccess($productId, 'read')) {
                throw new RuntimeException('An expired partner/client relationship still authorised access.');
            }
            $db->table('partner_client_relationships')->where('id', $relationshipId)
                ->update(['ends_at' => null]);

            $db->table('organisation_memberships')->where('id', $membershipId)
                ->update(['membership_status' => 'suspended']);
            if ($canAccess($productId, 'read')) {
                throw new RuntimeException('A suspended partner membership still authorised client access.');
            }
            $db->table('organisation_memberships')->where('id', $membershipId)
                ->update(['membership_status' => 'active']);

            $db->table('platform_users')->where('id', $userIds['partner'])
                ->update(['account_status' => 'suspended']);
            if ($canAccess($productId, 'read')) {
                throw new RuntimeException('A suspended partner account still authorised client access.');
            }
            $db->table('platform_users')->where('id', $userIds['partner'])
                ->update(['account_status' => 'active']);

            $db->table('organisations')->where('id', $organisationIds['client'])
                ->update(['organisation_status' => 'suspended']);
            if ($canAccess($productId, 'read')) {
                throw new RuntimeException('A suspended client organisation still exposed data to a partner.');
            }
            $db->table('organisations')->where('id', $organisationIds['client'])
                ->update(['organisation_status' => 'active']);

            CLI::write(
                'Platform core smoke test passed: tenant boundaries, role scopes, product roles, partner grant scope, expiry, revocation and suspension.',
                'green',
            );
        } catch (Throwable $exception) {
            CLI::error($exception->getMessage());
            throw $exception;
        } finally {
            // Remove only the uniquely generated disposable records.
            if (isset($relationshipId)) {
                $db->table('partner_client_relationships')->where('id', $relationshipId)->delete();
            }
            foreach ($organisationIds as $organisationId) {
                $db->table('organisations')->where('id', $organisationId)->delete();
            }
            foreach ($userIds as $userId) {
                $db->table('platform_users')->where('id', $userId)->delete();
            }
        }
    }
}
