<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** In-app notifications, user preferences and a provider-neutral delivery outbox. */
final class CreatePlatformNotifications extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'notification_type' => ['type' => 'VARCHAR', 'constraint' => 64],
            'title_key' => ['type' => 'VARCHAR', 'constraint' => 120],
            'body_key' => ['type' => 'VARCHAR', 'constraint' => 160],
            'resource_type' => ['type' => 'VARCHAR', 'constraint' => 64],
            'resource_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME'],
            'read_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'read_at', 'created_at']);
        $this->forge->addForeignKey('user_id', 'platform_users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('platform_notifications', true, ['ENGINE'=>'InnoDB','CHARACTER SET'=>'utf8mb4','COLLATE'=>'utf8mb4_unicode_ci']);

        $this->forge->addField([
            'user_id' => ['type'=>'BIGINT','unsigned'=>true],
            'support_replies_in_app' => ['type'=>'TINYINT','constraint'=>1,'default'=>1],
            'support_replies_email' => ['type'=>'TINYINT','constraint'=>1,'default'=>0],
            'updated_at' => ['type'=>'DATETIME'],
        ]);
        $this->forge->addKey('user_id', true);
        $this->forge->addForeignKey('user_id','platform_users','id','CASCADE','RESTRICT');
        $this->forge->createTable('platform_notification_preferences', true, ['ENGINE'=>'InnoDB','CHARACTER SET'=>'utf8mb4','COLLATE'=>'utf8mb4_unicode_ci']);

        $this->forge->addField([
            'id'=>['type'=>'BIGINT','unsigned'=>true,'auto_increment'=>true],
            'event_key'=>['type'=>'VARCHAR','constraint'=>190],
            'recipient_user_id'=>['type'=>'BIGINT','unsigned'=>true],
            'channel'=>['type'=>'VARCHAR','constraint'=>24],
            'payload_json'=>['type'=>'JSON'],
            'delivery_status'=>['type'=>'VARCHAR','constraint'=>24,'default'=>'pending'],
            'attempt_count'=>['type'=>'INT','unsigned'=>true,'default'=>0],
            'available_at'=>['type'=>'DATETIME'],
            'created_at'=>['type'=>'DATETIME'],
            'processed_at'=>['type'=>'DATETIME','null'=>true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('event_key');
        $this->forge->addKey(['delivery_status','available_at']);
        $this->forge->addForeignKey('recipient_user_id','platform_users','id','CASCADE','RESTRICT');
        $this->forge->createTable('platform_notification_outbox', true, ['ENGINE'=>'InnoDB','CHARACTER SET'=>'utf8mb4','COLLATE'=>'utf8mb4_unicode_ci']);
    }

    public function down()
    {
        $this->forge->dropTable('platform_notification_outbox', true);
        $this->forge->dropTable('platform_notification_preferences', true);
        $this->forge->dropTable('platform_notifications', true);
    }
}
