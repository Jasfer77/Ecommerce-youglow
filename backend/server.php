<?php

// Laravel's local PHP server otherwise serves files in public/ directly.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$file = realpath(__DIR__.'/public'.$path);
$stories = realpath(__DIR__.'/storage/app/public/success-stories');
if (preg_match('~^/+storage/+success-stories(?:/|$)~i', $path)
    || ($file !== false && $stories !== false && str_starts_with($file, $stories.'/'))) {
    http_response_code(404);
    return true;
}

if ($path !== '/' && is_file(__DIR__.'/public'.$path)) {
    return false;
}

require __DIR__.'/public/index.php';
