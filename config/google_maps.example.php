<?php
/**
 * Google Maps Backend Server Configuration Template
 * Restrict your server API key by Server IP in Google Cloud Console
 * and enable ONLY: Places API, Directions API, Geocoding API.
 * Copy to config/google_maps.php or set GOOGLE_MAPS_API_KEY env var.
 */
return [
    'api_key'       => getenv('GOOGLE_MAPS_API_KEY') ?: '',
    'country'       => 'in',
    'language'      => 'en',
    'cache_ttl_sec' => [
        'autocomplete'  => 1800,     // 30 min
        'place_details' => 2592000,  // 30 days
        'geocode'       => 2592000,  // 30 days
        'directions'    => 1800,     // 30 min
    ],
];
