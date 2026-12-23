<?php
/**
 * User App: Verify UPI ID (VPA) Format, Provider Handle & Optional Cashfree VPA Check
 * Endpoint: POST /app/api/user/wallet/verify_upi
 * Body: {"upi_id": "name@okicici"}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

authenticate($pdo, 'user');

$input = getJsonInput();
$upiId = strtolower(trim((string)($input['upi_id'] ?? '')));

if ($upiId === '' || !preg_match('/^[a-z0-9._-]{2,64}@[a-z0-9]{2,32}$/', $upiId)) {
    sendResponse(false, 'Invalid UPI ID format. Example: name@okicici or mobile@ybl.', null, 422);
}

$parts  = explode('@', $upiId, 2);
$handle = $parts[1] ?? '';

$providerMap = [
    'okicici'    => 'Google Pay',
    'okhdfcbank' => 'Google Pay',
    'okaxis'     => 'Google Pay',
    'oksbi'      => 'Google Pay',
    'ybl'        => 'PhonePe',
    'ibl'        => 'PhonePe',
    'axl'        => 'PhonePe',
    'paytm'      => 'Paytm',
    'ptsbi'      => 'Paytm',
    'pthdfc'     => 'Paytm',
    'ptaxis'     => 'Paytm',
    'ptyes'      => 'Paytm',
    'upi'        => 'BHIM UPI',
    'sbi'        => 'SBI UPI',
    'icici'      => 'ICICI UPI',
    'hdfcbank'   => 'HDFC UPI',
    'axisbank'   => 'Axis UPI',
    'kotak'      => 'Kotak UPI',
    'indus'      => 'IndusInd UPI',
    'apl'        => 'Amazon Pay',
    'yapl'       => 'Amazon Pay',
    'rapl'       => 'Amazon Pay',
    'fbl'        => 'Federal UPI',
    'barodampay' => 'BOB UPI',
    'freecharge' => 'Freecharge UPI',
];

if (!isset($providerMap[$handle])) {
    sendResponse(false, "Unrecognized UPI handle (@{$handle}). Please use a valid GPay, PhonePe, Paytm, or bank UPI ID.", null, 422);
}

$providerName = $providerMap[$handle];
$accountHolder = null;
$bankVerified = false;

// Optional Cashfree VPA validation if configured
$cfHelper = __DIR__ . '/../../../shared/cashfree_helper.php';
if (file_exists($cfHelper)) {
    require_once $cfHelper;
    $cfg = getCashfreeConfig();
    if (isCashfreeConfigured($cfg) && function_exists('cashfreeApiRequest')) {
        $cfRes = cashfreeApiRequest('POST', '/verification/upi', ['vpa' => $upiId]);
        if (!empty($cfRes['ok']) && is_array($cfRes['data'])) {
            $valid = !empty($cfRes['data']['valid']) || strtolower((string)($cfRes['data']['status'] ?? '')) === 'valid';
            if (isset($cfRes['data']['valid']) && !$cfRes['data']['valid']) {
                sendResponse(false, 'UPI ID does not exist or is inactive.', null, 422);
            }
            if ($valid) {
                $bankVerified = true;
                $accountHolder = $cfRes['data']['name_at_bank'] ?? ($cfRes['data']['name'] ?? null);
            }
        }
    }
}

sendResponse(true, "{$providerName} UPI ID verified.", [
    'upi_id'         => $upiId,
    'provider'       => $providerName,
    'handle'         => $handle,
    'verified'       => true,
    'bank_verified'  => $bankVerified,
    'account_holder' => $accountHolder,
]);
