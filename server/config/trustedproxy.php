<?php

return [
    // Address of the reverse proxy, or several with commas. Only these may tell us the real visitor, host and https.
    // Laravel reads this by itself. Empty means nobody.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
