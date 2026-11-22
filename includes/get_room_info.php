<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/db.php';

try {
    $roomId = isset($_GET['room_id']) ? (int) $_GET['room_id'] : null;
    $roomCode = isset($_GET['room_code']) ? (string) $_GET['room_code'] : null;
    $roomName = isset($_GET['room_name']) ? (string) $_GET['room_name'] : null;

    if ($roomId || $roomCode || $roomName) {
        $room = getRoomByIdOrCode($roomId, $roomCode, $roomName);
        if (!$room) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Ruangan tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $pdo = getDatabase();
        $stmt = $pdo->prepare('
            SELECT id, report_date, status_akhir, problem, confidence, kerugian_rp, solusi, notes, severity
            FROM reports
            WHERE room_id = :room_id
            ORDER BY id DESC
            LIMIT 5
        ');
        $stmt->execute(['room_id' => (int) $room['id']]);
        $recent = $stmt->fetchAll();

        echo json_encode([
            'success' => true,
            'room' => $room,
            'indicators' => getIndicatorsByRoomId((int) $room['id']),
            'recent_reports' => $recent,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'success' => true,
        'rooms' => getAllRoomsWithStatus(),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Gagal memuat data ruangan.',
    ], JSON_UNESCAPED_UNICODE);
}
