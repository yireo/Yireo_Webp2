<?php 
declare(strict_types=1);

// phpcs:ignoreFile

/**
 * Router for the PHP built-in webserver, started with `pub/` as document root
 *
 * Without a router, the built-in webserver returns a 404 for every URL with a file extension (like a product URL
 * `foo.html`) that does not exist as a file. Magento its own `phpserver/router.php` serves static files itself with
 * a limited list of MIME types (lacking WebP, for instance), so existing files are left to the webserver instead.
 */

if (str_starts_with((string)getenv('MAGENTO_BASE_URL'), 'https://')) {
    $_SERVER['HTTPS'] = 'on';
}

$documentRoot = $_SERVER['DOCUMENT_ROOT'];
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (str_contains($path, "\0") || in_array('..', explode('/', str_replace('\\', '/', $path)), true)) {
    http_response_code(400);
    return true;
}

if ($path !== '/' && is_file($documentRoot . $path)) {
    if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php') {
        return false;
    }

    if (!in_array($path, ['/index.php', '/static.php', '/get.php', '/health_check.php'], true)) {
        http_response_code(404);
        return true;
    }

    if ($path !== '/index.php') {
        require $documentRoot . $path;
        return true;
    }
}

if (str_starts_with($path, '/static/')) {
    $_GET['resource'] = (string)preg_replace('#^/static/(version\d+/)?#', '', $path);
    require $documentRoot . '/static.php';
    return true;
}

if (str_starts_with($path, '/media/')) {
    require $documentRoot . '/get.php';
    return true;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $documentRoot . '/index.php';
require $documentRoot . '/index.php';
