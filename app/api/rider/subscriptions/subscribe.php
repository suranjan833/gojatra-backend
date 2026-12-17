<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../../shared/offer_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

$input        = getJsonInput();
$planId       = (int)($input['plan_id'] ?? 0);
$paymentMode  = strtolower(trim((string)($input['payment_mode'] ?? 'upi')));
$fromDate    = trim((string)($input['from_date'] ?? $input['start_date'] ?? ''));
$toDate      = trim((string)($input['to_date'] ?? $input['end_date'] ?? $input['calendar_date'] ?? ''));
$startTime   = trim((string)($input['start_time'] ?? ''));
$endTime     = trim((string)($input['end_time'] ?? $input['time'] ?? ''));
$customDays  = isset($input['days']) ? (int)$input['days'] : 0;
$promoCode   = strtoupper(trim((string)($input['promo_code'] ?? $input['coupon_code'] ?? '')));

$errors = validateDateRangeAndTime($fromDate ?: null, $toDate ?: null, $startTime ?: null, $endTime ?: null);
if ($planId <= 0) {
    $errors['plan_id'][] = 'Valid plan_id is required.';
}
if (!in_array($paymentMode, ['upi', 'wallet', 'card', 'netbanking', 'cash'], true)) {
    $errors['payment_mode'][] = 'Invalid payment_mode.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    syncExpiredSubscriptions($pdo);

    $planStmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = ? AND status = "active" LIMIT 1');
    $planStmt->execute([$planId]);
    $plan = $planStmt->fetch();

    if (!$plan) {
        sendResponse(false, 'Active subscription plan not found.', null, 404);
    }

    $planAmount   = (float)$plan['amount'];
    $amount       = $planAmount;
    $appliedOffer = null;
    $discountAmt  = 0.0;
    $bonusDays    = 0;
    $bonusAmount  = 0.0;

    if ($promoCode !== '') {
        $oStmt = $pdo->prepare('SELECT * FROM offers_promos WHERE code = ? LIMIT 1');
        $oStmt->execute([$promoCode]);
        $offerRow = $oStmt->fetch();
        if (!$offerRow) {
            sendResponse(false, 'Promo code not found.', null, 404);
        }
        $check = checkOfferEligibility($pdo, $offerRow, $riderId, 'rider', $planAmount, $plan['vehicle_type']);
        if (!$check['eligible']) {
            sendResponse(false, $check['reason'] ?? 'Promo code is not eligible.', null, 422);
        }
        $appliedOffer = $offerRow;
        $discountAmt  = (float)$check['discount_amount'];
        $amount       = (float)$check['final_amount'];
        $bonusDays    = (int)($check['bonus_days'] ?? 0);
        $bonusAmount  = (float)($check['bonus_amount'] ?? 0.0);
    }

    $useFromDate  = $fromDate !== '' ? $fromDate : ($plan['from_date'] ?? null);
    $useToDate    = $toDate !== '' ? $toDate : ($plan['to_date'] ?? ($plan['calendar_date'] ?? null));
    $useStartTime = $startTime !== '' ? $startTime : ($plan['start_time'] ?? null);
    $useTime      = $endTime !== '' ? $endTime : ($plan['end_time'] ?? null);
    $durationVal  = $customDays > 0 ? $customDays : (int)$plan['duration_value'];
    $durationUnit = $customDays > 0 ? 'days' : $plan['duration_unit'];
    $durationDays = ($customDays > 0 ? $customDays : (int)$plan['duration_days']) + $bonusDays;

    $startsAt  = calculateSubscriptionStart($useFromDate, $useStartTime);
    $expiresAt = calculateSubscriptionExpiry($durationVal, $durationUnit, $useToDate, $useTime);
    if ($bonusDays > 0) {
        $expiresAt = date('Y-m-d H:i:s', strtotime($expiresAt . " +{$bonusDays} days"));
    }

    if (strtotime($expiresAt) <= time()) {
        sendResponse(false, 'Selected expiry date/time must be in the future.', null, 422);
    }

    $pdo->beginTransaction();

    // Deduct from wallet if paying via wallet
    if ($paymentMode === 'wallet') {
        $wStmt = $pdo->prepare('SELECT balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $wStmt->execute([$riderId]);
        $wallet = $wStmt->fetch();
        $balance = (float)($wallet['balance'] ?? 0.00);

        if ($balance < $amount) {
            $pdo->rollBack();
            sendResponse(false, 'Insufficient wallet balance.', ['wallet_balance' => $balance, 'required' => $amount], 400);
        }

        $pdo->prepare('UPDATE wallets SET balance = balance - ? WHERE user_id = ?')->execute([$amount, $riderId]);
    }

    // Expire any previous active subscription before activating new one
    $activated = activateRiderSubscription(
        $pdo,
        $riderId,
        $plan,
        $startsAt,
        $expiresAt,
        $durationDays,
        $paymentMode
    );

    if ($appliedOffer !== null) {
        $subCode = $activated['subscription_code'] ?? '';
        if ($discountAmt > 0 && isset($activated['id'])) {
            $pdo->prepare('UPDATE rider_subscriptions SET amount_paid = ? WHERE id = ?')->execute([$amount, (int)$activated['id']]);
            $activated['amount_paid'] = $amount;
        }
        $pdo->prepare('
            INSERT INTO offer_redemptions (offer_id, user_id, user_role, original_amount, discount_amount, final_amount, reference_id, status)
            VALUES (?, ?, "rider", ?, ?, ?, NULLIF(?, ""), "applied")
        ')->execute([(int)$appliedOffer['id'], $riderId, $planAmount, $discountAmt, $amount, $subCode]);
        $pdo->prepare('UPDATE offers_promos SET used_count = used_count + 1 WHERE id = ?')->execute([(int)$appliedOffer['id']]);

        if ($bonusAmount > 0) {
            $pdo->prepare('UPDATE wallets SET balance = balance + ? WHERE user_id = ?')->execute([$bonusAmount, $riderId]);
            $bonusRef = 'BNS-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $pdo->prepare('
                INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
                VALUES (?, ?, ?, "credit", "subscription", "wallet", "success", ?)
            ')->execute([$bonusRef, $riderId, $bonusAmount, "Promo bonus ({$appliedOffer['code']}) on $subCode"]);
        }

        $activated['promo_code']      = $appliedOffer['code'];
        $activated['original_amount'] = $planAmount;
        $activated['discount_amount'] = $discountAmt;
        $activated['bonus_days']      = $bonusDays;
        $activated['bonus_amount']    = $bonusAmount;
    }

    $pdo->commit();

    sendResponse(true, 'Subscription activated successfully.', $activated, 201);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
