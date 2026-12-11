<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Adds assignment history for support handling without copying customer case content. */
final class CreateSupportCaseManagement extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'service_request_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'organisation_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'assigned_to_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'assigned_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'assigned_at' => ['type' => 'DATETIME'],
            'unassigned_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['service_request_id', 'organisation_id', 'unassigned_at']);
        $this->forge->addKey(['assigned_to_user_id', 'unassigned_at']);
        $this->forge->addForeignKey('service_request_id', 'service_requests', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('assigned_to_user_id', 'platform_users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('assigned_by_user_id', 'platform_users', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('support_case_assignments', true, ['ENGINE' => 'InnoDB', 'CHARACTER SET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('support_case_assignments', true);
    }
}
