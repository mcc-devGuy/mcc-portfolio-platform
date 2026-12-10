<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\AuthorisationService;
use App\Libraries\Platform\OrganisationProvisioningService;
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
        $userIds = [];
        $organisationIds = [];

        try {
            foreach (['partner', 'client'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email,
                    'email_normalized' => $email,
                    'account_status' => 'active',
                    'created_at' => $now,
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
            $context = $authorisation->resolveTenantContext(
                $userIds['partner'],
                $organisationIds['partner'],
            );

            $authorisation->assertPermission($context, 'organisation.manage');
            if ($authorisation->hasPermission($context, 'platform.manage')) {
                throw new RuntimeException('An organisation owner unexpectedly received platform administration.');
            }

            $partnerMembership = $db->table('organisation_memberships')
                ->select('id')
                ->where('user_id', $userIds['partner'])
                ->where('organisation_id', $organisationIds['partner'])
                ->get()->getRowArray();
            $partnerRole = $db->table('access_roles')
                ->select('id')
                ->where('role_key', 'partner_admin')
                ->get()->getRowArray();
            if ($partnerMembership === null || $partnerRole === null) {
                throw new RuntimeException('Partner membership or seeded partner role is missing.');
            }
            $db->table('membership_roles')->insert([
                'membership_id' => (int) $partnerMembership['id'],
                'role_id' => (int) $partnerRole['id'],
                'created_at' => $now,
            ]);

            $product = $db->table('products')->select('id')
                ->where('product_key', 'fristenpilot')->get()->getRowArray();
            if ($product === null) {
                throw new RuntimeException('The seeded FristenPilot product is missing.');
            }
            $productId = (int) $product['id'];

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

            if (! $authorisation->canAccessClientOrganisation(
                $userIds['partner'],
                $organisationIds['partner'],
                $organisationIds['client'],
                $productId,
                'write',
            )) {
                throw new RuntimeException('A valid product-scoped partner grant was not recognised.');
            }

            if ($authorisation->canAccessClientOrganisation(
                $userIds['partner'],
                $organisationIds['partner'],
                $organisationIds['client'],
                $productId,
                'admin',
            )) {
                throw new RuntimeException('A write grant incorrectly authorised admin access.');
            }

            CLI::write('Platform core smoke test passed: personal/business provisioning, owner permissions, and scoped partner grants.', 'green');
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
