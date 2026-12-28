<?php

return [
    /**
     * Determines whether routes should be automatically registered.
     * If set to false, users must manually define routes or publish them.
     */
    'register_routes' => true,

    /**
     * Middleware applied to all the automatically registered routes, for example ['throttle:60,1'].
     */
    'middleware' => [],

    /**
     * Middleware applied to the routes that fetch data from the source (/lotoro-649 and /lotoro-540).
     * A single request can start hundreds of requests to the source, so only the authenticated users are allowed.
     * For an API, use the guard of your application, for example ['auth:sanctum'].
     */
    'fetch_middleware' => ['web', 'auth'],
];
