<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePlatformSessionManagement extends Migration
{
    public function up()
    {
        $this->forge->addColumn('platform_users', [
            'session_version' => [
                'type' => 'INT',
                'unsigned' => true,
                'default' => 1,
                'after' => 'password_hash',
            ],
        ]);

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'session_token_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'session_version' => ['type' => 'INT', 'unsigned' => true],
            'auth_method' => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'password'],
            'ip_hash' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'user_agent_hash' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
            'last_seen_at' => ['type' => 'DATETIME'],
            'expires_at' => ['type' => 'DATETIME'],
            'revoked_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('session_token_hash', false, true);
        $this->forge->addKey(['user_id', 'revoked_at', 'expires_at'], false);
        $this->forge->addForeignKey('user_id', 'platform_users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('platform_user_sessions', true, [
            'ENGINE' => 'InnoDB',
            'CHARACTER SET' => 'utf8mb4',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('platform_user_sessions', true);
        $this->forge->dropColumn('platform_users', 'session_version');
    }
}
