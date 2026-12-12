<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Stores globally managed, product-scoped assessment templates and immutable versions. */
final class CreateAssessmentTemplateCatalogue extends Migration
{
    public function up()
    {
        $this->createTable("CREATE TABLE platform_assessment_templates (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id BIGINT UNSIGNED NOT NULL,
            template_key VARCHAR(100) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_by_user_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_assessment_template_product_key (product_id, template_key),
            UNIQUE KEY uq_assessment_template_id_product (id, product_id),
            KEY idx_assessment_template_status (status, product_id),
            CONSTRAINT fk_assessment_template_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_template_creator FOREIGN KEY (created_by_user_id) REFERENCES platform_users(id) ON DELETE SET NULL,
            CONSTRAINT chk_assessment_template_status CHECK (status IN ('draft', 'published', 'retired'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "platform_assessment_templates");

        $this->createTable("CREATE TABLE platform_assessment_template_versions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            template_id BIGINT UNSIGNED NOT NULL,
            version_number INT UNSIGNED NOT NULL,
            schema_version SMALLINT UNSIGNED NOT NULL,
            title_json JSON NOT NULL,
            description_json JSON NULL,
            definition_json JSON NOT NULL,
            content_sha256 CHAR(64) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_by_user_id BIGINT UNSIGNED NULL,
            published_by_user_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            published_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_assessment_template_version (template_id, version_number),
            UNIQUE KEY uq_assessment_template_version_id (id, template_id),
            KEY idx_assessment_template_version_status (template_id, status, version_number),
            CONSTRAINT fk_assessment_version_template FOREIGN KEY (template_id) REFERENCES platform_assessment_templates(id) ON DELETE RESTRICT,
            CONSTRAINT fk_assessment_version_creator FOREIGN KEY (created_by_user_id) REFERENCES platform_users(id) ON DELETE SET NULL,
            CONSTRAINT fk_assessment_version_publisher FOREIGN KEY (published_by_user_id) REFERENCES platform_users(id) ON DELETE SET NULL,
            CONSTRAINT chk_assessment_version_status CHECK (status IN ('draft', 'published', 'retired')),
            CONSTRAINT chk_assessment_version_number CHECK (version_number > 0),
            CONSTRAINT chk_assessment_schema_version CHECK (schema_version > 0)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "platform_assessment_template_versions");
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
        $this->db->query('DROP TABLE IF EXISTS platform_assessment_template_versions');
        $this->db->query('DROP TABLE IF EXISTS platform_assessment_templates');
    }
}
