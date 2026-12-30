<?php

return [
    'resolver' => env('RESOLVER_PATH', base_path('../resolver/build/resolver')),
    'map' => env('MAP_PATH', base_path('../data/map.json')),
    'owner_id' => (int) env('OWNER_ID'), // the account that can read players' feedback
    // Behind a proxy that ends HTTPS, such as nginx or a cloud router: its addresses, separated by commas, or * for any.
    // Without it, links come out as http and every visitor seems to have the same address.
    'trusted_proxies' => env('TRUSTED_PROXIES'),
];
