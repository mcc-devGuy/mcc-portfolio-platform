<?php

declare(strict_types=1);

namespace App\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;

/** Tenant-scoped reviewer assignments and immutable human-review result snapshots. */
final class CreateAssessmentReviewResultsFoundation extends Migration
{
    public function up()
    {
        $this->createTable("CREATE TABLE platform_assessment_review_assignments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organisation_id BIGINT UNSIGNED NOT NULL,
            session_id BIGINT UNSIGNED NOT NULL,
            review_round INT UNSIGNED NOT NULL,
            assigned_reviewer_user_id BIGINT UNSIGNED NOT NULL,
            assigned_by_user_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'assigned',
            assigned_at DATETIME NOT NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_assessment_review_assignment_org (id, organisation_id),
            UNIQUE KEY uq_assessment_review_round (session_id, review_round),
            KEY idx_assessment_review_queue (organisation_id, assigned_reviewer_user_id, status, assigned_at),
            CONSTRAINT fk_assessment_review_session FOREIGN KEY (session_id, organisation_id) REFERENCES platform_assessment_sessions(id, organisation_id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_review_reviewer FOREIGN KEY (organisation_id, assigned_reviewer_user_id) REFERENCES organisation_memberships(organisation_id, user_id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_review_assigner FOREIGN KEY (organisation_id, assigned_by_user_id) REFERENCES organisation_memberships(organisation_id, user_id) ON DELETE RESTRICT,
            CONSTRAINT chk_assessment_review_status CHECK (status IN ('assigned', 'in_review', 'completed', 'cancelled'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "platform_assessment_review_assignments");

        $this->createTable("CREATE TABLE platform_assessment_review_snapshots (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organisation_id BIGINT UNSIGNED NOT NULL,
            session_id BIGINT UNSIGNED NOT NULL,
            assignment_id BIGINT UNSIGNED NOT NULL,
            result_version INT UNSIGNED NOT NULL,
            reviewer_user_id BIGINT UNSIGNED NOT NULL,
            outcome VARCHAR(32) NOT NULL,
            summary_text TEXT NOT NULL,
            findings_json JSON NOT NULL,
            limitations_text TEXT NULL,
            submitted_answers_sha256 CHAR(64) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_assessment_result_session_version (session_id, result_version),
            UNIQUE KEY uq_assessment_result_assignment (assignment_id),
            KEY idx_assessment_result_org_session (organisation_id, session_id, created_at),
            CONSTRAINT fk_assessment_result_assignment FOREIGN KEY (assignment_id, organisation_id) REFERENCES platform_assessment_review_assignments(id, organisation_id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_result_session FOREIGN KEY (session_id, organisation_id) REFERENCES platform_assessment_sessions(id, organisation_id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_result_reviewer FOREIGN KEY (organisation_id, reviewer_user_id) REFERENCES organisation_memberships(organisation_id, user_id) ON DELETE RESTRICT,
            CONSTRAINT chk_assessment_result_outcome CHECK (outcome IN ('accepted', 'changes_requested', 'unable_to_assess'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "platform_assessment_review_snapshots");
    }

    private function createTable(string $sql, string $table): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();
            $detail = is_array($error) ? trim((string) ($error['message'] ?? '')) : '';
            throw new \\RuntimeException('Unable to create ' . $table . '.' . ($detail !== '' ? ' Database: ' . $detail : ''));
        }
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS platform_assessment_review_snapshots');
        $this->db->query('DROP TABLE IF EXISTS platform_assessment_review_assignments');
    }
}
