<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Preserve the purchased product composition of bundle order items.
 * The checkout workflow must populate this snapshot when the order is placed.
 */
final class AddOrderItemEntitlementSnapshot extends Migration
{
    public function up()
    {
        $this->db->query(
            'ALTER TABLE order_items
             ADD COLUMN entitlement_snapshot_json LONGTEXT NULL AFTER item_description'
        );
    }

    public function down()
    {
        $this->db->query(
            'ALTER TABLE order_items
             DROP COLUMN entitlement_snapshot_json'
        );
    }
}
