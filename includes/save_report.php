<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/forward_chaining.php';
startAppSession();
$currentUser = getCurrentUser();

if ($currentUser === null || $currentUser['role'] !== 'user') {
    http_response_code($currentUser === null ? 401 : 403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Hanya user yang dapat membuat laporan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$isJsonRequest = str_contains(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')
    || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
    || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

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
        echo json_encode(['success' => false, 'error' => 'Sesi tidak valid (CSRF token mismatch). Muat ulang halaman.'], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Sesi tidak valid. Silakan muat ulang halaman dan coba lagi.';
        header('Location: ../index.php?page=denah');
    }
    exit;
}

try {
    $roomId = isset($payload['room_id']) ? (int) $payload['room_id'] : null;
    $roomCode = isset($payload['room_code']) ? (string) $payload['room_code'] : null;
    $roomName = isset($payload['room_name']) ? (string) $payload['room_name'] : null;

    $room = getRoomByIdOrCode($roomId, $roomCode, $roomName);
    if (!$room) {
        http_response_code(404);
        if ($isJsonRequest) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Ruangan tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
        } else {
            $_SESSION['flash_error'] = 'Ruangan tidak ditemukan.';
            header('Location: ../index.php?page=denah');
        }
        exit;
    }

    $rawIndicators = $payload['indicators'] ?? [];
    if (!is_array($rawIndicators)) {
        $rawIndicators = [];
    }

    $notes = trim((string) ($payload['notes'] ?? ''));
    if (mb_strlen($notes) > 1000) {
        $notes = mb_substr($notes, 0, 1000);
    }

    $activeFacts = normalizeWorkingMemory($rawIndicators);
    $evaluation = cek_aturan($activeFacts);
    $saved = saveReportTransaction((int) $room['id'], $activeFacts, $evaluation, (int) $currentUser['id'], $notes);

    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'message' => 'Laporan kondisi ' . $room['name'] . ' berhasil disimpan.',
            'report_id' => $saved['report_id'],
            'report_date' => $saved['report_date'],
            'room' => [
                'id' => (int) $room['id'],
                'name' => $room['name'],
                'code' => $room['code'],
            ],
            'result' => $evaluation,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $_SESSION['flash'] = sprintf(
        'Laporan %s berhasil disimpan (Status: %s, Confidence: %s%%, Estimasi Kerugian: %s/hari).',
        $room['name'],
        $evaluation['status'],
        $evaluation['confidence_pct'],
        formatRupiah($evaluation['kerugian_rp'])
    );
    header('Location: ../dashboard.php');
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Terjadi kesalahan saat menyimpan laporan.'], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Terjadi kesalahan saat menyimpan laporan.';
        header('Location: ../index.php?page=denah');
    }
    exit;
}
