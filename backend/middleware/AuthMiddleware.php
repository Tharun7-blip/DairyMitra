<?php
declare(strict_types=1);

namespace DairyMitra\Middleware;

use DairyMitra\Core\Auth;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;

/**
 * Verifies Bearer Token Authentication and Active User Status
 */
class AuthMiddleware
{
    public function handle(Request $request): bool
    {
        $token = $request->bearerToken();
        if ($token === null) {
            Response::error('Authentication required. Please provide a valid Bearer token.', 401);
            return false;
        }

        $user = Auth::resolveUserFromToken($token);
        if ($user === null) {
            Response::error('Invalid, expired, or revoked authentication token.', 401);
            return false;
        }

        if (($user['role'] ?? '') === 'farmer' && empty($user['email_verified']) && empty($user['is_demo'])) {
            Response::error(
                'Email verification is required before accessing protected farmer features.',
                403,
                ['email_verification' => 'pending']
            );
            return false;
        }

        $request->setUser($user, $token);
        return true;
    }
}
