<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Models\Notification;

/**
 * NotificationController: Ownership-scoped Notifications API (/api/v1/notifications/*)
 */
class NotificationController
{
    private Notification $notificationModel;

    public function __construct(?Notification $notificationModel = null)
    {
        $this->notificationModel = $notificationModel ?? new Notification();
    }

    public function index(Request $request): void
    {
        $userId = $request->userId();
        if ($userId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $limit = (int) $request->query('limit', 50);
        $items = $this->notificationModel->listByUser($userId, $limit);
        $unread = $this->notificationModel->unreadCount($userId);

        Response::success('Notifications retrieved successfully.', [
            'notifications' => $items,
            'unread_count' => $unread,
        ]);
    }

    public function markRead(Request $request): void
    {
        $userId = $request->userId();
        $id = (int) $request->param('id', 0);
        if ($userId === null || $id <= 0) {
            Response::error('Notification not found.', 404);
            return;
        }

        if (!$this->notificationModel->markRead($id, $userId)) {
            Response::error('Notification not found.', 404);
            return;
        }

        Response::success('Notification marked as read.');
    }

    public function markAllRead(Request $request): void
    {
        $userId = $request->userId();
        if ($userId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $updated = $this->notificationModel->markAllRead($userId);
        Response::success('All notifications marked as read.', ['updated_count' => $updated]);
    }
}
