<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/db.php';

try {
    if (getCurrentUser() === null) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Silakan login terlebih dahulu.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $roomId = isset($_GET['room_id']) ? (int) $_GET['room_id'] : null;
    $roomCode = isset($_GET['room_code']) ? (string) $_GET['room_code'] : null;
    $roomName = isset($_GET['room_name']) ? (string) $_GET['room_name'] : null;

    $room = getRoomByIdOrCode($roomId, $roomCode, $roomName);
    if (!$room) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => 'Ruangan tidak ditemukan.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $indicators = getIndicatorsByRoomId((int) $room['id']);

    echo json_encode([
        'success' => true,
        'room' => $room,
        'indicators' => $indicators,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Gagal memuat indikator ruangan.',
    ], JSON_UNESCAPED_UNICODE);
}

