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
        'autocomplete'  => 300,     // 5 min
        'place_details' => 86400,   // 24 hours
        'geocode'       => 86400,   // 24 hours
        'directions'    => 300,     // 5 min
    ],
];
