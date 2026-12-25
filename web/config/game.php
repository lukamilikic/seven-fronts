<?php

return [
    'resolver' => env('RESOLVER_PATH', base_path('../resolver/build/resolver')),
    'map' => env('MAP_PATH', base_path('../data/map.json')),
];
