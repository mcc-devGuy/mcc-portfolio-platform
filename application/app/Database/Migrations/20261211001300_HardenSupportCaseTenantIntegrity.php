<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Enforces that support assignments and internal notes belong to the same
 * organisation as their referenced service request.
 */
final class HardenSupportCaseTenantIntegrity extends Migration
{
    private const TABLES = [
        'support_case_assignments' => 'fk_support_case_assignments_case_org',
        'support_case_internal_notes' => 'fk_support_case_internal_notes_case_org',
    ];

    public function up()
    {
        foreach (self::TABLES as $table => $constraint) {
            $result = $this->db->query(
                'SELECT COUNT(*) AS mismatch_count
                 FROM ' . $this->db->escapeIdentifiers($table) . ' child
                 LEFT JOIN service_requests parent
                   ON parent.id = child.service_request_id
                  AND parent.organisation_id = child.organisation_id
                 WHERE parent.id IS NULL'
            )->getRowArray();
            if ((int) ($result['mismatch_count'] ?? 0) > 0) {
                throw new RuntimeException('Cannot add support tenant constraint: existing rows do not match their parent case organisation in ' . $table . '.');
            }
        }

        foreach (self::TABLES as $table => $constraint) {
            $this->dropServiceRequestForeignKey($table);
            $this->db->query(
                'ALTER TABLE ' . $this->db->escapeIdentifiers($table)
                . ' ADD CONSTRAINT ' . $this->db->escapeIdentifiers($constraint)
                . ' FOREIGN KEY (service_request_id, organisation_id)'
                . ' REFERENCES service_requests (id, organisation_id)'
                . ' ON DELETE CASCADE ON UPDATE RESTRICT'
            );
        }
    }

    public function down()
    {
        foreach (self::TABLES as $table => $constraint) {
            $this->db->query(
                'ALTER TABLE ' . $this->db->escapeIdentifiers($table)
                . ' DROP FOREIGN KEY ' . $this->db->escapeIdentifiers($constraint)
            );
            $legacyConstraint = 'fk_' . $table . '_service_request';
            $this->db->query(
                'ALTER TABLE ' . $this->db->escapeIdentifiers($table)
                . ' ADD CONSTRAINT ' . $this->db->escapeIdentifiers($legacyConstraint)
                . ' FOREIGN KEY (service_request_id)'
                . ' REFERENCES service_requests (id)'
                . ' ON DELETE CASCADE ON UPDATE RESTRICT'
            );
        }
    }

    private function dropServiceRequestForeignKey(string $table): void
    {
        $rows = $this->db->query(
            'SELECT DISTINCT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME = ?
               AND REFERENCED_COLUMN_NAME = ?',
            [$table, 'service_request_id', 'service_requests', 'id'],
        )->getResultArray();

        foreach ($rows as $row) {
            $name = (string) $row['CONSTRAINT_NAME'];
            $this->db->query(
                'ALTER TABLE ' . $this->db->escapeIdentifiers($table)
                . ' DROP FOREIGN KEY ' . $this->db->escapeIdentifiers($name)
            );
        }
    }
}
