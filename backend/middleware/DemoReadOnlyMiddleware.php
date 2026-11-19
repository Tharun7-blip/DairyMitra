<?php
declare(strict_types=1);

namespace DairyMitra\Middleware;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;

/**
 * Enforces Read-Only Restrictions for Demo Account Sessions on Backend APIs.
 * Never relies solely on disabled frontend buttons.
 */
class DemoReadOnlyMiddleware
{
    public const DEMO_RESTRICTION_MESSAGE = 'This is a read-only Demo Farmer account. Create your free DairyMitra account to add and manage your own milk records and expenses.';

    public function handle(Request $request): bool
    {
        $user = $request->user();
        if ($user === null) {
            Response::error('Authentication required.', 401);
            return false;
        }

        if (!empty($user['is_demo'])) {
            Response::error(self::DEMO_RESTRICTION_MESSAGE, 403, [
                'demo_account' => 'read_only',
            ]);
            return false;
        }

        return true;
    }
}
