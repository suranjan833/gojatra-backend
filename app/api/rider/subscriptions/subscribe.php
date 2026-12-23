<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../../shared/offer_helper.php';
require_once __DIR__ . '/../../../../shared/wallet_helper.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

$input       = getJsonInput();
$planId      = (int)($input['plan_id'] ?? 0);
$paymentMode = strtolower(trim((string)($input['payment_mode'] ?? 'upi')));
$customDays  = isset($input['days']) ? (int)$input['days'] : 0;
$promoCode   = strtoupper(trim((string)($input['promo_code'] ?? $input['coupon_code'] ?? '')));

$errors = [];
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

    $riderCity = '';
    try {
        $locStmt = $pdo->prepare('SELECT current_lat, current_lng FROM rider_profiles WHERE user_id = ? LIMIT 1');
        $locStmt->execute([$riderId]);
        $loc = $locStmt->fetch();
        if ($loc && !empty($loc['current_lat']) && !empty($loc['current_lng'])) {
            $z = findContainingZone($pdo, (float)$loc['current_lat'], (float)$loc['current_lng'], true);
            if ($z && !empty($z['city'])) {
                $riderCity = (string)$z['city'];
            }
        }
    } catch (Throwable $ignored) {
    }

    $currentSubState = getRiderSubscriptionState($pdo, $riderId, $riderCity);
    if ((int)($currentSubState['queued_count'] ?? 0) >= MAX_QUEUED_SUBSCRIPTIONS) {
        sendResponse(false, 'Maximum 3 extra passes can be queued at a time.', [
            'queued_count'      => (int)$currentSubState['queued_count'],
            'max_queued_passes' => MAX_QUEUED_SUBSCRIPTIONS,
        ], 422);
    }

    $durationVal  = $customDays > 0 ? $customDays : (int)$plan['duration_value'];
    $durationUnit = $customDays > 0 ? 'days' : (string)$plan['duration_unit'];
    $durationDays = ($customDays > 0 ? $customDays : (int)$plan['duration_days']) + $bonusDays;

    $window    = computeRiderSubscriptionWindow($pdo, $riderId, $durationVal, $durationUnit, null, null, $riderCity);
    $startsAt  = $window['starts_at'];
    $expiresAt = $window['expires_at'];
    $isQueued  = $window['is_queued'];
    if ($bonusDays > 0) {
        $expiresAt = date('Y-m-d H:i:s', strtotime($expiresAt . " +{$bonusDays} days"));
    }

    if (strtotime($expiresAt) <= time()) {
        sendResponse(false, 'Selected expiry date/time must be in the future.', null, 422);
    }

    $pdo->beginTransaction();

    // Deduct from wallet if paying via wallet (rider can use any wallet balance for subscriptions)
    if ($paymentMode === 'wallet') {
        ensureWalletRow($pdo, $riderId);
        $wStmt = $pdo->prepare('SELECT balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $wStmt->execute([$riderId]);
        $wallet = $wStmt->fetch();
        $balance = (float)($wallet['balance'] ?? 0.00);

        if ($balance < $amount) {
            $pdo->rollBack();
            sendResponse(false, 'Insufficient wallet balance.', ['wallet_balance' => $balance, 'required' => $amount], 400);
        }

        debitWalletForUsage($pdo, $riderId, $amount);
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
            $bonusRef = 'BNS-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            creditPromoWallet($pdo, $riderId, $bonusAmount, $bonusRef, 'subscription', "Promo bonus ({$appliedOffer['code']}) on $subCode");
        }

        $activated['promo_code']      = $appliedOffer['code'];
        $activated['original_amount'] = $planAmount;
        $activated['discount_amount'] = $discountAmt;
        $activated['bonus_days']      = $bonusDays;
        $activated['bonus_amount']    = $bonusAmount;
    }

    $pdo->commit();

    $subState = getRiderSubscriptionState($pdo, $riderId, $riderCity);
    $activated['is_queued']               = $isQueued;
    $activated['is_free_trial_active']    = !empty($subState['is_free_trial_active']);
    $activated['trial_status']            = $subState['trial_status'] ?? null;
    $activated['active_subscription']     = $subState['active_subscription'];
    $activated['queued_subscriptions']    = $subState['queued_subscriptions'];
    $activated['queued_count']            = $subState['queued_count'];
    $activated['max_queued_passes']       = MAX_QUEUED_SUBSCRIPTIONS;
    $activated['can_queue_more']          = $subState['can_queue_more'];
    $activated['overall_expires_at']      = $subState['overall_expires_at'];
    $activated['total_remaining_seconds'] = $subState['total_remaining_seconds'];

    $msg = $isQueued
        ? 'Subscription renewed & queued onto your active pass!'
        : 'Subscription activated successfully.';

    sendResponse(true, $msg, $activated, 201);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
