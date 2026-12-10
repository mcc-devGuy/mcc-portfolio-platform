<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds assessment, regulatory-content, learning, service and governance domains.
 * Tenant-owned records always carry organisation_id. Individual customers use
 * a personal organisation, so the same isolation rules apply to B2C and B2B.
 */
class CreateAssessmentLearningAndGovernance extends Migration
{
    public function up()
    {
        $this->create('regulatory_sources', [
            'id' => $this->id(),
            'source_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'authority_name' => ['type' => 'VARCHAR', 'constraint' => 180],
            'title' => ['type' => 'VARCHAR', 'constraint' => 255],
            'source_url' => ['type' => 'VARCHAR', 'constraint' => 1000],
            'source_type' => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'official'],
            'published_at' => ['type' => 'DATE', 'null' => true],
            'last_verified_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['source_key', true]]);

        $this->create('regulatory_rules', [
            'id' => $this->id(),
            'rule_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'jurisdiction_id' => $this->fk(),
            'source_id' => $this->fk(),
            'rule_version' => ['type' => 'VARCHAR', 'constraint' => 40],
            'rule_category' => ['type' => 'VARCHAR', 'constraint' => 32],
            'title' => ['type' => 'VARCHAR', 'constraint' => 255],
            'summary' => ['type' => 'TEXT', 'null' => true],
            'effective_from' => ['type' => 'DATE', 'null' => true],
            'effective_until' => ['type' => 'DATE', 'null' => true],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true],
            'reviewed_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'draft'],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['rule_key', 'rule_version', true], ['jurisdiction_id'], ['source_id']], [
            ['jurisdiction_id', 'ref_jurisdictions', 'id', 'RESTRICT'],
            ['source_id', 'regulatory_sources', 'id', 'RESTRICT'],
            ['reviewed_by_user_id', 'platform_users', 'id', 'SET NULL'],
        ]);

        $this->create('regulatory_rule_translations', [
            'id' => $this->id(),
            'rule_id' => $this->fk(),
            'locale_id' => $this->fk(),
            'title' => ['type' => 'VARCHAR', 'constraint' => 255],
            'summary' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['rule_id', 'locale_id', true]], [
            ['rule_id', 'regulatory_rules', 'id', 'CASCADE'],
            ['locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('product_obligations', [
            'id' => $this->id(),
            'product_id' => $this->fk(),
            'rule_id' => $this->fk(),
            'obligation_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'title' => ['type' => 'VARCHAR', 'constraint' => 255],
            'description' => ['type' => 'TEXT', 'null' => true],
            'applicability_notes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['product_id', 'obligation_key', true], ['rule_id']], [
            ['product_id', 'products', 'id', 'CASCADE'],
            ['rule_id', 'regulatory_rules', 'id', 'RESTRICT'],
        ]);

        $this->create('product_obligation_translations', [
            'id' => $this->id(),
            'obligation_id' => $this->fk(),
            'locale_id' => $this->fk(),
            'title' => ['type' => 'VARCHAR', 'constraint' => 255],
            'description' => ['type' => 'TEXT', 'null' => true],
            'applicability_notes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['obligation_id', 'locale_id', true]], [
            ['obligation_id', 'product_obligations', 'id', 'CASCADE'],
            ['locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('membership_product_roles', [
            'id' => $this->id(),
            'membership_id' => $this->fk(),
            'product_id' => $this->fk(),
            'role_id' => $this->fk(),
            'granted_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'starts_at' => ['type' => 'DATETIME'],
            'expires_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['membership_id', 'product_id', 'role_id', true]], [
            ['membership_id', 'organisation_memberships', 'id', 'CASCADE'],
            ['product_id', 'products', 'id', 'CASCADE'],
            ['role_id', 'access_roles', 'id', 'RESTRICT'],
            ['granted_by_user_id', 'platform_users', 'id', 'SET NULL'],
        ]);

        $this->create('partner_grant_products', [
            'id' => $this->id(),
            'grant_id' => $this->fk(),
            'product_id' => $this->fk(),
            'created_at' => $this->createdAt(),
        ], [['grant_id', 'product_id', true]], [
            ['grant_id', 'partner_access_grants', 'id', 'CASCADE'],
            ['product_id', 'products', 'id', 'CASCADE'],
        ]);

        $this->create('assessment_templates', [
            'id' => $this->id(),
            'product_id' => $this->fk(),
            'template_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'name' => ['type' => 'VARCHAR', 'constraint' => 180],
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'draft'],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['product_id', 'template_key', true]], [
            ['product_id', 'products', 'id', 'CASCADE'],
        ]);

        $this->create('assessment_template_versions', [
            'id' => $this->id(),
            'template_id' => $this->fk(),
            'version' => ['type' => 'VARCHAR', 'constraint' => 40],
            'definition_json' => ['type' => 'LONGTEXT'],
            'published_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['template_id', 'version', true]], [
            ['template_id', 'assessment_templates', 'id', 'CASCADE'],
        ]);

        $this->create('assessments', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'created_by_user_id' => $this->fk(),
            'product_id' => $this->fk(),
            'template_version_id' => $this->fk(),
            'jurisdiction_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'locale_id' => $this->fk(),
            'assessment_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'in_progress'],
            'started_at' => ['type' => 'DATETIME'],
            'completed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['organisation_id'], ['created_by_user_id'], ['product_id'], ['template_version_id'], ['jurisdiction_id'], ['locale_id'], [['id', 'organisation_id', true]]], [
            ['organisation_id', 'organisations', 'id', 'RESTRICT'],
            [['organisation_id', 'created_by_user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
            ['product_id', 'products', 'id', 'RESTRICT'],
            ['template_version_id', 'assessment_template_versions', 'id', 'RESTRICT'],
            ['jurisdiction_id', 'ref_jurisdictions', 'id', 'SET NULL'],
            ['locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('assessment_answers', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'assessment_id' => $this->fk(),
            'question_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'answer_json' => ['type' => 'LONGTEXT', 'null' => true],
            'answered_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['assessment_id', 'question_key', true], ['organisation_id', 'assessment_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['assessment_id', 'organisation_id'], 'assessments', ['id', 'organisation_id'], 'CASCADE'],
            [['organisation_id', 'answered_by_user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
        ]);

        $this->create('assessment_results', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'assessment_id' => $this->fk(),
            'result_version' => ['type' => 'VARCHAR', 'constraint' => 40],
            'result_json' => ['type' => 'LONGTEXT'],
            'limitations_text' => ['type' => 'TEXT', 'null' => true],
            'generated_at' => ['type' => 'DATETIME'],
            'created_at' => $this->createdAt(),
        ], [['assessment_id', 'result_version', true], ['organisation_id', 'assessment_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['assessment_id', 'organisation_id'], 'assessments', ['id', 'organisation_id'], 'CASCADE'],
        ]);

        $this->create('assessment_evidence', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'assessment_id' => $this->fk(),
            'uploaded_by_user_id' => $this->fk(),
            'storage_key' => ['type' => 'VARCHAR', 'constraint' => 255],
            'original_filename' => ['type' => 'VARCHAR', 'constraint' => 255],
            'mime_type' => ['type' => 'VARCHAR', 'constraint' => 120],
            'file_size_bytes' => ['type' => 'BIGINT', 'unsigned' => true],
            'sha256' => ['type' => 'CHAR', 'constraint' => 64],
            'retention_until' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['organisation_id', 'assessment_id'], ['uploaded_by_user_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['assessment_id', 'organisation_id'], 'assessments', ['id', 'organisation_id'], 'CASCADE'],
            [['organisation_id', 'uploaded_by_user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
        ]);

        $this->create('courses', [
            'id' => $this->id(),
            'course_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'course_type' => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'self_paced'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'draft'],
            'default_locale_id' => $this->fk(),
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['course_key', true]], [
            ['default_locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('course_translations', [
            'id' => $this->id(),
            'course_id' => $this->fk(),
            'locale_id' => $this->fk(),
            'title' => ['type' => 'VARCHAR', 'constraint' => 200],
            'description' => ['type' => 'TEXT', 'null' => true],
            'learning_outcomes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['course_id', 'locale_id', true]], [
            ['course_id', 'courses', 'id', 'CASCADE'],
            ['locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('course_products', [
            'id' => $this->id(),
            'course_id' => $this->fk(),
            'product_id' => $this->fk(),
            'relationship_type' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'recommended'],
            'created_at' => $this->createdAt(),
        ], [['course_id', 'product_id', true]], [
            ['course_id', 'courses', 'id', 'CASCADE'],
            ['product_id', 'products', 'id', 'CASCADE'],
        ]);

        $this->create('course_enrolments', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'course_id' => $this->fk(),
            'user_id' => $this->fk(),
            'enrolment_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'active'],
            'enrolled_at' => ['type' => 'DATETIME'],
            'completed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['organisation_id', 'course_id', 'user_id', true], ['id', 'organisation_id', true]], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            ['course_id', 'courses', 'id', 'RESTRICT'],
            [['organisation_id', 'user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
        ]);

        $this->create('course_progress', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'enrolment_id' => $this->fk(),
            'lesson_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'progress_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'completed_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => $this->updatedAt(),
        ], [['enrolment_id', 'lesson_key', true], ['organisation_id', 'enrolment_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['enrolment_id', 'organisation_id'], 'course_enrolments', ['id', 'organisation_id'], 'CASCADE'],
        ]);

        $this->create('service_requests', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'requested_by_user_id' => $this->fk(),
            'related_product_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'related_assessment_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'service_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'request_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'new'],
            'description' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['organisation_id'], ['requested_by_user_id'], ['related_product_id'], ['related_assessment_id'], ['id', 'organisation_id', true]], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['organisation_id', 'requested_by_user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'RESTRICT'],
            ['related_product_id', 'products', 'id', 'SET NULL'],
            [['related_assessment_id', 'organisation_id'], 'assessments', ['id', 'organisation_id'], 'RESTRICT'],
        ]);

        $this->create('service_engagements', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'service_request_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'engagement_reference' => ['type' => 'VARCHAR', 'constraint' => 60],
            'engagement_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'proposed'],
            'starts_at' => ['type' => 'DATETIME', 'null' => true],
            'ends_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['organisation_id', 'engagement_reference', true], ['service_request_id']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['service_request_id', 'organisation_id'], 'service_requests', ['id', 'organisation_id'], 'RESTRICT'],
        ]);

        $this->create('consent_records', [
            'id' => $this->id(),
            'user_id' => $this->fk(),
            'organisation_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'consent_type' => ['type' => 'VARCHAR', 'constraint' => 80],
            'purpose' => ['type' => 'VARCHAR', 'constraint' => 160],
            'policy_version' => ['type' => 'VARCHAR', 'constraint' => 40],
            'granted_at' => ['type' => 'DATETIME'],
            'withdrawn_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['user_id'], ['organisation_id'], ['consent_type', 'purpose', 'policy_version']], [
            ['user_id', 'platform_users', 'id', 'CASCADE'],
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
        ]);

        $this->create('audit_events', [
            'id' => $this->id(),
            'organisation_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'actor_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'event_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'subject_type' => ['type' => 'VARCHAR', 'constraint' => 80],
            'subject_id' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'ip_hash' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'metadata_json' => ['type' => 'LONGTEXT', 'null' => true],
            'occurred_at' => ['type' => 'DATETIME'],
        ], [['organisation_id'], ['actor_user_id'], ['event_key', 'occurred_at']], [
            ['organisation_id', 'organisations', 'id', 'SET NULL'],
            ['actor_user_id', 'platform_users', 'id', 'SET NULL'],
        ]);

        $this->create('data_retention_policies', [
            'id' => $this->id(),
            'policy_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'data_category' => ['type' => 'VARCHAR', 'constraint' => 80],
            'jurisdiction_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'retention_days' => ['type' => 'INT', 'unsigned' => true],
            'trigger_event' => ['type' => 'VARCHAR', 'constraint' => 80],
            'legal_basis_note' => ['type' => 'TEXT', 'null' => true],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true],
            'is_active' => ['type' => 'BOOLEAN', 'default' => false],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['policy_key', 'jurisdiction_id', true], ['jurisdiction_id']], [
            ['jurisdiction_id', 'ref_jurisdictions', 'id', 'SET NULL'],
        ]);

        $this->create('data_deletion_requests', [
            'id' => $this->id(),
            'user_id' => $this->fk(),
            'organisation_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'request_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'request_status' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'received'],
            'requested_at' => ['type' => 'DATETIME'],
            'completed_at' => ['type' => 'DATETIME', 'null' => true],
            'resolution_note' => ['type' => 'TEXT', 'null' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['user_id'], ['organisation_id'], ['request_status']], [
            ['user_id', 'platform_users', 'id', 'RESTRICT'],
            ['organisation_id', 'organisations', 'id', 'SET NULL'],
        ]);

        $this->create('user_notification_preferences', [
            'id' => $this->id(),
            'user_id' => $this->fk(),
            'notification_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'channel' => ['type' => 'VARCHAR', 'constraint' => 24],
            'locale_id' => $this->fk(),
            'is_enabled' => ['type' => 'BOOLEAN', 'default' => true],
            'created_at' => $this->createdAt(),
            'updated_at' => $this->updatedAt(),
        ], [['user_id', 'notification_key', 'channel', true]], [
            ['user_id', 'platform_users', 'id', 'CASCADE'],
            ['locale_id', 'ref_locales', 'id', 'RESTRICT'],
        ]);

        $this->create('user_notifications', [
            'id' => $this->id(),
            'organisation_id' => $this->fk(),
            'user_id' => $this->fk(),
            'notification_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'channel' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'in_app'],
            'payload_json' => ['type' => 'LONGTEXT', 'null' => true],
            'read_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => $this->createdAt(),
        ], [['organisation_id', 'user_id'], ['user_id', 'read_at']], [
            ['organisation_id', 'organisations', 'id', 'CASCADE'],
            [['organisation_id', 'user_id'], 'organisation_memberships', ['organisation_id', 'user_id'], 'CASCADE'],
        ]);
    }

    public function down()
    {
        foreach ([
            'user_notifications', 'user_notification_preferences', 'data_deletion_requests', 'data_retention_policies', 'audit_events', 'consent_records', 'service_engagements',
            'service_requests', 'course_progress', 'course_enrolments', 'course_products', 'partner_grant_products', 'membership_product_roles', 'product_obligation_translations',
            'course_translations', 'courses', 'assessment_evidence', 'assessment_results',
            'assessment_answers', 'assessments', 'assessment_template_versions',
            'assessment_templates', 'product_obligations', 'regulatory_rule_translations', 'regulatory_rules', 'regulatory_sources',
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
