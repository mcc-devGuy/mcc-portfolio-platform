<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Tenant-scoped assessment sessions and answer records; legacy assessment tables remain untouched. */
final class CreateAssessmentExecutionFoundation extends Migration
{
    public function up()
    {
        $this->createTable("CREATE TABLE platform_assessment_sessions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organisation_id BIGINT UNSIGNED NOT NULL,
            created_by_user_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            template_id BIGINT UNSIGNED NOT NULL,
            template_version_id BIGINT UNSIGNED NOT NULL,
            locale_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'in_progress',
            title_snapshot_json JSON NOT NULL,
            definition_snapshot_json JSON NOT NULL,
            started_at DATETIME NOT NULL,
            last_saved_at DATETIME NULL,
            submitted_at DATETIME NULL,
            expires_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_assessment_session_id_org (id, organisation_id),
            KEY idx_assessment_session_org_status (organisation_id, status, updated_at),
            KEY idx_assessment_session_owner (organisation_id, created_by_user_id, created_at),
            CONSTRAINT fk_assessment_session_org FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_session_owner FOREIGN KEY (organisation_id, created_by_user_id) REFERENCES organisation_memberships(organisation_id, user_id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_session_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_session_template_product FOREIGN KEY (template_id, product_id) REFERENCES platform_assessment_templates(id, product_id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_session_version_template FOREIGN KEY (template_version_id, template_id) REFERENCES platform_assessment_template_versions(id, template_id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_session_locale FOREIGN KEY (locale_id) REFERENCES ref_locales(id) ON DELETE RESTRICT,
            CONSTRAINT chk_assessment_session_status CHECK (status IN ('in_progress', 'submitted', 'withdrawn', 'expired'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "platform_assessment_sessions");

        $this->createTable("CREATE TABLE platform_assessment_session_answers (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organisation_id BIGINT UNSIGNED NOT NULL,
            session_id BIGINT UNSIGNED NOT NULL,
            question_key VARCHAR(120) NOT NULL,
            answer_json JSON NULL,
            answered_by_user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_assessment_session_answer (session_id, question_key),
            KEY idx_assessment_answer_org_session (organisation_id, session_id),
            CONSTRAINT fk_assessment_answer_session FOREIGN KEY (session_id, organisation_id) REFERENCES platform_assessment_sessions(id, organisation_id) ON DELETE CASCADE,
            CONSTRAINT fk_assessment_answer_actor FOREIGN KEY (organisation_id, answered_by_user_id) REFERENCES organisation_memberships(organisation_id, user_id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "platform_assessment_session_answers");
    }

    private function createTable(string $sql, string $table): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();
            $detail = is_array($error) ? trim((string) ($error['message'] ?? '')) : '';
            throw new \RuntimeException('Unable to create ' . $table . '.' . ($detail !== '' ? ' Database: ' . $detail : ''));
        }
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS platform_assessment_session_answers');
        $this->db->query('DROP TABLE IF EXISTS platform_assessment_sessions');
    }
}
