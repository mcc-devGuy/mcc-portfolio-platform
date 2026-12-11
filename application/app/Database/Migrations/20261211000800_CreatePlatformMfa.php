<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePlatformMfa extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'secret_ciphertext' => ['type' => 'TEXT'],
            'enabled_at' => ['type' => 'DATETIME'],
            'last_used_step' => ['type' => 'BIGINT', 'null' => true],
            'failed_attempts' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
            'locked_until' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('user_id', false, true);
        $this->forge->addForeignKey('user_id', 'platform_users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('platform_user_mfa', true, ['ENGINE' => 'InnoDB', 'CHARACTER SET' => 'utf8mb4']);

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'code_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'created_at' => ['type' => 'DATETIME'],
            'used_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'code_hash'], false, true);
        $this->forge->addKey(['user_id', 'used_at'], false);
        $this->forge->addForeignKey('user_id', 'platform_users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('platform_user_mfa_recovery_codes', true, ['ENGINE' => 'InnoDB', 'CHARACTER SET' => 'utf8mb4']);
    }

    public function down()
    {
        $this->forge->dropTable('platform_user_mfa_recovery_codes', true);
        $this->forge->dropTable('platform_user_mfa', true);
    }
}
