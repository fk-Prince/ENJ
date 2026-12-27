<?php

// Starts the API on http://localhost:8000 for developing. Same as "php artisan serve", but with
// room for uploads: XAMPP only allows 2 MB, and "artisan serve" can't change that.
// opcache makes every request about three times faster. Changed files are still picked up right away.
$root = dirname(__DIR__);
chdir("{$root}/public");
echo "API running on http://localhost:8000 (Ctrl+C to stop)\n";

passthru(implode(' ', array_map(escapeshellarg(...), [
    PHP_BINARY, ...(extension_loaded('Zend OPcache') ? [] : ['-d', 'zend_extension=opcache']), '-d', 'opcache.enable=1', '-d', 'opcache.revalidate_freq=0',
    '-d', 'upload_max_filesize=40M', '-d', 'post_max_size=60M', '-S', '127.0.0.1:8000',
    "{$root}/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php",
])), $status);

exit($status);
