<?php
/**
 * Rider App: Fetch Active Offers & Promos
 * Endpoint: GET /app/api/rider/offers/list
 * Optional: ?amount=499&vehicle_type=bike
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/offer_helper.php';

handleOfferList($pdo, 'rider');
