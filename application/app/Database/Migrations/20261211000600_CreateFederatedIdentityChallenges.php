<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds short-lived, single-use challenges for verified external identity linking.
 */
final class CreateFederatedIdentityChallenges extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'provider' => ['type' => 'VARCHAR', 'constraint' => 40],
            'state_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'nonce_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'expires_at' => ['type' => 'DATETIME'],
            'used_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('state_hash', false, true);
        $this->forge->addKey(['user_id', 'provider', 'expires_at']);
        $this->forge->addForeignKey('user_id', 'platform_users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('auth_identity_link_challenges', true, [
            'ENGINE' => 'InnoDB',
            'CHARACTER SET' => 'utf8mb4',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('auth_identity_link_challenges', true);
    }
}
