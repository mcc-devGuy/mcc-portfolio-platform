<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Customer-visible conversation messages, separate from immutable staff-only notes. */
final class CreateSupportCaseMessages extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'service_request_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'organisation_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'author_user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'author_type' => ['type' => 'VARCHAR', 'constraint' => 16],
            'body' => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['service_request_id', 'organisation_id', 'created_at']);
        $this->forge->addKey(['author_user_id', 'created_at']);
        $this->forge->addForeignKey(
            ['service_request_id', 'organisation_id'],
            'service_requests',
            ['id', 'organisation_id'],
            'CASCADE',
            'RESTRICT',
            'fk_support_case_messages_request_org',
        );
        $this->forge->addForeignKey('author_user_id', 'platform_users', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('support_case_messages', true, [
            'ENGINE' => 'InnoDB',
            'CHARACTER SET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('support_case_messages', true);
    }
}
