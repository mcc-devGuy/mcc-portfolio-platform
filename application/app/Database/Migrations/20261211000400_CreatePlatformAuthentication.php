<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePlatformAuthentication extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'token_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'expires_at' => ['type' => 'DATETIME'],
            'used_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('token_hash', false, true);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'platform_users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('user_email_verification_tokens', true, ['ENGINE' => 'InnoDB', 'CHARACTER SET' => 'utf8mb4']);

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'email_normalized' => ['type' => 'VARCHAR', 'constraint' => 254],
            'ip_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'failed_attempts' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
            'window_started_at' => ['type' => 'DATETIME'],
            'locked_until' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['email_normalized', 'ip_hash'], false, true);
        $this->forge->addKey('locked_until');
        $this->forge->createTable('auth_login_attempts', true, ['ENGINE' => 'InnoDB', 'CHARACTER SET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('auth_login_attempts', true);
        $this->forge->dropTable('user_email_verification_tokens', true);
    }
}
