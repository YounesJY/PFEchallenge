<?php

// Router for PHP's built-in server: let real files (CSS, JS, images, assets)
// be served directly, and send everything else to the Symfony front controller.
$publicDir = '/app/public';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($path !== '/' && is_file($publicDir.$path)) {
    return false;
}

require $publicDir.'/index.php';
