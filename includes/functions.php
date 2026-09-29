<?php
/**
 * Shared Utility Functions
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

function dpp_e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dpp_utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function dpp_generate_product_id(): string
{
    return 'DPP-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function dpp_is_valid_product_id_format(string $productId): bool
{
    return (bool) preg_match('/^DPP-[A-Za-z0-9_-]{4,56}$/', $productId);
}

function dpp_passport_url(string $productId): string
{
    $base = dpp_config()['app_url'];
    return $base . '/product_passport.php?id=' . rawurlencode($productId);
}

function dpp_validate_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return checkdate($m, $d, $y);
}

function dpp_flash(string $type, string $message): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['dpp_flashes'][] = ['type' => $type, 'message' => $message];
    }
}

function dpp_get_flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return [];
    }
    $flashes = $_SESSION['dpp_flashes'] ?? [];
    unset($_SESSION['dpp_flashes']);
    return is_array($flashes) ? $flashes : [];
}

function dpp_redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function dpp_json_response(array $payload, int $status = 200): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function dpp_json_error(string $message, int $status = 400, array $details = []): never
{
    $body = ['error' => $message, 'status' => $status];
    if ($details !== []) {
        $body['details'] = $details;
    }
    dpp_json_response($body, $status);
}

function dpp_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new InvalidArgumentException('Malformed JSON request body.');
    }
    return $decoded;
}

function dpp_handle_document_upload(array $file, string $productId): ?array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('File upload failed with error code ' . (int) $file['error'] . '.');
    }
    $maxBytes = dpp_config()['security']['upload_max_bytes'];
    if (($file['size'] ?? 0) > $maxBytes) {
        throw new InvalidArgumentException('Uploaded file exceeds maximum allowed size of ' . round($maxBytes / 1048576, 1) . ' MB.');
    }

    $tmpPath = $file['tmp_name'] ?? '';
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new InvalidArgumentException('Invalid uploaded file source.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmpPath);
    $allowed = [
        'application/pdf' => 'pdf',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        throw new InvalidArgumentException('Unsupported file type. Allowed: PDF, PNG, JPEG, WEBP.');
    }

    $uploadDir = dpp_config()['upload_dir'];
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $ext = $allowed[$mime];
    $safePid = preg_replace('/[^A-Za-z0-9_-]/', '_', $productId);
    $storedName = $safePid . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destPath = $uploadDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        throw new RuntimeException('Failed to persist uploaded document.');
    }

    return [
        'original_name' => basename((string) ($file['name'] ?? $storedName)),
        'stored_path' => 'storage/uploads/' . $storedName,
        'mime_type' => $mime,
    ];
}

function dpp_bootstrap_sqlite_if_needed(PDO $pdo): void
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
        return;
    }
    $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'");
    if ($stmt && $stmt->fetchColumn()) {
        return;
    }
    $schemaFile = DPP_ROOT . DIRECTORY_SEPARATOR . 'sql' . DIRECTORY_SEPARATOR . 'schema_sqlite.sql';
    if (is_file($schemaFile)) {
        $sql = file_get_contents($schemaFile);
        if ($sql !== false) {
            $pdo->exec($sql);
        }
    }
}
