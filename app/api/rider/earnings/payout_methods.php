<?php
/**
 * Rider Payout Methods API (Fetch & Save Bank Account / UPI ID)
 * Endpoint: GET  /app/api/rider/earnings/payout_methods
 *           POST /app/api/rider/earnings/payout_methods
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/earnings_helper.php';

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];
$method    = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $walletStmt = $pdo->prepare('SELECT COALESCE(balance, 0.00) FROM wallets WHERE user_id = ? LIMIT 1');
        $walletStmt->execute([$riderId]);
        $balance = (float)($walletStmt->fetchColumn() ?: 0.00);

        sendResponse(true, 'Payout details fetched.', [
            'withdrawable_balance' => round($balance, 2),
            'payout_account'       => getRiderPayoutAccount($pdo, $riderId),
            'withdrawals'          => getRiderWithdrawals($pdo, $riderId, 20),
        ]);
    } catch (PDOException $e) {
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

if ($method === 'POST') {
    $input = getJsonInput();
    ensurePayoutTables($pdo);

    $existingStmt = $pdo->prepare('SELECT * FROM rider_payout_methods WHERE rider_id = ? LIMIT 1');
    $existingStmt->execute([$riderId]);
    $existing = $existingStmt->fetch() ?: [];

    $holderName = array_key_exists('account_holder_name', $input)
        ? trim((string)$input['account_holder_name'])
        : (string)($existing['account_holder_name'] ?? '');
    $bankName = array_key_exists('bank_name', $input)
        ? trim((string)$input['bank_name'])
        : (string)($existing['bank_name'] ?? '');
    $accountNo = array_key_exists('account_number', $input)
        ? preg_replace('/\s+/', '', trim((string)$input['account_number']))
        : (string)($existing['account_number'] ?? '');
    $ifscCode = array_key_exists('ifsc_code', $input)
        ? strtoupper(trim((string)$input['ifsc_code']))
        : (string)($existing['ifsc_code'] ?? '');
    $upiId = array_key_exists('upi_id', $input)
        ? trim((string)$input['upi_id'])
        : (string)($existing['upi_id'] ?? '');
    $preferredMode = strtolower(trim((string)($input['preferred_mode'] ?? ($existing['preferred_mode'] ?? 'upi'))));

    $errors = [];
    $savingBank = array_key_exists('account_number', $input) || array_key_exists('ifsc_code', $input) || array_key_exists('account_holder_name', $input);
    $savingUpi  = array_key_exists('upi_id', $input);

    if ($savingBank && ($accountNo !== '' || $ifscCode !== '' || $holderName !== '')) {
        if ($holderName === '') {
            $errors['account_holder_name'][] = 'Account holder name is required.';
        }
        if ($bankName === '') {
            $errors['bank_name'][] = 'Bank name is required.';
        }
        if (!preg_match('/^\d{9,18}$/', $accountNo)) {
            $errors['account_number'][] = 'Account number must be 9 to 18 digits.';
        }
        if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifscCode)) {
            $errors['ifsc_code'][] = 'Enter a valid 11-character IFSC code (e.g., SBIN0001234).';
        }
    }

    if ($savingUpi && $upiId !== '') {
        if (!preg_match('/^[a-zA-Z0-9.\-_]{2,}@[a-zA-Z]{2,}$/', $upiId)) {
            $errors['upi_id'][] = 'Enter a valid UPI ID (e.g., captain@okicici).';
        }
    }

    if ($accountNo === '' && $upiId === '') {
        $errors['payout'][] = 'Please provide a Bank Account or UPI ID.';
    }

    if (!in_array($preferredMode, ['bank', 'upi'], true)) {
        $preferredMode = $upiId !== '' ? 'upi' : 'bank';
    }

    if (!empty($errors)) {
        sendResponse(false, 'Validation failed.', null, 422, $errors);
    }

    try {
        if ($existing) {
            $pdo->prepare('
                UPDATE rider_payout_methods
                SET account_holder_name = NULLIF(?, ""),
                    bank_name = NULLIF(?, ""),
                    account_number = NULLIF(?, ""),
                    ifsc_code = NULLIF(?, ""),
                    upi_id = NULLIF(?, ""),
                    preferred_mode = ?
                WHERE rider_id = ?
            ')->execute([$holderName, $bankName, $accountNo, $ifscCode, $upiId, $preferredMode, $riderId]);
        } else {
            $pdo->prepare('
                INSERT INTO rider_payout_methods
                (rider_id, account_holder_name, bank_name, account_number, ifsc_code, upi_id, preferred_mode)
                VALUES (?, NULLIF(?, ""), NULLIF(?, ""), NULLIF(?, ""), NULLIF(?, ""), NULLIF(?, ""), ?)
            ')->execute([$riderId, $holderName, $bankName, $accountNo, $ifscCode, $upiId, $preferredMode]);
        }

        sendResponse(true, 'Payout details saved successfully.', [
            'payout_account' => getRiderPayoutAccount($pdo, $riderId),
        ]);
    } catch (PDOException $e) {
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
