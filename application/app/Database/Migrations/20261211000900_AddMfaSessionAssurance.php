<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Persists second-factor assurance on the individual authenticated session. */
final class AddMfaSessionAssurance extends Migration
{
    public function up()
    {
        $this->forge->addColumn('platform_user_sessions', [
            'mfa_verified' => [
                'type' => 'BOOLEAN',
                'default' => false,
                'after' => 'auth_method',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('platform_user_sessions', 'mfa_verified');
    }
}
