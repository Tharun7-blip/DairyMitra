<?php
declare(strict_types=1);

namespace DairyMitra\Middleware;

use DairyMitra\Core\Auth;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;

/**
 * Enforces Strict Read-Only Admin Demo Session Authorization.
 *
 * Security Guarantees:
 * - Only accepts valid, non-expired, non-revoked tokens with `is_demo = true` AND `demo_scope = 'admin'`.
 * - Rejects Farmer Demo tokens (`demo_scope = 'farmer'`), real farmer accounts, and unauthenticated requests.
 * - Rejects any non-GET HTTP method (POST, PUT, PATCH, DELETE) with HTTP 403 read-only error.
 * - Never grants real administrator role or access to real `/api/v1/admin/*` endpoints.
 */
class AdminDemoReadOnlyMiddleware
{
    public const ADMIN_DEMO_READONLY_MESSAGE = 'This is a read-only Admin Demo session. Sign in with an authorized administrator account to manage live DairyMitra platform data.';

    public function handle(Request $request): bool
    {
        $token = $request->bearerToken();
        if ($token === null) {
            Response::error('Admin Demo authentication required.', 401);
            return false;
        }

        $user = Auth::resolveUserFromToken($token);
        if ($user === null) {
            Response::error('Invalid, expired, or revoked Admin Demo token.', 401);
            return false;
        }

        if (empty($user['is_demo']) || ($user['demo_scope'] ?? '') !== 'admin') {
            Response::error('Forbidden. Valid Admin Demo session required.', 403, [
                'admin_demo' => 'invalid_scope',
            ]);
            return false;
        }

        if ($request->method() !== 'GET') {
            Response::error(self::ADMIN_DEMO_READONLY_MESSAGE, 403, [
                'admin_demo' => 'read_only',
            ]);
            return false;
        }

        $request->setUser($user, $token);
        return true;
    }
}
