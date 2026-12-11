<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Durable billing event intake, subscription dunning state and reconciliation ledger. */
final class CreateBillingReliabilityLedgers extends Migration
{
    public function up()
    {
        $this->db->query(
            'ALTER TABLE payment_transactions
             ADD UNIQUE KEY uq_payment_transaction_tenant (id, organisation_id)'
        );

        $this->db->query(
            'CREATE TABLE payment_provider_events (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                provider VARCHAR(40) NOT NULL,
                provider_event_id VARCHAR(180) NOT NULL,
                event_type VARCHAR(80) NOT NULL,
                organisation_id BIGINT UNSIGNED NULL,
                payment_transaction_id BIGINT UNSIGNED NULL,
                payload_sha256 CHAR(64) NOT NULL,
                signature_verified_at DATETIME NOT NULL,
                received_at DATETIME NOT NULL,
                processed_at DATETIME NULL,
                claimed_at DATETIME NULL,
                lease_expires_at DATETIME NULL,
                claim_token CHAR(36) NULL,
                status VARCHAR(24) NOT NULL DEFAULT \'pending\',
                attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                last_error VARCHAR(500) NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_provider_event (provider, provider_event_id),
                KEY idx_provider_event_queue (status, received_at, id),
                KEY idx_provider_event_tenant (organisation_id, payment_transaction_id),
                CONSTRAINT fk_provider_event_org FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON DELETE RESTRICT,
                CONSTRAINT fk_provider_event_payment_tenant FOREIGN KEY (payment_transaction_id, organisation_id) REFERENCES payment_transactions(id, organisation_id) ON DELETE RESTRICT,
                CONSTRAINT chk_provider_event_status CHECK (status IN (\'pending\', \'processing\', \'processed\', \'rejected\', \'failed\')),
                CONSTRAINT chk_provider_event_tenant_pair CHECK (
                    (organisation_id IS NULL AND payment_transaction_id IS NULL)
                    OR (organisation_id IS NOT NULL AND payment_transaction_id IS NOT NULL)
                )
            ) ENGINE=InnoDB'
        );

        $this->db->query(
            'CREATE TABLE subscription_billing_state (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organisation_id BIGINT UNSIGNED NOT NULL,
                subscription_id BIGINT UNSIGNED NOT NULL,
                grace_period_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                failure_count INT UNSIGNED NOT NULL DEFAULT 0,
                grace_until DATETIME NULL,
                next_retry_at DATETIME NULL,
                last_failure_at DATETIME NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_subscription_billing_state (organisation_id, subscription_id),
                KEY idx_subscription_billing_retry (next_retry_at),
                KEY idx_subscription_billing_grace (grace_until),
                CONSTRAINT fk_subscription_billing_org FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON DELETE CASCADE,
                CONSTRAINT fk_subscription_billing_subscription FOREIGN KEY (subscription_id, organisation_id) REFERENCES subscriptions(id, organisation_id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );

        $this->db->query(
            'CREATE TABLE payment_adjustments (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organisation_id BIGINT UNSIGNED NOT NULL,
                payment_transaction_id BIGINT UNSIGNED NOT NULL,
                provider VARCHAR(40) NOT NULL,
                provider_adjustment_id VARCHAR(180) NOT NULL,
                adjustment_type VARCHAR(24) NOT NULL,
                amount DECIMAL(13,4) NOT NULL,
                currency_id BIGINT UNSIGNED NOT NULL,
                effective_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_provider_adjustment (provider, provider_adjustment_id),
                KEY idx_payment_adjustment_tenant (organisation_id, payment_transaction_id),
                CONSTRAINT fk_payment_adjustment_org FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON DELETE RESTRICT,
                CONSTRAINT fk_payment_adjustment_payment_tenant FOREIGN KEY (payment_transaction_id, organisation_id) REFERENCES payment_transactions(id, organisation_id) ON DELETE RESTRICT,
                CONSTRAINT fk_payment_adjustment_currency FOREIGN KEY (currency_id) REFERENCES ref_currencies(id) ON DELETE RESTRICT,
                CONSTRAINT chk_payment_adjustment_type CHECK (adjustment_type IN (\'refund\', \'chargeback\')),
                CONSTRAINT chk_payment_adjustment_amount CHECK (amount > 0)
            ) ENGINE=InnoDB'
        );

        $this->db->query(
            'CREATE TABLE billing_reconciliation_issues (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organisation_id BIGINT UNSIGNED NOT NULL,
                subscription_id BIGINT UNSIGNED NULL,
                payment_transaction_id BIGINT UNSIGNED NULL,
                issue_key VARCHAR(120) NOT NULL,
                issue_type VARCHAR(60) NOT NULL,
                details_json LONGTEXT NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT \'open\',
                first_detected_at DATETIME NOT NULL,
                last_detected_at DATETIME NOT NULL,
                resolved_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_billing_reconciliation_issue (organisation_id, issue_key),
                KEY idx_billing_reconciliation_open (organisation_id, status, last_detected_at),
                CONSTRAINT fk_billing_recon_org FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON DELETE RESTRICT,
                CONSTRAINT fk_billing_recon_subscription FOREIGN KEY (subscription_id, organisation_id) REFERENCES subscriptions(id, organisation_id) ON DELETE RESTRICT,
                CONSTRAINT fk_billing_recon_payment_tenant FOREIGN KEY (payment_transaction_id, organisation_id) REFERENCES payment_transactions(id, organisation_id) ON DELETE RESTRICT
            ) ENGINE=InnoDB'
        );
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS billing_reconciliation_issues');
        $this->db->query('DROP TABLE IF EXISTS payment_adjustments');
        $this->db->query('DROP TABLE IF EXISTS subscription_billing_state');
        $this->db->query('DROP TABLE IF EXISTS payment_provider_events');
        $this->db->query('ALTER TABLE payment_transactions DROP INDEX uq_payment_transaction_tenant');
    }
}
