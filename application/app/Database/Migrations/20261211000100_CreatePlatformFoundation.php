<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creates the shared, tenant-aware platform foundation.
 *
 * This migration creates structure only. It does not create customers,
 * credentials, products for sale, or production data.
 */
class CreatePlatformFoundation extends Migration
{
    public function up()
    {
        $this->create('ref_countries', [
            'id' => $this->id(),
            'iso2' => ['type' => 'CHAR', 'constraint' => 2],
            'iso3' => ['type' => 'CHAR', 'constraint' => 3, 'null' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'eu_member' => ['type' => 'BOOLEAN', 'default' => false],
            'euro_area_member' => ['type' => 'BOOLEAN', 'default' => false],
            'active' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['iso2', true], ['iso3']]);

        $this->create('ref_currencies', [
            'id' => $this->id(),
            'code' => ['type' => 'CHAR', 'constraint' => 3],
            'name' => ['type' => 'VARCHAR', 'constraint' => 80],
            'minor_unit' => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 2],
            'active' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['code', true]]);

        $this->create('ref_country_currencies', [
            'id' => $this->id(),
            'country_id' => $this->fk(),
            'currency_id' => $this->fk(),
            'valid_from' => ['type' => 'DATE'],
            'valid_until' => ['type' => 'DATE', 'null' => true],
            'is_primary' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => $this->createdAt(),
        ], [['country_id', 'currency_id', 'valid_from', true], ['currency_id']], [
            ['country_id', 'ref_countries', 'id', 'RESTRICT'],
            ['currency_id', 'ref_currencies', 'id', 'RESTRICT'],
        ]);

        $this->create('ref_exchange_rates', [
            'id' => $this->id(),
            'base_currency_id' => $this->fk(),
            'quote_currency_id' => $this->fk(),
            'rate' => ['type' => 'DECIMAL', 'constraint' => '20,10'],
            'rate_source' => ['type' => 'VARCHAR', 'constraint' => 100],
            'effective_at' => ['type' => 'DATETIME'],
            'created_at' => $this->createdAt(),
        ], [['base_currency_id', 'quote_currency_id', 'effective_at', true]], [
            ['base_currency_id', 'ref_currencies', 'id', 'RESTRICT'],
            ['quote_currency_id', 'ref_currencies', 'id', 'RESTRICT'],
        ]);

        $this->create('ref_locales', [
            'id' => $this->id(),
            'code' => ['type' => 'VARCHAR', 'constraint' => 12],
            'language_name' => ['type' => 'VARCHAR', 'constraint' => 80],
            'native_name' => ['type' => 'VARCHAR', 'constraint' => 80],
            'active' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['code', true]]);

        $this->create('ref_jurisdictions', [
            'id' => $this->id(),
            'code' => ['type' => 'VARCHAR', 'constraint' => 32],
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'jurisdiction_type' => ['type' => 'VARCHAR', 'constraint' => 24],
            'parent_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'country_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'active' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['code', true], ['parent_id'], ['country_id']], [
            ['parent_id', 'ref_jurisdictions', 'id', 'SET NULL'],
            ['country_id', 'ref_countries', 'id', 'SET NULL'],
        ]);

        $this->create('platform_users', [
            'id' => $this->id(),
            'email' => ['type' => 'VARCHAR', 'constraint' => 254],
            'email_normalized' => ['type' => 'VARCHAR', 'constraint' => 254],
            'password_hash' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'display_name' => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
            'preferred_locale_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'account_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'pending'],
            'email_verified_at' => ['type' => 'DATETIME', 'null' => true],
            'last_login_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
            'deleted_at' => ['type' => 'DATETIME', 'null' => true],
        ], [['email_normalized', true], ['preferred_locale_id']], [
            ['preferred_locale_id', 'ref_locales', 'id', 'SET NULL'],
        ]);

        $this->create('user_auth_identities', [
            'id' => $this->id(),
            'user_id' => $this->fk(),
            'provider' => ['type' => 'VARCHAR', 'constraint' => 40],
            'provider_subject' => ['type' => 'VARCHAR', 'constraint' => 255],
            'email_at_provider' => ['type' => 'VARCHAR', 'constraint' => 254, 'null' => true],
            'linked_at' => ['type' => 'DATETIME'],
            'last_authenticated_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['provider', 'provider_subject', true], ['user_id', 'provider', true]], [
            ['user_id', 'platform_users', 'id', 'CASCADE'],
        ]);

        $this->create('user_password_reset_tokens', [
            'id' => $this->id(),
            'user_id' => $this->fk(),
            'token_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'expires_at' => ['type' => 'DATETIME'],
            'used_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['token_hash', true], ['user_id'], ['expires_at']], [
            ['user_id', 'platform_users', 'id', 'CASCADE'],
        ]);

        $this->create('organisations', [
            'id' => $this->id(),
            'organisation_type' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'business'],
            'legal_name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'display_name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'registration_number' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'vat_number' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'country_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'default_locale_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'default_currency_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'organisation_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'active'],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
            'deleted_at' => ['type' => 'DATETIME', 'null' => true],
        ], [['country_id'], ['default_locale_id'], ['default_currency_id']], [
            ['country_id', 'ref_countries', 'id', 'SET NULL'],
            ['default_locale_id', 'ref_locales', 'id', 'SET NULL'],
            ['default_currency_id', 'ref_currencies', 'id', 'SET NULL'],
        ]);

        $this->create('organisation_memberships', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'user_id' => $this->fk(),
            'membership_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'invited'],
            'joined_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['organisation_id', 'user_id', true], ['user_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            ['user_id', 'platform_users', 'id', 'CASCADE'],
        ]);

        $this->create('access_roles', [
            'id' => $this->id(),
            'role_key' => ['type' => 'VARCHAR', 'constraint' => 80],
            'name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'scope_type' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'organisation'],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_system' => ['type' => 'BOOLEAN', 'default' => false],
            'created_at' => $this->createdAt(),
        ], [['role_key', true]]);

        $this->create('access_permissions', [
            'id' => $this->id(),
            'permission_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['permission_key', true]]);

        $this->create('role_permissions', [
            'id' => $this->id(),
            'role_id' => $this->fk(),
            'permission_id' => $this->fk(),
            'created_at' => $this->createdAt(),
        ], [['role_id', 'permission_id', true]], [
            ['role_id', 'access_roles', 'id', 'CASCADE'],
            ['permission_id', 'access_permissions', 'id', 'CASCADE'],
        ]);

        $this->create('membership_roles', [
            'id' => $this->id(),
            'membership_id' => $this->fk(),
            'role_id' => $this->fk(),
            'created_at' => $this->createdAt(),
        ], [['membership_id', 'role_id', true]], [
            ['membership_id', 'organisation_memberships', 'id', 'CASCADE'],
            ['role_id', 'access_roles', 'id', 'RESTRICT'],
        ]);

        $this->create('organisation_invitations', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'invited_email_normalized' => ['type' => 'VARCHAR', 'constraint' => 254],
            'invited_by_user_id' => $this->fk(),
            'intended_role_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'token_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'invitation_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'pending'],
            'expires_at' => ['type' => 'DATETIME'],
            'accepted_at' => ['type' => 'DATETIME', 'null' => true],
            'revoked_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['token_hash', true], ['organisation_id', 'invited_email_normalized', 'invitation_status']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['organisation_id', 'invited_by_user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
            ['intended_role_id', 'access_roles', 'id', 'SET NULL'],
        ]);

        $this->create('partner_client_relationships', [
            'id' => $this->id(),
            'partner_organisation_id' => $this->fk(),
            'client_organisation_id' => $this->fk(),
            'relationship_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'pending'],
            'requested_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'approved_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'starts_at' => ['type' => 'DATETIME', 'null' => true],
            'ends_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['partner_organisation_id', 'client_organisation_id', true], ['client_organisation_id']], [
            ['partner_organisation_id', 'organisations', 'id', 'RESTRICT'],
            ['client_organisation_id', 'organisations', 'id', 'RESTRICT'],
            ['requested_by_user_id', 'platform_users', 'id', 'SET NULL'],
            ['approved_by_user_id', 'platform_users', 'id', 'SET NULL'],
        ]);

        $this->create('partner_access_grants', [
            'id' => $this->id(),
            'relationship_id' => $this->fk(),
            'granted_by_user_id' => $this->fk(),
            'scope_type' => ['type' => 'VARCHAR', 'constraint' => 32],
            'scope_key' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'access_level' => ['type' => 'VARCHAR', 'constraint' => 24],
            'starts_at' => ['type' => 'DATETIME'],
            'expires_at' => ['type' => 'DATETIME', 'null' => true],
            'revoked_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['relationship_id'], ['granted_by_user_id']], [
            ['relationship_id', 'partner_client_relationships', 'id', 'CASCADE'],
            ['granted_by_user_id', 'platform_users', 'id', 'RESTRICT'],
        ]);

        $this->create('products', [
            'id' => $this->id(),
            'product_key' => ['type' => 'VARCHAR', 'constraint' => 80],
            'product_type' => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'digital_tool'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'planned'],
            'default_locale_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['product_key', true]], [
            ['default_locale_id', 'ref_locales', 'id', 'SET NULL'],
        ]);

        $this->create('product_versions', [
            'id' => $this->id(),
            'product_id' => $this->fk(),
            'version' => ['type' => 'VARCHAR', 'constraint' => 40],
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'draft'],
            'released_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['product_id', 'version', true]], [
            ['product_id', 'products', 'id', 'CASCADE'],
        ]);

        $this->create('product_translations', [
            'id' => $this->id(),
            'product_id' => $this->fk(),
            'locale_id' => $this->fk(),
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'short_description' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'description' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['product_id', 'locale_id', true]], [
            ['product_id', 'products', 'id', 'CASCADE'],
            ['locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('product_features', [
            'id' => $this->id(),
            'product_id' => $this->fk(),
            'feature_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'description' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'is_active' => ['type' => 'BOOLEAN', 'default' => false],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['product_id', 'feature_key', true]], [
            ['product_id', 'products', 'id', 'CASCADE'],
        ]);
    }

    public function down()
    {
        foreach ([
            'product_features', 'product_translations', 'product_versions', 'products',
            'partner_access_grants', 'partner_client_relationships', 'membership_roles',
            'role_permissions', 'access_permissions', 'access_roles',
            'partner_access_grants', 'partner_client_relationships', 'organisation_invitations', 'membership_roles', 'role_permissions', 'access_permissions', 'access_roles', 'organisation_memberships', 'organisations', 'user_password_reset_tokens', 'user_auth_identities', 'platform_users',
            'ref_jurisdictions', 'ref_locales', 'ref_exchange_rates', 'ref_country_currencies', 'ref_currencies', 'ref_countries',
        ] as $table) {
            $this->forge->dropTable($table, true);
        }
    }

    private function create(string $table, array $fields, array $keys = [], array $foreignKeys = []): void
    {
        $this->forge->addField($fields);
        $this->forge->addKey('id', true);
        foreach ($keys as $key) {
            $unique = is_array($key) && end($key) === true;
            $columns = $unique ? array_slice($key, 0, -1) : $key;
            $this->forge->addKey($columns, false, $unique);
        }
        foreach ($foreignKeys as $foreignKey) {
            [$field, $referencedTable, $referencedField, $onDelete] = $foreignKey;
            $this->forge->addForeignKey($field, $referencedTable, $referencedField, 'CASCADE', $onDelete);
        }
        $this->forge->createTable($table, true, [
            'ENGINE' => 'InnoDB',
            'CHARACTER SET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    private function id(): array
    {
        return ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true];
    }

    private function fk(): array
    {
        return ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true];
    }

    private function createdAt(): array
    {
        return ['type' => 'DATETIME'];
    }

    private function updatedAt(): array
    {
        return ['type' => 'DATETIME', 'null' => true];
    }
}
