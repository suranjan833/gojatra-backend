<?php
/**
 * Rider Earnings & Breakdown Summary API
 * Endpoint: GET /app/api/rider/earnings/summary
 * Query params: ?period=today|week|month&week_offset=0 (or ?week=0|1|2)
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/earnings_helper.php';
require_once __DIR__ . '/../../../../shared/wallet_helper.php';
require_once __DIR__ . '/../../../../shared/incentives_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

$period = trim((string)($_GET['period'] ?? 'today'));
$weekParam = $_GET['week_offset'] ?? $_GET['week'] ?? 0;
$weekOffset = is_numeric($weekParam) ? (int)$weekParam : 0;

if (isset($_GET['week']) && !isset($_GET['period'])) {
    $period = 'week';
}

$range = resolveEarningsDateRange($period, $weekOffset);

try {
    // Aggregate rides inside selected period
    $grossEarnings   = 0.00;
    $completedTrips  = 0;
    $cashCollected   = 0.00;
    $digitalEarnings = 0.00;
    $onlineHours     = 0.0;
    $platformFee     = 0.00;

    try {
        $rideStmt = $pdo->prepare('
            SELECT
                COUNT(*) AS completed_trips,
                COALESCE(SUM(COALESCE(final_fare, estimated_fare)), 0.00) AS gross_earnings,
                COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_mode, "cash")) = "cash" THEN COALESCE(final_fare, estimated_fare) ELSE 0 END), 0.00) AS cash_collected,
                COALESCE(SUM(CASE WHEN LOWER(COALESCE(payment_mode, "cash")) != "cash" THEN COALESCE(final_fare, estimated_fare) ELSE 0 END), 0.00) AS digital_earnings,
                COALESCE(SUM(GREATEST(0, TIMESTAMPDIFF(MINUTE, COALESCE(started_at, created_at), completed_at))), 0) AS total_minutes
            FROM rides
            WHERE rider_id = ?
              AND status = "completed"
              AND completed_at BETWEEN ? AND ?
        ');
        $rideStmt->execute([$riderId, $range['start_at'], $range['end_at']]);
        $rideStats = $rideStmt->fetch();

        if ($rideStats) {
            $completedTrips  = (int)($rideStats['completed_trips'] ?? 0);
            $grossEarnings   = (float)($rideStats['gross_earnings'] ?? 0.00);
            $cashCollected   = (float)($rideStats['cash_collected'] ?? 0.00);
            $digitalEarnings = (float)($rideStats['digital_earnings'] ?? 0.00);
            $onlineHours     = round(((int)($rideStats['total_minutes'] ?? 0)) / 60, 1);
        }
    } catch (PDOException $e) {
        // Fallback if optional columns (like payment_mode or started_at) differ
        $fallbackStmt = $pdo->prepare('
            SELECT COUNT(*) AS completed_trips,
                   COALESCE(SUM(COALESCE(final_fare, estimated_fare)), 0.00) AS gross_earnings
            FROM rides
            WHERE rider_id = ?
              AND status = "completed"
              AND completed_at BETWEEN ? AND ?
        ');
        $fallbackStmt->execute([$riderId, $range['start_at'], $range['end_at']]);
        $fb = $fallbackStmt->fetch();
        if ($fb) {
            $completedTrips  = (int)($fb['completed_trips'] ?? 0);
            $grossEarnings   = (float)($fb['gross_earnings'] ?? 0.00);
            $digitalEarnings = $grossEarnings;
        }
    }

    // Fetch rider vehicle type for dynamic incentive matching
    $riderVehicle = 'all';
    try {
        $vehStmt = $pdo->prepare('SELECT COALESCE(vehicle_type, "all") FROM rider_profiles WHERE user_id = ? LIMIT 1');
        $vehStmt->execute([$riderId]);
        $riderVehicle = strtolower(trim((string)($vehStmt->fetchColumn() ?: 'all')));
    } catch (PDOException $e) {
        $riderVehicle = 'all';
    }

    // Evaluate dynamic admin-configured incentives and auto-credit newly achieved bonuses
    $incentives = evaluateAndCreditRiderIncentives(
        $pdo,
        $riderId,
        $riderVehicle,
        $range['period'],
        $range['week_offset']
    );

    // Fetch latest wallet balance after any newly credited incentives
    $walletBd = getWalletBreakdown($pdo, $riderId, 'rider');
    $walletBalance = $walletBd['balance'];
    $withdrawableBalance = $walletBd['withdrawable_balance'];

    // Incentives credited in this period
    $incentivesEarned = 0.00;
    try {
        $incStmt = $pdo->prepare('
            SELECT COALESCE(SUM(amount), 0.00)
            FROM transactions
            WHERE user_id = ? AND category = "incentive" AND status = "success" AND created_at BETWEEN ? AND ?
        ');
        $incStmt->execute([$riderId, $range['start_at'], $range['end_at']]);
        $incentivesEarned = (float)($incStmt->fetchColumn() ?: 0.00);
    } catch (PDOException $e) {
        $incentivesEarned = 0.00;
    }

    $payoutAccount = getRiderPayoutAccount($pdo, $riderId);
    $withdrawals   = getRiderWithdrawals($pdo, $riderId, 5);
    $latestWdrStatus = !empty($withdrawals) ? ucfirst((string)$withdrawals[0]['status']) : 'Ready for Settlement';

    sendResponse(true, 'Earnings summary fetched successfully.', [
        'period'      => $range['period'],
        'week_offset' => $range['week_offset'],
        'date_range'  => [
            'label'    => $range['label'],
            'start_at' => $range['start_at'],
            'end_at'   => $range['end_at'],
        ],
        'stats' => [
            'gross_earnings'       => round($grossEarnings + $incentivesEarned, 2),
            'completed_trips'      => $completedTrips,
            'online_hours'         => $onlineHours,
            'cash_collected'       => round($cashCollected, 2),
            'digital_earnings'     => round($digitalEarnings, 2),
            'incentives'           => round($incentivesEarned, 2),
            'platform_fee'         => round($platformFee, 2),
            'net_balance'          => round($walletBalance, 2),
            'withdrawable_balance' => round($withdrawableBalance, 2),
            'self_added_balance'   => round($walletBd['self_added_balance'], 2),
        ],
        'payout_account' => array_merge($payoutAccount, [
            'payout_status' => $latestWdrStatus,
        ]),
        'incentives' => $incentives,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
