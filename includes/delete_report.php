<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
startAppSession();
$currentUser = getCurrentUser();

if ($currentUser === null || $currentUser['role'] !== 'admin') {
    http_response_code($currentUser === null ? 401 : 403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Aksi ini hanya untuk admin.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$isJsonRequest = str_contains(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')
    || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Method tidak diizinkan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawBody = (string) file_get_contents('php://input');
if (str_contains(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    $decoded = json_decode($rawBody, true);
    $payload = is_array($decoded) ? $decoded : [];
} else {
    $payload = $_POST;
}

$csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $payload['csrf_token'] ?? '');
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Token CSRF tidak valid.'], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
        header('Location: ../dashboard.php');
    }
    exit;
}

$reportId = (int) ($payload['report_id'] ?? 0);
if ($reportId <= 0) {
    http_response_code(400);
    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'ID laporan tidak valid.'], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'ID laporan tidak valid.';
        header('Location: ../dashboard.php');
    }
    exit;
}

try {
    $deleted = deleteReportById($reportId);
    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => $deleted,
            'report_id' => $reportId,
            'message' => $deleted ? "Laporan #{$reportId} berhasil dihapus." : 'Laporan tidak ditemukan.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($deleted) {
        $_SESSION['flash'] = "Laporan #{$reportId} beserta detail indikatornya berhasil dihapus.";
    } else {
        $_SESSION['flash_error'] = "Laporan #{$reportId} tidak ditemukan.";
    }
    header('Location: ../dashboard.php');
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Gagal menghapus laporan.'], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Terjadi kesalahan saat menghapus laporan.';
        header('Location: ../dashboard.php');
    }
    exit;
}

