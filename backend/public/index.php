<?php

declare(strict_types=1);

session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');

require_once __DIR__ . '/../helpers.php';
load_env_file(__DIR__ . '/../.env');

require_once __DIR__ . '/../services/EmailService.php';
require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/UserService.php';
require_once __DIR__ . '/../services/LabelService.php';
require_once __DIR__ . '/../services/NoteService.php';
require_once __DIR__ . '/../services/ShareService.php';
require_once __DIR__ . '/../services/WsTokenService.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../controllers/UserController.php';
require_once __DIR__ . '/../controllers/NoteController.php';
require_once __DIR__ . '/../controllers/LabelController.php';
require_once __DIR__ . '/../controllers/ShareController.php';
require_once __DIR__ . '/../controllers/WsTokenController.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

header('Content-Type: application/json; charset=utf-8');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

set_exception_handler(function(Throwable $e) {
    json_response(['error' => 'Server error', 'detail' => $e->getMessage()], 500);
});

$dbConfig = require __DIR__ . '/../config/database.php';
$db = new PDO(
    "mysql:host={$dbConfig['host']};dbname={$dbConfig['name']};charset=utf8mb4",
    $dbConfig['user'],
    $dbConfig['pass'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$apiOffset = strpos($path, '/api');
if ($apiOffset !== false) {
    $path = substr($path, $apiOffset);
} else {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePath = rtrim(str_replace('/index.php', '', $scriptName), '/');
    if ($basePath !== '' && str_starts_with($path, $basePath)) {
        $path = substr($path, strlen($basePath)) ?: '/';
    }
}

$routes = require __DIR__ . '/../routes/api.php';
foreach ($routes as [$routeMethod, $routePath, $handler]) {
    if ($method !== $routeMethod) continue;

    $pattern = preg_replace('/:([a-zA-Z_][a-zA-Z0-9_]*)/', '(?P<$1>[^/]+)', $routePath);
    $pattern = '#^' . $pattern . '$#';
    if (!preg_match($pattern, $path, $matches)) continue;

    foreach ($matches as $key => $value) {
        if (!is_int($key)) $_GET[$key] = urldecode($value);
    }

    $handler($db);
    exit;
}

json_response(['error' => 'Not Found', 'path' => $path], 404);
