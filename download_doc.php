<?php
/**
 * Safe Document / Certificate Download Endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = dpp_db();
dpp_bootstrap_sqlite_if_needed($pdo);

$docId = (int) ($_GET['id'] ?? 0);
if ($docId <= 0) {
    http_response_code(400);
    exit('Invalid document ID.');
}

$stmt = $pdo->prepare('SELECT original_name, stored_path, mime_type FROM product_documents WHERE document_id = :id LIMIT 1');
$stmt->execute([':id' => $docId]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    exit('Document not found.');
}

$realBase = realpath(DPP_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads');
$targetPath = realpath(DPP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $doc['stored_path']));

if ($realBase === false || $targetPath === false || !str_starts_with($targetPath, $realBase) || !is_file($targetPath)) {
    http_response_code(404);
    exit('File missing on server.');
}

header('Content-Type: ' . $doc['mime_type']);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="' . str_replace('"', '', basename((string) $doc['original_name'])) . '"');
header('Content-Length: ' . filesize($targetPath));
readfile($targetPath);
exit;
