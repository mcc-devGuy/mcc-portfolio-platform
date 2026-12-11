<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\PlatformAccessDenied;
use App\Libraries\Platform\ProductEntitlementService;
use App\Libraries\Platform\TenantContext;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/** Integration smoke test for product entitlements and partner access. */
final class ProductEntitlementSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:entitlement-smoke';
    protected $description = 'Verify product entitlement, expiry, feature and partner boundaries.';
    protected $usage = 'platform:entitlement-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(5));
        $now = new DateTimeImmutable();
        $nowSql = $now->format('Y-m-d H:i:s');
        $past = $now->modify('-1 minute')->format('Y-m-d H:i:s');
        $future = $now->modify('+1 day')->format('Y-m-d H:i:s');
        $users = [];
        $orgs = [];
        $memberships = [];
        $relationshipId = null;
        $grantId = null;
        $sessionToken = bin2hex(random_bytes(32));
        $productStates = [];
        $featureIds = [];
        $service = new ProductEntitlementService($db);

        try {
            foreach (['customer', 'other', 'partner'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email,
                    'email_normalized' => $email,
                    'display_name' => ucfirst($label) . ' Entitlement Smoke',
                    'account_status' => 'active',
                    'email_verified_at' => $nowSql,
                    'session_version' => 1,
                    'created_at' => $nowSql,
                    'updated_at' => $nowSql,
                ]);
                $users[$label] = (int) $db->insertID();

                $db->table('organisations')->insert([
                    'organisation_type' => $label === 'partner' ? 'business' : 'personal',
                    'legal_name' => ucfirst($label) . ' Entitlement Smoke ' . $suffix,
                    'display_name' => ucfirst($label) . ' Entitlement Smoke ' . $suffix,
                    'organisation_status' => 'active',
                    'created_at' => $nowSql,
                    'updated_at' => $nowSql,
                ]);
                $orgs[$label] = (int) $db->insertID();

                $db->table('organisation_memberships')->insert([
                    'organisation_id' => $orgs[$label],
                    'user_id' => $users[$label],
                    'membership_status' => 'active',
                    'joined_at' => $nowSql,
                    'created_at' => $nowSql,
                    'updated_at' => $nowSql,
                ]);
                $memberships[$label] = (int) $db->insertID();
            }

            $roleRows = $db->table('access_roles')->select('id, role_key')
                ->whereIn('role_key', ['organisation_owner', 'partner_consultant'])
                ->get()->getResultArray();
            $roleIds = [];
            foreach ($roleRows as $row) {
                $roleIds[$row['role_key']] = (int) $row['id'];
            }
            if (! isset($roleIds['organisation_owner'], $roleIds['partner_consultant'])) {
                throw new RuntimeException('Reference roles are missing; run PlatformReferenceSeeder first.');
            }

            foreach (['customer', 'other'] as $label) {
                $db->table('membership_roles')->insert([
                    'membership_id' => $memberships[$label],
                    'role_id' => $roleIds['organisation_owner'],
                    'created_at' => $nowSql,
                ]);
            }
            $db->table('membership_roles')->insert([
                'membership_id' => $memberships['partner'],
                'role_id' => $roleIds['partner_consultant'],
                'created_at' => $nowSql,
            ]);

            $productRows = $db->table('products')->select('id, product_key, status')
                ->whereIn('product_key', ['fristenpilot', 'e_rechnung', 'nis2_readiness', 'bfsg'])->get()->getResultArray();
            $products = [];
            foreach ($productRows as $row) {
                $products[$row['product_key']] = (int) $row['id'];
                $productStates[$row['product_key']] = $row['status'];
            }
            if (! isset($products['fristenpilot'], $products['e_rechnung'], $products['nis2_readiness'], $products['bfsg'])) {
                throw new RuntimeException('Expected reference products are missing.');
            }
            foreach ($products as $productId) {
                $db->table('products')->where('id', $productId)->update(['status' => 'active']);
            }

            foreach ([
                ['fristenpilot', 'basic'],
                ['fristenpilot', 'advanced'],
            ] as [$productKey, $featureKey]) {
                $productId = $products[$productKey];
                $db->table('product_features')->insert([
                    'product_id' => $productId,
                    'feature_key' => $featureKey,
                    'name' => ucfirst($featureKey) . ' Smoke Feature',
                    'description' => 'Temporary entitlement smoke feature.',
                    'is_active' => true,
                    'created_at' => $nowSql,
                    'updated_at' => $nowSql,
                ]);
                $featureIds[$productKey . ':' . $featureKey] = (int) $db->insertID();
            }

            $db->table('customer_entitlements')->insert([
                'organisation_id' => $orgs['customer'],
                'user_id' => null,
                'product_id' => $products['fristenpilot'],
                'feature_id' => null,
                'source_type' => 'freemium',
                'source_id' => null,
                'status' => 'active',
                'starts_at' => $past,
                'ends_at' => null,
                'created_at' => $nowSql,
            ]);
            $db->table('customer_entitlements')->insert([
                'organisation_id' => $orgs['other'],
                'user_id' => $users['other'],
                'product_id' => $products['e_rechnung'],
                'feature_id' => null,
                'source_type' => 'purchase',
                'source_id' => null,
                'status' => 'active',
                'starts_at' => $past,
                'ends_at' => null,
                'created_at' => $nowSql,
            ]);
            $db->table('customer_entitlements')->insert([
                'organisation_id' => $orgs['other'],
                'user_id' => $users['other'],
                'product_id' => $products['fristenpilot'],
                'feature_id' => null,
                'source_type' => 'subscription',
                'source_id' => null,
                'status' => 'active',
                'starts_at' => $past,
                'ends_at' => $past,
                'created_at' => $nowSql,
            ]);
            foreach (['nis2_readiness' => 'bundle', 'bfsg' => 'subscription'] as $productKey => $sourceType) {
                $db->table('customer_entitlements')->insert([
                    'organisation_id' => $orgs['customer'],
                    'user_id' => null,
                    'product_id' => $products[$productKey],
                    'feature_id' => null,
                    'source_type' => $sourceType,
                    'source_id' => null,
                    'status' => 'active',
                    'starts_at' => $past,
                    'ends_at' => null,
                    'created_at' => $nowSql,
                ]);
            }

            $customerContext = new TenantContext($users['customer'], $orgs['customer']);
            $otherContext = new TenantContext($users['other'], $orgs['other']);

            if (! $service->canAccess($customerContext, 'fristenpilot')) {
                throw new RuntimeException('An active organisation-level freemium entitlement was not accepted.');
            }
            if (! $service->canAccess($customerContext, 'fristenpilot', 'advanced')) {
                throw new RuntimeException('A product-level entitlement did not cover an active product feature.');
            }
            if ($service->canAccess($otherContext, 'fristenpilot')) {
                throw new RuntimeException('An expired subscription entitlement was accepted.');
            }
            if (! $service->canAccess($otherContext, 'e_rechnung')) {
                throw new RuntimeException('An active one-off purchase entitlement was not accepted.');
            }
            if (! $service->canAccess($customerContext, 'nis2_readiness')) {
                throw new RuntimeException('An active bundle entitlement was not accepted.');
            }
            if (! $service->canAccess($customerContext, 'bfsg')) {
                throw new RuntimeException('An active subscription entitlement was not accepted.');
            }
            if ($service->canAccess($customerContext, 'e_rechnung')) {
                throw new RuntimeException('An entitlement belonging to another organisation leaked across tenants.');
            }
            if ($service->canAccess($customerContext, 'fristenpilot', 'unknown-feature')) {
                throw new RuntimeException('An unknown product feature was accepted.');
            }

            $db->table('partner_client_relationships')->insert([
                'partner_organisation_id' => $orgs['partner'],
                'client_organisation_id' => $orgs['customer'],
                'relationship_status' => 'active',
                'requested_by_user_id' => $users['partner'],
                'approved_by_user_id' => $users['customer'],
                'starts_at' => $past,
                'ends_at' => null,
                'created_at' => $nowSql,
                'updated_at' => $nowSql,
            ]);
            $relationshipId = (int) $db->insertID();

            $db->table('partner_access_grants')->insert([
                'relationship_id' => $relationshipId,
                'granted_by_user_id' => $users['customer'],
                'scope_type' => 'product',
                'scope_key' => null,
                'access_level' => 'read',
                'starts_at' => $past,
                'expires_at' => null,
                'revoked_at' => null,
                'created_at' => $nowSql,
            ]);
            $grantId = (int) $db->insertID();
            $db->table('partner_grant_products')->insert([
                'grant_id' => $grantId,
                'product_id' => $products['fristenpilot'],
                'created_at' => $nowSql,
            ]);
            if ($service->canPartnerAccess(
                $users['partner'],
                $orgs['partner'],
                $orgs['customer'],
                'fristenpilot',
                $sessionToken,
            )) {
                throw new RuntimeException('A partner without an MFA-verified session was granted client product access.');
            }

            $db->table('platform_user_sessions')->insert([
                'user_id' => $users['partner'],
                'session_token_hash' => hash('sha256', $sessionToken),
                'session_version' => 1,
                'auth_method' => 'password',
                'mfa_verified' => true,
                'created_at' => $nowSql,
                'last_seen_at' => $nowSql,
                'expires_at' => $future,
            ]);

            if (! $service->canPartnerAccess(
                $users['partner'],
                $orgs['partner'],
                $orgs['customer'],
                'fristenpilot',
                $sessionToken,
                'basic',
            )) {
                throw new RuntimeException('A partner with an active MFA session, explicit product grant and client entitlement was denied.');
            }
            if ($service->canPartnerAccess(
                $users['partner'],
                $orgs['partner'],
                $orgs['other'],
                'e_rechnung',
                $sessionToken,
            )) {
                throw new RuntimeException('A partner accessed a client without an approved relationship and product grant.');
            }

            $db->table('partner_access_grants')->where('id', $grantId)->update(['revoked_at' => $nowSql]);
            if ($service->canPartnerAccess(
                $users['partner'],
                $orgs['partner'],
                $orgs['customer'],
                'fristenpilot',
                $sessionToken,
            )) {
                throw new RuntimeException('A revoked partner grant continued to permit product access.');
            }

            try {
                $service->assertAccess($customerContext, 'e_rechnung');
                throw new RuntimeException('assertAccess did not reject a missing entitlement.');
            } catch (PlatformAccessDenied) {
                // Expected denial.
            }

            CLI::write('Product entitlement smoke test passed: freemium, purchase, expiry, feature inheritance, tenant isolation, partner grant, MFA session and revocation.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($grantId !== null) {
                $db->table('partner_access_grants')->where('id', $grantId)->delete();
            }
            if ($relationshipId !== null) {
                $db->table('partner_client_relationships')->where('id', $relationshipId)->delete();
            }
            if ($orgs !== []) {
                $db->table('customer_entitlements')->whereIn('organisation_id', array_values($orgs))->delete();
            }
            if ($memberships !== []) {
                $db->table('membership_roles')->whereIn('membership_id', array_values($memberships))->delete();
                $db->table('organisation_memberships')->whereIn('id', array_values($memberships))->delete();
            }
            if ($users !== []) {
                $db->table('platform_user_sessions')->whereIn('user_id', array_values($users))->delete();
            }
            foreach ($featureIds as $featureId) {
                $db->table('product_features')->where('id', $featureId)->delete();
            }
            foreach ($products ?? [] as $key => $productId) {
                $db->table('products')->where('id', $productId)->update(['status' => $productStates[$key]]);
            }
            if ($orgs !== []) {
                $db->table('organisations')->whereIn('id', array_values($orgs))->delete();
            }
            foreach ($users as $userId) {
                $db->table('platform_users')->where('id', $userId)->delete();
            }
        }
    }
}
