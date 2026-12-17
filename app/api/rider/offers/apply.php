<?php
/**
 * Rider App: Apply / Avail Offer by Price
 * Endpoint: POST /app/api/rider/offers/apply
 * Body: {"code": "RIDER50", "amount": 499, "vehicle_type": "bike", "preview_only": false}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/offer_helper.php';

handleOfferApply($pdo, 'rider');
