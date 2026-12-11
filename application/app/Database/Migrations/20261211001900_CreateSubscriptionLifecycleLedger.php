<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Durable, tenant-scoped subscription periods and append-only lifecycle events. */
final class CreateSubscriptionLifecycleLedger extends Migration
{
    public function up()
    {
        $this->db->query(
            'CREATE TABLE subscription_periods (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organisation_id BIGINT UNSIGNED NOT NULL,
                subscription_id BIGINT UNSIGNED NOT NULL,
                payment_transaction_id BIGINT UNSIGNED NOT NULL,
                period_start DATETIME NOT NULL,
                period_end DATETIME NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT \'active\',
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_subscription_period_start (organisation_id, subscription_id, period_start),
                UNIQUE KEY uq_subscription_period_payment (organisation_id, payment_transaction_id),
                KEY idx_subscription_period_end (organisation_id, subscription_id, period_end),
                CONSTRAINT fk_subscription_period_org FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON DELETE CASCADE,
                CONSTRAINT fk_subscription_period_subscription FOREIGN KEY (subscription_id, organisation_id) REFERENCES subscriptions(id, organisation_id) ON DELETE CASCADE,
                CONSTRAINT fk_subscription_period_payment FOREIGN KEY (payment_transaction_id, organisation_id) REFERENCES payment_transactions(id, organisation_id) ON DELETE RESTRICT,
                CONSTRAINT chk_subscription_period_range CHECK (period_end > period_start)
            ) ENGINE=InnoDB'
        );

        $this->db->query(
            'CREATE TABLE subscription_lifecycle_events (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organisation_id BIGINT UNSIGNED NOT NULL,
                subscription_id BIGINT UNSIGNED NOT NULL,
                event_type VARCHAR(40) NOT NULL,
                event_key VARCHAR(120) NOT NULL,
                payload_json LONGTEXT NULL,
                occurred_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_subscription_lifecycle_event_key (organisation_id, event_key),
                KEY idx_subscription_lifecycle_history (organisation_id, subscription_id, occurred_at, id),
                CONSTRAINT fk_subscription_event_org FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON DELETE CASCADE,
                CONSTRAINT fk_subscription_event_subscription FOREIGN KEY (subscription_id, organisation_id) REFERENCES subscriptions(id, organisation_id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS subscription_lifecycle_events');
        $this->db->query('DROP TABLE IF EXISTS subscription_periods');
    }
}
