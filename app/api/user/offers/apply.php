<?php
/**
 * User App: Apply / Avail Offer by Price
 * Endpoint: POST /app/api/user/offers/apply
 * Body: {"code": "FIRST75", "amount": 200, "vehicle_type": "cab", "preview_only": false}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/offer_helper.php';

handleOfferApply($pdo, 'user');
