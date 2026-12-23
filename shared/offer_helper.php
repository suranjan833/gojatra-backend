<?php
/**
 * Shared Helper for Offers & Promos (User & Rider)
 */

function calculateOfferDiscount(array $offer, float $amount): array
{
    $minAmount = (float)($offer['min_amount'] ?? 0);
    $maxAmount = isset($offer['max_amount']) && $offer['max_amount'] !== null ? (float)$offer['max_amount'] : null;

    if ($amount <= 0) {
        return ['eligible' => false, 'reason' => 'Price must be greater than 0.', 'discount_amount' => 0.0, 'final_amount' => 0.0];
    }
    if ($amount < $minAmount) {
        return [
            'eligible'        => false,
            'reason'          => 'Minimum amount of ₹' . rtrim(rtrim(number_format($minAmount, 2, '.', ''), '0'), '.') . ' required.',
            'discount_amount' => 0.0,
            'final_amount'    => round($amount, 2),
        ];
    }
    if ($maxAmount !== null && $maxAmount > 0 && $amount > $maxAmount) {
        return [
            'eligible'        => false,
            'reason'          => 'Offer valid only up to ₹' . rtrim(rtrim(number_format($maxAmount, 2, '.', ''), '0'), '.') . '.',
            'discount_amount' => 0.0,
            'final_amount'    => round($amount, 2),
        ];
    }

    $discountValue = (float)$offer['discount_value'];
    $discount = ($offer['discount_type'] ?? 'flat') === 'percentage'
        ? round(($amount * $discountValue) / 100, 2)
        : round($discountValue, 2);

    $maxCap = isset($offer['max_discount']) && $offer['max_discount'] !== null ? (float)$offer['max_discount'] : null;
    if ($maxCap !== null && $maxCap > 0) {
        $discount = min($discount, $maxCap);
    }

    $discount = min($discount, $amount);
    $finalAmount = max(0.0, round($amount - $discount, 2));

    return [
        'eligible'        => true,
        'reason'          => null,
        'discount_amount' => $discount,
        'final_amount'    => $finalAmount,
        'bonus_days'      => (int)($offer['bonus_days'] ?? 0),
        'bonus_amount'    => (float)($offer['bonus_amount'] ?? 0),
    ];
}

function offerMatchesVehicleType(string $offerVehicle, ?string $selectedVehicle): bool
{
    $offerV = strtolower(trim($offerVehicle));
    if ($offerV === '' || $offerV === 'all') {
        return true;
    }

    $selectedV = strtolower(trim((string)($selectedVehicle ?? '')));
    if ($selectedV === '') {
        return false;
    }

    $cabFamily = [
        'cab', 'go_cab', 'go_mini', 'go_mini_non_ac', 'go_ac',
        'go_sedan', 'go_premier', 'intercity', 'corporate', 'corporate_ride',
    ];
    if ($offerV === 'cab' || $offerV === 'go_cab') {
        return in_array($selectedV, $cabFamily, true)
            || str_starts_with($selectedV, 'cab_')
            || str_starts_with($selectedV, 'go_cab_');
    }
    if ($offerV === 'bike' || $offerV === 'go_bike') {
        return $selectedV === 'bike'
            || $selectedV === 'go_bike'
            || str_starts_with($selectedV, 'bike_');
    }

    return $offerV === $selectedV;
}

function checkOfferEligibility(
    PDO $pdo,
    array $offer,
    int $userId,
    string $role,
    float $amount,
    ?string $vehicleType = null
): array {
    if (($offer['status'] ?? 'inactive') !== 'active') {
        return ['eligible' => false, 'reason' => 'This offer is currently inactive.', 'discount_amount' => 0.0, 'final_amount' => round($amount, 2)];
    }

    $targetRole = $offer['target_role'] ?? 'user';
    if ($targetRole !== 'all' && $targetRole !== $role) {
        return ['eligible' => false, 'reason' => 'This offer is not valid for your account type.', 'discount_amount' => 0.0, 'final_amount' => round($amount, 2)];
    }

    $now = time();
    if (!empty($offer['starts_at']) && strtotime($offer['starts_at']) > $now) {
        return ['eligible' => false, 'reason' => 'This offer has not started yet.', 'discount_amount' => 0.0, 'final_amount' => round($amount, 2)];
    }
    if (!empty($offer['expires_at']) && strtotime($offer['expires_at']) <= $now) {
        return ['eligible' => false, 'reason' => 'This offer has expired.', 'discount_amount' => 0.0, 'final_amount' => round($amount, 2)];
    }

    $offerVehicle = trim((string)($offer['vehicle_type'] ?? ''));
    if (!offerMatchesVehicleType($offerVehicle, $vehicleType)) {
        $reason = ($vehicleType === null || trim($vehicleType) === '')
            ? "Please select a {$offerVehicle} ride to apply this offer."
            : "Offer is only valid for {$offerVehicle} rides.";
        return ['eligible' => false, 'reason' => $reason, 'discount_amount' => 0.0, 'final_amount' => round($amount, 2)];
    }

    $totalLimit = isset($offer['total_usage_limit']) && $offer['total_usage_limit'] !== null ? (int)$offer['total_usage_limit'] : null;
    if ($totalLimit !== null && $totalLimit > 0 && (int)$offer['used_count'] >= $totalLimit) {
        return ['eligible' => false, 'reason' => 'Offer usage limit has been reached.', 'discount_amount' => 0.0, 'final_amount' => round($amount, 2)];
    }

    if ($userId > 0) {
        $perUserLimit = (int)($offer['usage_limit_per_user'] ?? 1);
        if ($perUserLimit > 0) {
            $uStmt = $pdo->prepare('SELECT COUNT(*) FROM offer_redemptions WHERE offer_id = ? AND user_id = ? AND status = "applied"');
            $uStmt->execute([(int)$offer['id'], $userId]);
            if ((int)$uStmt->fetchColumn() >= $perUserLimit) {
                return ['eligible' => false, 'reason' => 'You have already used this offer the maximum number of times.', 'discount_amount' => 0.0, 'final_amount' => round($amount, 2)];
            }
        }
    }

    return calculateOfferDiscount($offer, $amount);
}

function formatOfferRow(array $row, ?float $price = null, ?array $eligibility = null): array
{
    $now = time();
    $totalLim = isset($row['total_usage_limit']) && $row['total_usage_limit'] !== null ? (int)$row['total_usage_limit'] : null;
    $isLimitReached = $totalLim !== null && $totalLim > 0 && (int)$row['used_count'] >= $totalLim;
    $isExpired = (!empty($row['expires_at']) && strtotime($row['expires_at']) <= $now) || $isLimitReached;
    $isScheduled = !empty($row['starts_at']) && strtotime($row['starts_at']) > $now;
    if (($row['status'] ?? 'inactive') === 'inactive') {
        $effectiveStatus = 'inactive';
    } elseif ($isExpired) {
        $effectiveStatus = 'expired';
    } elseif ($isScheduled) {
        $effectiveStatus = 'scheduled';
    } else {
        $effectiveStatus = 'active';
    }

    $data = [
        'id'                   => (int)$row['id'],
        'code'                 => $row['code'],
        'title'                => $row['title'],
        'subtitle'             => $row['subtitle'],
        'description'          => $row['description'],
        'tag'                  => $row['tag'],
        'target_role'          => $row['target_role'],
        'vehicle_type'         => $row['vehicle_type'],
        'discount_type'        => $row['discount_type'],
        'discount_value'       => (float)$row['discount_value'],
        'max_discount'         => $row['max_discount'] !== null ? (float)$row['max_discount'] : null,
        'upto'                 => $row['max_discount'] !== null ? (float)$row['max_discount'] : null,
        'bonus_days'           => (int)($row['bonus_days'] ?? 0),
        'bonus_amount'         => (float)($row['bonus_amount'] ?? 0),
        'min_amount'           => (float)$row['min_amount'],
        'max_amount'           => $row['max_amount'] !== null ? (float)$row['max_amount'] : null,
        'usage_limit_per_user' => (int)$row['usage_limit_per_user'],
        'total_usage_limit'    => $row['total_usage_limit'] !== null ? (int)$row['total_usage_limit'] : null,
        'used_count'           => (int)$row['used_count'],
        'starts_at'            => $row['starts_at'],
        'expires_at'           => $row['expires_at'],
        'status'               => $row['status'],
        'effective_status'     => $effectiveStatus,
        'is_expired'           => $isExpired,
        'created_at'           => $row['created_at'],
        'updated_at'           => $row['updated_at'],
    ];

    if ($price !== null && $eligibility !== null) {
        $data['price_check'] = [
            'original_amount' => round($price, 2),
            'is_eligible'     => $eligibility['eligible'],
            'reason'          => $eligibility['reason'],
            'discount_amount' => $eligibility['discount_amount'],
            'final_amount'    => $eligibility['final_amount'],
        ];
    }

    return $data;
}

function getOptionalAuthUser(PDO $pdo): ?array
{
    $token = getBearerToken();
    if (!$token) {
        return null;
    }
    $payload = verifyToken($pdo, $token);
    if (!$payload || empty($payload['user_id'])) {
        return null;
    }
    return $payload;
}

function handleOfferList(PDO $pdo, string $role): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        sendResponse(false, 'Method not allowed. Use GET.', null, 405);
    }

    $auth = getOptionalAuthUser($pdo);
    $userId = ($auth && ($auth['role'] ?? '') === $role) ? (int)$auth['user_id'] : 0;
    $price = isset($_GET['amount']) && is_numeric($_GET['amount']) ? (float)$_GET['amount'] : null;
    $vehicleType = isset($_GET['vehicle_type']) ? trim((string)$_GET['vehicle_type']) : null;

    try {
        $stmt = $pdo->prepare('
            SELECT * FROM offers_promos
            WHERE status = "active"
              AND target_role IN (?, "all")
              AND (starts_at IS NULL OR starts_at <= NOW())
              AND (expires_at IS NULL OR expires_at > NOW())
              AND (total_usage_limit IS NULL OR total_usage_limit = 0 OR used_count < total_usage_limit)
            ORDER BY id DESC
        ');
        $stmt->execute([$role]);

        $offers = [];
        foreach ($stmt->fetchAll() as $row) {
            $eligibility = $price !== null
                ? checkOfferEligibility($pdo, $row, $userId, $role, $price, $vehicleType)
                : null;
            $offers[] = formatOfferRow($row, $price, $eligibility);
        }

        sendResponse(true, 'Offers fetched successfully.', [
            'role'   => $role,
            'amount' => $price,
            'offers' => $offers,
        ]);
    } catch (PDOException $e) {
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

function handleOfferApply(PDO $pdo, string $role): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendResponse(false, 'Method not allowed. Use POST.', null, 405);
    }

    $auth = authenticate($pdo, $role);
    $userId = (int)$auth['user_id'];

    $input = getJsonInput();
    $code = strtoupper(trim((string)($input['code'] ?? '')));
    $offerId = (int)($input['offer_id'] ?? 0);
    $amount = $input['amount'] ?? $input['price'] ?? null;
    $vehicleType = trim((string)($input['vehicle_type'] ?? ''));
    $referenceId = trim((string)($input['reference_id'] ?? ''));
    $previewOnly = filter_var($input['preview_only'] ?? false, FILTER_VALIDATE_BOOLEAN);

    if ($code === '' && $offerId <= 0) {
        sendResponse(false, 'Either promo code or offer_id is required.', null, 422);
    }
    if (!is_numeric($amount) || (float)$amount <= 0) {
        sendResponse(false, 'Valid positive amount/price is required.', null, 422);
    }
    $price = (float)$amount;

    try {
        if ($offerId > 0) {
            $stmt = $pdo->prepare('SELECT * FROM offers_promos WHERE id = ? LIMIT 1');
            $stmt->execute([$offerId]);
        } else {
            $stmt = $pdo->prepare('SELECT * FROM offers_promos WHERE code = ? LIMIT 1');
            $stmt->execute([$code]);
        }
        $offer = $stmt->fetch();
        if (!$offer) {
            sendResponse(false, 'Promo code not found.', null, 404);
        }

        $check = checkOfferEligibility($pdo, $offer, $userId, $role, $price, $vehicleType ?: null);
        if (!$check['eligible']) {
            sendResponse(false, $check['reason'] ?? 'Offer is not eligible for this price.', [
                'code'            => $offer['code'],
                'original_amount' => round($price, 2),
                'min_amount'      => (float)$offer['min_amount'],
            ], 422);
        }

        $redemptionId = null;
        if (!$previewOnly) {
            $pdo->beginTransaction();
            $pdo->prepare('
                INSERT INTO offer_redemptions (offer_id, user_id, user_role, original_amount, discount_amount, final_amount, reference_id, status)
                VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, ""), "applied")
            ')->execute([
                (int)$offer['id'],
                $userId,
                $role,
                round($price, 2),
                $check['discount_amount'],
                $check['final_amount'],
                $referenceId,
            ]);
            $redemptionId = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE offers_promos SET used_count = used_count + 1 WHERE id = ?')->execute([(int)$offer['id']]);
            $pdo->commit();
        }

        sendResponse(true, $previewOnly ? 'Offer discount calculated.' : 'Offer applied successfully.', [
            'redemption_id'   => $redemptionId,
            'offer_id'        => (int)$offer['id'],
            'code'            => $offer['code'],
            'title'           => $offer['title'],
            'discount_type'   => $offer['discount_type'],
            'discount_value'  => (float)$offer['discount_value'],
            'original_amount' => round($price, 2),
            'discount_amount' => $check['discount_amount'],
            'final_amount'    => $check['final_amount'],
            'bonus_days'      => $check['bonus_days'] ?? 0,
            'bonus_amount'    => $check['bonus_amount'] ?? 0.0,
            'preview_only'    => $previewOnly,
        ]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

function getOffersTableColumns(PDO $pdo): array
{
    try {
        return $pdo->query('SHOW COLUMNS FROM offers_promos')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}
