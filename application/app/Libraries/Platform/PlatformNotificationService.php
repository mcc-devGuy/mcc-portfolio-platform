<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;

/** Authenticated-user notification centre and explicit preference controls. */
final class PlatformNotificationService
{
    public function __construct(private readonly BaseConnection $db) {}

    /**
     * Return a bounded, user-scoped page of notifications.
     *
     * @return array{items: array, unread_count: int, total_count: int, page: int, per_page: int, total_pages: int}
     */
    public function listForUser(int $userId, int $page = 1, int $perPage = 20): array
    {
        $perPage = max(1, min(50, $perPage));
        $total = (int) $this->db->table('platform_notifications')
            ->where('user_id', $userId)
            ->countAllResults();
        $unread = (int) $this->db->table('platform_notifications')
            ->where('user_id', $userId)
            ->where('read_at', null)
            ->countAllResults();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $items = $this->db->table('platform_notifications')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        return [
            'items' => $items,
            'unread_count' => $unread,
            'total_count' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public function preferences(int $userId): array
    {
        $row = $this->db->table('platform_notification_preferences')->where('user_id', $userId)->get()->getRowArray();
        return $row ?? ['support_replies_in_app' => 1, 'support_replies_email' => 0];
    }

    public function savePreferences(int $userId, bool $inApp, bool $email): void
    {
        // Email is a stored preference only. No email is sent until a provider,
        // sender identity, consent workflow and unsubscribe path are approved.
        $this->db->table('platform_notification_preferences')->replace([
            'user_id' => $userId,
            'support_replies_in_app' => $inApp ? 1 : 0,
            'support_replies_email' => $email ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function markRead(int $userId, int $notificationId): void
    {
        $this->db->table('platform_notifications')
            ->where('id', $notificationId)
            ->where('user_id', $userId)
            ->where('read_at', null)
            ->update(['read_at' => date('Y-m-d H:i:s')]);
    }

    /** Mark every unread notification belonging to this user as read. */
    public function markAllRead(int $userId): int
    {
        $builder = $this->db->table('platform_notifications')
            ->where('user_id', $userId)
            ->where('read_at', null);
        $builder->update(['read_at' => date('Y-m-d H:i:s')]);
        return $this->db->affectedRows();
    }

    public function notifySupportReply(int $recipientId, int $caseId, int $messageId, string $now): void
    {
        $prefs = $this->preferences($recipientId);
        $eventKey = 'support-reply-' . $messageId;
        if ((int) $prefs['support_replies_in_app'] === 1) {
            // The unique (user_id, event_key) constraint makes retries safe.
            $this->db->table('platform_notifications')->ignore(true)->insert([
                'user_id' => $recipientId,
                'event_key' => $eventKey,
                'notification_type' => 'support.case.reply',
                'title_key' => 'support_reply_title',
                'body_key' => 'support_reply_body',
                'resource_type' => 'service_request',
                'resource_id' => $caseId,
                'created_at' => $now,
                'read_at' => null,
            ]);
        }
        // Provider-neutral outbox: metadata only, never the message body.
        // Email delivery is deliberately not enabled in this increment.
        $this->db->table('platform_notification_outbox')->ignore(true)->insert([
            'event_key' => $eventKey,
            'recipient_user_id' => $recipientId,
            'channel' => 'email',
            'payload_json' => json_encode(['event' => 'support.case.reply', 'case_id' => $caseId, 'message_id' => $messageId], JSON_THROW_ON_ERROR),
            'delivery_status' => 'held',
            'attempt_count' => 0,
            'available_at' => $now,
            'created_at' => $now,
            'processed_at' => null,
        ]);
    }
}
