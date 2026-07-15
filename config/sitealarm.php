<?php

return [
    'docs_url' => 'https://docs.sitealarm.app',
    'hello_mail' => 'hello@sitealarm.app',
    'user_agent' => 'Mozilla/5.0 (compatible; Sitealarm/4.4; +https://docs.sitealarm.app/)',
    'verify_ttl' => 60*60,
    'probe' => [
        'main_url'       => env('PROBE_MAIN_URL', ''),
        'location_token' => env('PROBE_LOCATION_TOKEN', ''),
        'location_slug'  => env('PROBE_LOCATION_SLUG', ''),
    ],
];
