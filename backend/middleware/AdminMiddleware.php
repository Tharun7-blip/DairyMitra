<?php
declare(strict_types=1);

namespace DairyMitra\Middleware;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;

/**
 * Enforces Administrator Role-Based Authorization
 * Farmers must never access administrator APIs.
 */
class AdminMiddleware
{
    public function handle(Request $request): bool
    {
        $user = $request->user();
        if ($user === null) {
            Response::error('Authentication required.', 401);
            return false;
        }

        if (($user['role'] ?? '') !== 'admin' || !empty($user['is_demo'])) {
            Response::error('Forbidden. Administrator privileges are required.', 403);
            return false;
        }

        return true;
    }
}
