<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Reconciles the organisation invitation table for installations where the
 * original platform foundation migration was recorded but the table is absent.
 *
 * This migration is deliberately non-destructive on rollback because the table
 * may have been created by the original foundation migration on other installs.
 */
final class EnsureOrganisationInvitations extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('organisation_invitations')) {
            return;
        }

        $this->db->query(<<<'SQL'
CREATE TABLE organisation_invitations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organisation_id BIGINT UNSIGNED NOT NULL,
    invited_email_normalized VARCHAR(254) NOT NULL,
    invited_by_user_id BIGINT UNSIGNED NOT NULL,
    intended_role_id BIGINT UNSIGNED NULL,
    token_hash CHAR(64) NOT NULL,
    invitation_status VARCHAR(24) NOT NULL DEFAULT 'pending',
    expires_at DATETIME NOT NULL,
    accepted_at DATETIME NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_org_invitation_token (token_hash),
    KEY idx_org_invitation_lookup (organisation_id, invited_email_normalized, invitation_status),
    CONSTRAINT fk_org_invitation_organisation
        FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_org_invitation_inviter
        FOREIGN KEY (organisation_id, invited_by_user_id)
        REFERENCES organisation_memberships (organisation_id, user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_org_invitation_role
        FOREIGN KEY (intended_role_id) REFERENCES access_roles (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down()
    {
        // Intentionally retained: this table is part of the shared platform
        // foundation and may predate this reconciliation migration.
    }
}
