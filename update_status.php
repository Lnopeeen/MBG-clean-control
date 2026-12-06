<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db.php';
startAppSession();

$currentUser = getCurrentUser();
if ($currentUser === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Silakan login terlebih dahulu.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($currentUser['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Aksi ini hanya untuk admin.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'Method tidak diizinkan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Data permintaan tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $payload['csrf_token'] ?? '');
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token CSRF tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$reportIdValue = $payload['report_id'] ?? null;
$reportId = is_int($reportIdValue) || is_string($reportIdValue)
    ? filter_var($reportIdValue, FILTER_VALIDATE_INT)
    : false;
$status = $payload['status'] ?? null;
$allowedStatuses = ['In Progress', 'Resolved'];
if ($reportId === false || $reportId === null || $reportId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID laporan tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!is_string($status) || !in_array($status, $allowedStatuses, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Status laporan tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = getDatabase();
    $pdo->beginTransaction();

    $exists = $pdo->prepare('SELECT id FROM reports WHERE id = :report_id');
    $exists->execute(['report_id' => $reportId]);
    if (!$exists->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Laporan tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $update = $pdo->prepare('UPDATE reports SET status = :status WHERE id = :report_id');
    $update->execute([
        'status' => $status,
        'report_id' => $reportId,
    ]);
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'report_id' => $reportId,
        'status' => $status,
        'message' => 'Status laporan berhasil diperbarui.',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Gagal memperbarui status laporan.'], JSON_UNESCAPED_UNICODE);
}
