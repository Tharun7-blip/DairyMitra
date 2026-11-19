<?php
declare(strict_types=1);

namespace DairyMitra\Middleware;

use DairyMitra\Core\Database;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;

/**
 * Enforces Active Premium Subscription on Server-Side Protected Features (e.g., OCR Slip Scanning).
 * Note: Manual slip entry is ALWAYS free and must never use this middleware.
 */
class SubscriptionMiddleware
{
    public function handle(Request $request): bool
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('A registered farmer account is required for this feature.', 403);
            return false;
        }

        $db = Database::getInstance();

        // Automatically expire stale active subscriptions past expiry_date
        $db->execute(
            "UPDATE subscriptions
             SET status = 'expired'
             WHERE farmer_id = :farmer_id
               AND status = 'active'
               AND expiry_date IS NOT NULL
               AND expiry_date <= NOW()",
            ['farmer_id' => $farmerId]
        );

        $activePremium = $db->fetch(
            "SELECT s.id, s.expiry_date, p.code, p.name
             FROM subscriptions s
             INNER JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.farmer_id = :farmer_id
               AND s.status = 'active'
               AND p.is_premium = 1
               AND (s.expiry_date IS NULL OR s.expiry_date > NOW())
             ORDER BY s.expiry_date DESC
             LIMIT 1",
            ['farmer_id' => $farmerId]
        );

        if (!$activePremium) {
            Response::error(
                'Active Premium subscription required to use OCR slip scanning. Manual milk slip entry remains free.',
                403,
                ['subscription' => 'premium_required']
            );
            return false;
        }

        return true;
    }
}
