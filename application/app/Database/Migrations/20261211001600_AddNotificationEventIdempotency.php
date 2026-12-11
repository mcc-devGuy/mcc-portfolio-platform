<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Add a per-user idempotency key to support-reply notifications. */
final class AddNotificationEventIdempotency extends Migration
{
    public function up()
    {
        $this->db->query(
            'ALTER TABLE platform_notifications
             ADD COLUMN event_key VARCHAR(190) NULL AFTER user_id,
             ADD UNIQUE KEY uq_platform_notifications_user_event (user_id, event_key)'
        );
    }

    public function down()
    {
        $this->db->query(
            'ALTER TABLE platform_notifications
             DROP INDEX uq_platform_notifications_user_event,
             DROP COLUMN event_key'
        );
    }
}
