<?php

function load_env_file(string $path): void {
    if (!is_file($path)) return;

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value);
    }
}

function json_response(mixed $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
}

function json_input(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];

    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function normalize_email(string $email): string {
    return strtolower(trim($email));
}

function clean_display_name(string $name): string {
    $cleaned = preg_replace('/[^a-zA-Z\s]/', '', $name) ?? '';
    $cleaned = preg_replace('/\s+/', ' ', $cleaned) ?? '';
    return trim($cleaned);
}

function require_user_id(): int {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['user_id'])) {
        json_response(['error' => 'Unauthorized'], 401);
        exit;
    }

    return (int)$_SESSION['user_id'];
}

function current_user_id(): ?int {
    if (session_status() === PHP_SESSION_NONE) session_start();
    return empty($_SESSION['user_id']) ? null : (int)$_SESSION['user_id'];
}

function public_base_path(): string {
    return realpath(__DIR__ . '/public') ?: (__DIR__ . '/public');
}

function request_origin_base(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePath = rtrim(str_replace('/index.php', '', $script), '/');

    return $scheme . '://' . $host . $basePath;
}

function frontend_base_url(): string {
    $configured = trim($_ENV['FRONTEND_URL'] ?? $_ENV['APP_URL'] ?? '');
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    $origin = trim($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '') {
        return rtrim($origin, '/');
    }

    return rtrim(request_origin_base(), '/');
}

function activation_url(string $token): string {
    return frontend_base_url() . '/activate?token=' . urlencode($token);
}

function asset_url(?string $path): string {
    if (!$path) return '';
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, 'data:')) {
        return $path;
    }

    return rtrim(request_origin_base(), '/') . '/' . ltrim($path, '/');
}

function relative_upload_path(string $directory, string $filename): string {
    return '/uploads/' . trim($directory, '/') . '/' . $filename;
}

function save_data_url_upload(string $dataUrl, string $directory, string $prefix): string {
    if (!preg_match('/^data:image\/(png|jpe?g|gif|webp);base64,(.+)$/i', $dataUrl, $matches)) {
        throw new InvalidArgumentException('Invalid image data');
    }

    $extension = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
    $binary = base64_decode($matches[2], true);
    if ($binary === false) {
        throw new InvalidArgumentException('Invalid image data');
    }

    $uploadDir = public_base_path() . '/uploads/' . trim($directory, '/');
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new RuntimeException('Unable to create upload directory');
    }

    $filename = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $path = $uploadDir . '/' . $filename;
    if (file_put_contents($path, $binary) === false) {
        throw new RuntimeException('Unable to save uploaded image');
    }

    return relative_upload_path($directory, $filename);
}

function delete_public_file(?string $relativePath): void {
    if (!$relativePath || str_starts_with($relativePath, 'http') || str_starts_with($relativePath, 'data:')) return;

    $path = public_base_path() . '/' . ltrim($relativePath, '/');
    if (is_file($path)) {
        unlink($path);
    }
}
