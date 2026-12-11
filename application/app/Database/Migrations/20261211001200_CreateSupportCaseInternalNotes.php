<?php

declare(strict_types=1);

namespace App\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;

/** Stores append-only internal support notes separately from customer requests. */
final class CreateSupportCaseInternalNotes extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'service_request_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'organisation_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'author_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'body' => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['service_request_id', 'organisation_id', 'created_at']);
        $this->forge->addKey(['author_user_id', 'created_at']);
        $this->forge->addForeignKey('service_request_id', 'service_requests', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('author_user_id', 'platform_users', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('support_case_internal_notes', true, ['ENGINE' => 'InnoDB', 'CHARACTER SET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('support_case_internal_notes', true);
    }
}
