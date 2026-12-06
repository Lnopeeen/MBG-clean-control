<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/db.php';

try {
    $currentUser = getCurrentUser();
    if ($currentUser === null) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Silakan login terlebih dahulu.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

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
        $reportScope = $currentUser['role'] === 'admin' ? '' : ' AND r.user_id = :user_id';
        [$startDate, $endDate] = normalizeReportDateRange(
            isset($_GET['start_date']) && is_string($_GET['start_date']) ? $_GET['start_date'] : null,
            isset($_GET['end_date']) && is_string($_GET['end_date']) ? $_GET['end_date'] : null
        );
        $conditions = ['r.room_id = :room_id'];
        $params = ['room_id' => (int) $room['id']];
        if ($currentUser['role'] !== 'admin') {
            $conditions[] = 'r.user_id = :user_id';
            $params['user_id'] = (int) $currentUser['id'];
        }
        if ($startDate !== null) {
            $conditions[] = 'r.report_date >= :start_date';
            $params['start_date'] = $startDate . ' 00:00:00';
        }
        if ($endDate !== null) {
            $conditions[] = 'r.report_date <= :end_date';
            $params['end_date'] = $endDate . ' 23:59:59';
        }
        $where = 'WHERE ' . implode(' AND ', $conditions);
        $stmt = $pdo->prepare('
            SELECT r.id, r.report_date, r.status, r.status_akhir, r.problem, r.confidence, r.kerugian_rp,
                   r.solusi, r.notes, r.severity, u.name AS user_name,
                   GROUP_CONCAT(i.name || \' (bobot \' || rd.weight || \')\', \'; \') AS indicator_summary,
                   COUNT(rd.id) AS active_indicator_count
            FROM reports r
            JOIN users u ON u.id = r.user_id
            LEFT JOIN report_details rd ON rd.report_id = r.id
            LEFT JOIN indicators i ON i.id = rd.indicator_id
            ' . $where . '
            GROUP BY r.id
            ORDER BY r.id DESC
            LIMIT 50
        ');
        $stmt->execute($params);
        $reports = $stmt->fetchAll();

        $summaryStmt = $pdo->prepare("
            SELECT COUNT(*) AS total,
                   COALESCE(SUM(r.kerugian_rp), 0) AS total_kerugian,
                   COALESCE(AVG(r.confidence), 0) AS avg_confidence,
                   SUM(CASE WHEN r.status_akhir = 'Kritis' THEN 1 ELSE 0 END) AS kritis,
                   SUM(CASE WHEN r.status_akhir = 'Bahaya' THEN 1 ELSE 0 END) AS bahaya,
                   SUM(CASE WHEN r.status_akhir = 'Waspada' THEN 1 ELSE 0 END) AS waspada,
                   SUM(CASE WHEN r.status_akhir = 'Aman' THEN 1 ELSE 0 END) AS aman
            FROM reports r
            {$where}
        ");
        $summaryStmt->execute($params);
        $summary = $summaryStmt->fetch();

        $confidenceBuckets = [
            '0-30% (Belum jelas)' => 0,
            '31-60% (Rendah)' => 0,
            '61-79% (Sedang)' => 0,
            '80-100% (Tinggi)' => 0,
        ];
        $confidenceStmt = $pdo->prepare("SELECT r.confidence FROM reports r {$where}");
        $confidenceStmt->execute($params);
        foreach ($confidenceStmt->fetchAll() as $confidenceRow) {
            $confidence = (float) $confidenceRow['confidence'];
            if ($confidence <= 30) {
                $confidenceBuckets['0-30% (Belum jelas)']++;
            } elseif ($confidence <= 60) {
                $confidenceBuckets['31-60% (Rendah)']++;
            } elseif ($confidence <= 79) {
                $confidenceBuckets['61-79% (Sedang)']++;
            } else {
                $confidenceBuckets['80-100% (Tinggi)']++;
            }
        }

        $latestStmt = $pdo->prepare('
            SELECT r.status_akhir, r.kerugian_rp
            FROM reports r
            WHERE r.room_id = :room_id
            ' . $reportScope . '
            ORDER BY r.id DESC
            LIMIT 1
        ');
        $latestParams = ['room_id' => (int) $room['id']];
        if ($currentUser['role'] !== 'admin') {
            $latestParams['user_id'] = (int) $currentUser['id'];
        }
        $latestStmt->execute($latestParams);
        $latestReport = $latestStmt->fetch() ?: ['status_akhir' => 'Aman', 'kerugian_rp' => 0];

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM reports r WHERE r.room_id = :room_id' . $reportScope);
        $countStmt->execute($latestParams);

        echo json_encode([
            'success' => true,
            'room' => $room,
            'indicators' => getIndicatorsByRoomId((int) $room['id']),
            'reports' => $reports,
            'stats' => [
                'total' => (int) ($summary['total'] ?? 0),
                'total_kerugian' => (int) ($summary['total_kerugian'] ?? 0),
                'avg_confidence' => round((float) ($summary['avg_confidence'] ?? 0), 1),
                'status_counts' => [
                    'Kritis' => (int) ($summary['kritis'] ?? 0),
                    'Bahaya' => (int) ($summary['bahaya'] ?? 0),
                    'Waspada' => (int) ($summary['waspada'] ?? 0),
                    'Aman' => (int) ($summary['aman'] ?? 0),
                ],
                'confidence_buckets' => $confidenceBuckets,
            ],
            'room_status' => [
                'latest_status' => (string) $latestReport['status_akhir'],
                'latest_kerugian_rp' => (int) $latestReport['kerugian_rp'],
                'report_count' => (int) $countStmt->fetchColumn(),
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'success' => true,
        'rooms' => getAllRoomsWithStatus($currentUser['role'] === 'admin' ? null : (int) $currentUser['id']),
    ], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Gagal memuat data ruangan.',
    ], JSON_UNESCAPED_UNICODE);
}
