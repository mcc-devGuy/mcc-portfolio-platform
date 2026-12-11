<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Make source-backed entitlement issuance idempotent per organisation,
 * source record and product. Nullable source IDs remain available for
 * manually provisioned/free entitlements.
 */
final class AddEntitlementSourceIdempotency extends Migration
{
    public function up()
    {
        $this->db->query(
            'ALTER TABLE customer_entitlements
             ADD UNIQUE KEY uq_customer_entitlement_source_product
             (organisation_id, source_type, source_id, product_id)'
        );
    }

    public function down()
    {
        $this->db->query(
            'ALTER TABLE customer_entitlements
             DROP INDEX uq_customer_entitlement_source_product'
        );
    }
}
