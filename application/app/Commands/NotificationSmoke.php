<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\PlatformNotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Verify notification ownership, idempotency, pagination, read state and preferences. */
final class NotificationSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:notification-smoke';
    protected $description = 'Verify in-app notification ownership and preference boundaries.';
    protected $usage = 'platform:notification-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(5));
        $now = date('Y-m-d H:i:s');
        $users = [];
        $notificationIds = [];
        $service = new PlatformNotificationService($db);

        try {
            foreach (['owner', 'other'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email,
                    'email_normalized' => $email,
                    'display_name' => ucfirst($label) . ' Notification Smoke',
                    'account_status' => 'active',
                    'email_verified_at' => $now,
                    'session_version' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $users[$label] = (int) $db->insertID();
            }

            $service->savePreferences($users['owner'], true, false);
            $prefs = $service->preferences($users['owner']);
            if ((int) $prefs['support_replies_in_app'] !== 1 || (int) $prefs['support_replies_email'] !== 0) {
                throw new RuntimeException('Notification preferences were not persisted.');
            }

            $messageId = 987654321;
            $service->notifySupportReply($users['owner'], 987654321, $messageId, $now);
            // Simulate a retried event: it must remain one in-app alert.
            $service->notifySupportReply($users['owner'], 987654321, $messageId, $now);
            $list = $service->listForUser($users['owner']);
            if (count($list['items']) !== 1 || (int) $list['unread_count'] !== 1) {
                throw new RuntimeException('A repeated support-reply event created duplicate notifications.');
            }
            $notificationIds[] = (int) $list['items'][0]['id'];

            if ($service->listForUser($users['other'])['items'] !== []) {
                throw new RuntimeException('A different user could see another user notification.');
            }
            $service->markRead($users['other'], $notificationIds[0]);
            if ((int) $service->listForUser($users['owner'])['unread_count'] !== 1) {
                throw new RuntimeException('A different user changed the notification read state.');
            }
            if ($service->markAllRead($users['other']) !== 0
                || (int) $service->listForUser($users['owner'])['unread_count'] !== 1) {
                throw new RuntimeException('A different user changed the owner notification through mark-all-read.');
            }
            if ($service->markAllRead($users['owner']) !== 1
                || (int) $service->listForUser($users['owner'])['unread_count'] !== 0) {
                throw new RuntimeException('Owner could not mark all notifications as read.');
            }

            // Create enough owner-only records to exercise page boundaries.
            for ($i = 0; $i < 22; $i++) {
                $db->table('platform_notifications')->insert([
                    'user_id' => $users['owner'],
                    'event_key' => null,
                    'notification_type' => 'smoke.pagination',
                    'title_key' => 'smoke_title',
                    'body_key' => 'smoke_body',
                    'resource_type' => 'service_request',
                    'resource_id' => 987654321,
                    'created_at' => $now,
                    'read_at' => null,
                ]);
            }

            $pageOne = $service->listForUser($users['owner'], 1, 20);
            $pageTwo = $service->listForUser($users['owner'], 2, 20);
            $otherPage = $service->listForUser($users['other'], 1, 20);
            if (count($pageOne['items']) !== 20 || count($pageTwo['items']) !== 3
                || $pageOne['total_count'] !== 23 || $pageOne['total_pages'] !== 2
                || $pageTwo['page'] !== 2 || $otherPage['total_count'] !== 0
                || $otherPage['items'] !== []) {
                throw new RuntimeException('Notification pagination boundaries or user isolation failed.');
            }

            $outbox = $db->table('platform_notification_outbox')
                ->where('event_key', 'support-reply-' . $messageId)
                ->get()->getRowArray();
            if ($outbox === null || $outbox['delivery_status'] !== 'held'
                || str_contains((string) $outbox['payload_json'], 'body')) {
                throw new RuntimeException('Provider-neutral email outbox was not safely held or contains message content.');
            }

            CLI::write('Notification smoke passed: ownership, idempotency, pagination, read state and preferences.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($notificationIds !== []) {
                $db->table('platform_notifications')->whereIn('id', $notificationIds)->delete();
            }
            if ($users !== []) {
                $db->table('platform_notification_preferences')->whereIn('user_id', array_values($users))->delete();
                $db->table('platform_notifications')->whereIn('user_id', array_values($users))->delete();
                $db->table('platform_notification_outbox')->whereIn('recipient_user_id', array_values($users))->delete();
                $db->table('platform_users')->whereIn('id', array_values($users))->delete();
            }
        }
    }
}
