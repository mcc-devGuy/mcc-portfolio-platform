<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Stores platform-wide roles separately from tenant membership roles. */
final class CreatePlatformUserRoles extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'role_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'assignment_key' => ['type' => 'CHAR', 'constraint' => 32],
            'assigned_by_user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'assigned_at' => ['type' => 'DATETIME'],
            'revoked_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('assignment_key', false, true);
        $this->forge->addKey(['user_id', 'revoked_at']);
        $this->forge->addKey(['role_id', 'revoked_at']);
        $this->forge->addForeignKey('user_id', 'platform_users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('role_id', 'access_roles', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('assigned_by_user_id', 'platform_users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('platform_user_roles', true, ['ENGINE' => 'InnoDB', 'CHARACTER SET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('platform_user_roles', true);
    }
}
