<?php
/**
 * User App: Fetch Active Offers & Promos
 * Endpoint: GET /app/api/user/offers/list
 * Optional: ?amount=200&vehicle_type=cab
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/offer_helper.php';

handleOfferList($pdo, 'user');
