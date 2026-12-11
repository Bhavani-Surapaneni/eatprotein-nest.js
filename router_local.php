<?php
// LOCAL DEVELOPMENT ONLY. Do not upload. From this folder (api/):
//
//     php -S localhost:8080 router_local.php
//
// PHP's built-in server ignores .htaccess, so without this every route
// (/User/login, /nutrition/...) is looked up as a file and returns 404.
// This sends every request through CodeIgniter, the way Apache's rewrite does.

// Only ever runs under "php -S". If this file is uploaded by mistake, it does nothing.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);
date_default_timezone_set('Asia/Kolkata');
chdir(__DIR__);

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');

// ---- Uploaded images ----
// The database stores images as "api/writable/uploads/...", relative to the
// live site root (the folder ABOVE api/). Locally this folder is the root, so
// "/api/writable/..." is served from "./writable/...". Files that are not on
// this machine (uploaded on the live server after the local copy) are fetched
// from the live server instead, so every image still shows.
if (preg_match('#^/(?:api/)?writable/uploads/#', $path)) {
    $relative = preg_replace('#^/(?:api/)?#', '', $path);
    $file = realpath(__DIR__ . '/' . $relative);
    $uploads = realpath(__DIR__ . '/writable/uploads');
    // realpath + prefix check: "../" in the URL can never reach other files.
    if ($file !== false && $uploads !== false && strpos($file, $uploads) === 0 && is_file($file)) {
        $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
                  'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf'];
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!isset($types[$ext])) { http_response_code(403); exit; } // never serve .php, .htaccess, etc.
        header('Content-Type: ' . $types[$ext]);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=86400'); // the browser keeps images for a day
        header('Access-Control-Allow-Origin: *');
        readfile($file);
        exit;
    }
    header('Location: https://api.eatprotein.in/api/' . ltrim($relative, '/'), true, 302);
    exit;
}

// Other real files that exist (favicon etc.) are served as they are.
if ($path !== '/' && is_file(__DIR__ . $path) && substr($path, -4) !== '.php') {
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __FILE__;

$pathsConfig = __DIR__ . '/app/Config/Paths.php';
require realpath($pathsConfig) ?: $pathsConfig;
$paths = new Config\Paths();

$bootstrap = rtrim($paths->systemDirectory, '\\/ ') . DIRECTORY_SEPARATOR . 'bootstrap.php';
$app = require realpath($bootstrap) ?: $bootstrap;

// .env holds the SERVER settings (testapi.eatprotein.in). On this PC, use the
// local XAMPP database and address instead. Set after .env is loaded, so these win.
$local = [
    'database.default.hostname' => '127.0.0.1',
    'database.default.database' => 'eatprotein_local',
    'database.default.username' => 'root',
    'database.default.password' => '',
    'app.baseURL' => 'http://localhost:8080/',
];
foreach ($local as $name => $value) {
    putenv("$name=$value");
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

$app->run();
