<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds flexible commercial models. Payment card data is never stored here.
 */
class CreateCommercialFoundation extends Migration
{
    public function up()
    {
        $this->create('product_plans', [
            'id' => $this->id(),
            'product_id' => $this->fk(),
            'plan_key' => ['type' => 'VARCHAR', 'constraint' => 80],
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'description' => ['type' => 'TEXT', 'null' => true],
            'billing_model' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'subscription'],
            'is_active' => ['type' => 'BOOLEAN', 'default' => false],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['product_id', 'plan_key', true]], [
            ['product_id', 'products', 'id', 'CASCADE'],
        ]);

        $this->create('plan_translations', [
            'id' => $this->id(),
            'plan_id' => $this->fk(),
            'locale_id' => $this->fk(),
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'description' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ], [['plan_id', 'locale_id', true]], [
            ['plan_id', 'product_plans', 'id', 'CASCADE'],
            ['locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('plan_prices', [
            'id' => $this->id(),
            'plan_id' => $this->fk(),
            'currency_id' => $this->fk(),
            'amount' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'billing_interval' => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'one_time'],
            'interval_count' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 1],
            'tax_treatment' => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'to_be_determined'],
            'tax_jurisdiction_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'valid_from' => ['type' => 'DATETIME'],
            'valid_until' => ['type' => 'DATETIME', 'null' => true],
            'is_active' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => $this->createdAt(),
        ], [['plan_id', 'currency_id'], ['tax_jurisdiction_id']], [
            ['plan_id', 'product_plans', 'id', 'CASCADE'],
            ['currency_id', 'ref_currencies', 'id', 'RESTRICT'],
            ['tax_jurisdiction_id', 'ref_jurisdictions', 'id', 'SET NULL'],
        ]);

        $this->create('product_bundles', [
            'id' => $this->id(),
            'bundle_key' => ['type' => 'VARCHAR', 'constraint' => 80],
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'description' => ['type' => 'TEXT', 'null' => true],
            'is_active' => ['type' => 'BOOLEAN', 'default' => false],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['bundle_key', true]]);

        $this->create('bundle_translations', [
            'id' => $this->id(),
            'bundle_id' => $this->fk(),
            'locale_id' => $this->fk(),
            'name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'description' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ], [['bundle_id', 'locale_id', true]], [
            ['bundle_id', 'product_bundles', 'id', 'CASCADE'],
            ['locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('bundle_items', [
            'id' => $this->id(),
            'bundle_id' => $this->fk(),
            'product_id' => $this->fk(),
            'plan_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['bundle_id', 'product_id', true], ['plan_id']], [
            ['bundle_id', 'product_bundles', 'id', 'CASCADE'],
            ['product_id', 'products', 'id', 'RESTRICT'],
            ['plan_id', 'product_plans', 'id', 'SET NULL'],
        ]);

        $this->create('bundle_prices', [
            'id' => $this->id(),
            'bundle_id' => $this->fk(),
            'currency_id' => $this->fk(),
            'amount' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'billing_interval' => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'one_time'],
            'interval_count' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 1],
            'tax_treatment' => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'to_be_determined'],
            'tax_jurisdiction_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'valid_from' => ['type' => 'DATETIME'],
            'valid_until' => ['type' => 'DATETIME', 'null' => true],
            'is_active' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => $this->createdAt(),
        ], [['bundle_id'], ['currency_id'], ['tax_jurisdiction_id']], [
            ['bundle_id', 'product_bundles', 'id', 'CASCADE'],
            ['currency_id', 'ref_currencies', 'id', 'RESTRICT'],
            ['tax_jurisdiction_id', 'ref_jurisdictions', 'id', 'SET NULL'],
        ]);

        $this->create('billing_profiles', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'legal_name' => ['type' => 'VARCHAR', 'constraint' => 200],
            'address_line_1' => ['type' => 'VARCHAR', 'constraint' => 200],
            'address_line_2' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'postal_code' => ['type' => 'VARCHAR', 'constraint' => 24],
            'city' => ['type' => 'VARCHAR', 'constraint' => 120],
            'country_id' => $this->fk(),
            'vat_number' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['organisation_id'], ['user_id'], ['country_id'], ['id', 'organisation_id', true]], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['organisation_id', 'user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
            ['country_id', 'ref_countries', 'id', 'RESTRICT'],
        ]);

        $this->create('subscriptions', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'bundle_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'bundle_price_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'pending'],
            'currency_id' => $this->fk(),
            'started_at' => ['type' => 'DATETIME', 'null' => true],
            'current_period_start' => ['type' => 'DATETIME', 'null' => true],
            'current_period_end' => ['type' => 'DATETIME', 'null' => true],
            'cancel_at_period_end' => ['type' => 'BOOLEAN', 'default' => false],
            'cancelled_at' => ['type' => 'DATETIME', 'null' => true],
            'external_reference' => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['organisation_id'], ['user_id'], ['bundle_id'], ['bundle_price_id'], ['currency_id'], ['id', 'organisation_id', true]], [
            ['organisation_id', 'organisations', 'id', 'RESTRICT'],
            [['organisation_id', 'user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
            ['bundle_id', 'product_bundles', 'id', 'SET NULL'],
            ['bundle_price_id', 'bundle_prices', 'id', 'SET NULL'],
            ['currency_id', 'ref_currencies', 'id', 'RESTRICT'],
        ]);

        $this->create('subscription_items', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'subscription_id' => $this->fk(),
            'product_id' => $this->fk(),
            'plan_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'plan_price_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'quantity' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
            'unit_amount' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'created_at' => $this->createdAt(),
        ], [['organisation_id', 'subscription_id'], ['product_id'], ['plan_id'], ['plan_price_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['subscription_id', 'organisation_id'], 'subscriptions', ['id', 'organisation_id'], 'CASCADE'],
            ['product_id', 'products', 'id', 'RESTRICT'],
            ['plan_id', 'product_plans', 'id', 'SET NULL'],
            ['plan_price_id', 'plan_prices', 'id', 'SET NULL'],
        ]);

        $this->create('customer_orders', [
            'id' => $this->id(),
            'order_number' => ['type' => 'VARCHAR', 'constraint' => 40],
            'organisation_id' => $this->fk(),
            'user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'billing_profile_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'currency_id' => $this->fk(),
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'draft'],
            'subtotal' => ['type' => 'DECIMAL', 'constraint' => '13,4', 'default' => 0],
            'tax_total' => ['type' => 'DECIMAL', 'constraint' => '13,4', 'default' => 0],
            'grand_total' => ['type' => 'DECIMAL', 'constraint' => '13,4', 'default' => 0],
            'placed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['order_number', true], ['organisation_id'], ['user_id'], ['currency_id'], ['id', 'organisation_id', true]], [
            ['organisation_id', 'organisations', 'id', 'RESTRICT'],
            [['organisation_id', 'user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
            [['billing_profile_id', 'organisation_id'], 'billing_profiles', ['id', 'organisation_id'], 'RESTRICT'],
            ['currency_id', 'ref_currencies', 'id', 'RESTRICT'],
        ]);

        $this->create('order_items', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'order_id' => $this->fk(),
            'product_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'plan_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'bundle_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'plan_price_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'bundle_price_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'item_description' => ['type' => 'VARCHAR', 'constraint' => 255],
            'quantity' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
            'unit_amount' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'tax_rate' => ['type' => 'DECIMAL', 'constraint' => '7,4', 'default' => 0],
            'tax_category' => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'unspecified'],
            'tax_jurisdiction_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'tax_amount' => ['type' => 'DECIMAL', 'constraint' => '13,4', 'default' => 0],
            'line_total' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'created_at' => $this->createdAt(),
        ], [['organisation_id', 'order_id'], ['product_id'], ['plan_id'], ['bundle_id'], ['plan_price_id'], ['bundle_price_id'], ['tax_jurisdiction_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['order_id', 'organisation_id'], 'customer_orders', ['id', 'organisation_id'], 'CASCADE'],
            ['product_id', 'products', 'id', 'SET NULL'],
            ['plan_id', 'product_plans', 'id', 'SET NULL'],
            ['bundle_id', 'product_bundles', 'id', 'SET NULL'],
            ['plan_price_id', 'plan_prices', 'id', 'SET NULL'],
            ['bundle_price_id', 'bundle_prices', 'id', 'SET NULL'],
            ['tax_jurisdiction_id', 'ref_jurisdictions', 'id', 'SET NULL'],
        ]);

        $this->create('payment_transactions', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'order_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'subscription_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'provider' => ['type' => 'VARCHAR', 'constraint' => 40],
            'provider_reference' => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'idempotency_key' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'currency_id' => $this->fk(),
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'pending'],
            'processed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['organisation_id', 'order_id'], ['organisation_id', 'subscription_id'], ['provider_reference'], ['provider', 'idempotency_key', true], ['currency_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['order_id', 'organisation_id'], 'customer_orders', ['id', 'organisation_id'], 'RESTRICT'],
            [['subscription_id', 'organisation_id'], 'subscriptions', ['id', 'organisation_id'], 'RESTRICT'],
            ['currency_id', 'ref_currencies', 'id', 'RESTRICT'],
        ]);

        $this->create('customer_entitlements', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'product_id' => $this->fk(),
            'feature_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'source_type' => ['type' => 'VARCHAR', 'constraint' => 24],
            'source_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'active'],
            'starts_at' => ['type' => 'DATETIME'],
            'ends_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['organisation_id'], ['user_id'], ['product_id'], ['feature_id'], ['source_type', 'source_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['organisation_id', 'user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
            ['product_id', 'products', 'id', 'CASCADE'],
            ['feature_id', 'product_features', 'id', 'SET NULL'],
        ]);

        $this->create('issued_invoices', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'order_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'subscription_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'invoice_number' => ['type' => 'VARCHAR', 'constraint' => 60],
            'invoice_date' => ['type' => 'DATE'],
            'due_date' => ['type' => 'DATE', 'null' => true],
            'currency_id' => $this->fk(),
            'net_total' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'tax_total' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'gross_total' => ['type' => 'DECIMAL', 'constraint' => '13,4'],
            'billing_snapshot_json' => ['type' => 'LONGTEXT'],
            'tax_breakdown_json' => ['type' => 'LONGTEXT', 'null' => true],
            'invoice_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'issued'],
            'issued_at' => ['type' => 'DATETIME', 'null' => true],
            'voided_at' => ['type' => 'DATETIME', 'null' => true],
            'document_storage_key' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['invoice_number', true], ['organisation_id', 'order_id'], ['organisation_id', 'subscription_id'], ['currency_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['order_id', 'organisation_id'], 'customer_orders', ['id', 'organisation_id'], 'RESTRICT'],
            [['subscription_id', 'organisation_id'], 'subscriptions', ['id', 'organisation_id'], 'RESTRICT'],
            ['currency_id', 'ref_currencies', 'id', 'RESTRICT'],
        ]);
    }

    public function down()
    {
        foreach ([
            'issued_invoices', 'customer_entitlements', 'payment_transactions',
            'order_items', 'customer_orders', 'subscription_items', 'subscriptions',
            'billing_profiles', 'bundle_prices', 'bundle_items', 'bundle_translations', 'product_bundles', 'plan_prices', 'plan_translations',
            'product_plans',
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
