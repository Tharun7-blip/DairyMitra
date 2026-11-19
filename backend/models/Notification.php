<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * Notification Model: Ownership-scoped PDO queries for `notifications`
 */
class Notification
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function listByUser(int $userId, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $rows = $this->db->fetchAll(
            "SELECT * FROM notifications
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC
             LIMIT {$limit}",
            ['user_id' => $userId]
        );

        return array_map([self::class, 'formatRow'], $rows);
    }

    public function unreadCount(int $userId): int
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS cnt FROM notifications WHERE user_id = :user_id AND is_read = 0',
            ['user_id' => $userId]
        );
        return (int) ($row['cnt'] ?? 0);
    }

    public function create(int $userId, string $type, string $title, string $message, ?array $metadata = null): int
    {
        $allowed = ['milk_saved', 'subscription_expiry', 'sync_complete', 'account_update', 'payment', 'system'];
        if (!in_array($type, $allowed, true)) {
            $type = 'system';
        }

        $this->db->execute(
            'INSERT INTO notifications (user_id, type, title, message, metadata_json, is_read)
             VALUES (:user_id, :type, :title, :message, :metadata_json, 0)',
            [
                'user_id' => $userId,
                'type' => $type,
                'title' => sanitize_string($title, 160),
                'message' => sanitize_string($message, 1000),
                'metadata_json' => $metadata !== null ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    public function markRead(int $id, int $userId): bool
    {
        return $this->db->execute(
            'UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = :id AND user_id = :user_id',
            ['id' => $id, 'user_id' => $userId]
        ) > 0;
    }

    public function markAllRead(int $userId): int
    {
        return $this->db->execute(
            'UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = :user_id AND is_read = 0',
            ['user_id' => $userId]
        );
    }

    public static function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'title' => $row['title'],
            'message' => $row['message'],
            'metadata' => !empty($row['metadata_json']) ? json_decode((string) $row['metadata_json'], true) : null,
            'is_read' => (int) $row['is_read'] === 1,
            'read_at' => $row['read_at'],
            'created_at' => $row['created_at'],
        ];
    }
}
