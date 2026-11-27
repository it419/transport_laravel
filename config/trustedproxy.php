<?php

return [
    /*
    | Reverse proxies or load balancers in front of the app, by address (comma-separated, CIDR allowed). Their
    | X-Forwarded-For is read as the visitor's address, which the sign-in rate limits count by (security review S4).
    | Leave empty when the app is reached directly: the header is then ignored, so no one can choose their address.
    | Never '*' unless every request really comes through the proxy.
    */
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
