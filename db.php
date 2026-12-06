<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

const MBG_DB_PATH = __DIR__ . '/database/mbg_sanitasi.db';
const MBG_SCHEMA_PATH = __DIR__ . '/database/schema.sql';

function getDatabase(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dir = dirname(MBG_DB_PATH);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $needsBootstrap = !is_file(MBG_DB_PATH) || filesize(MBG_DB_PATH) === 0;

    $pdo = new PDO('sqlite:' . MBG_DB_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');

    if ($needsBootstrap || !isV2SchemaReady($pdo)) {
        resetAndBootstrapDatabase($pdo);
    }

    migrateAuthSchema($pdo);
    migrateReportWorkflowStatus($pdo);
    migrateParkingRoomPosition($pdo);

    return $pdo;
}

function migrateAuthSchema(PDO $pdo): void
{
    if (!tableHasColumn($pdo, 'users', 'username')) {
        $pdo->exec('ALTER TABLE users ADD COLUMN username TEXT');
    }
    if (!tableHasColumn($pdo, 'users', 'password_hash')) {
        $pdo->exec('ALTER TABLE users ADD COLUMN password_hash TEXT');
    }

    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_users_username ON users(username) WHERE username IS NOT NULL AND username <> ''");
}

function migrateReportWorkflowStatus(PDO $pdo): void
{
    if (!tableHasColumn($pdo, 'reports', 'status')) {
        $pdo->exec("ALTER TABLE reports ADD COLUMN status TEXT DEFAULT 'Pending'");
    }
}

function migrateParkingRoomPosition(PDO $pdo): void
{
    $stmt = $pdo->prepare("
        UPDATE rooms
        SET x = 265, y = 835
        WHERE code = 'ALP' AND x = 450 AND y = 900
    ");
    $stmt->execute();
}

function tableHasColumn(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->query("PRAGMA table_info({$table})");
    foreach ($stmt->fetchAll() as $col) {
        if (strtolower((string) $col['name']) === strtolower($column)) {
            return true;
        }
    }
    return false;
}

function isV2SchemaReady(PDO $pdo): bool
{
    $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'rules'");
    $stmt->execute();
    if (!$stmt->fetchColumn()) {
        return false;
    }
    if (
        !tableHasColumn($pdo, 'rules', 'kerugian_rp')
        || !tableHasColumn($pdo, 'reports', 'confidence')
        || !tableHasColumn($pdo, 'report_details', 'weight')
        || !tableHasColumn($pdo, 'indicators', 'description')
        || !tableHasColumn($pdo, 'indicators', 'category')
    ) {
        return false;
    }

    // Ensure room-specific logical indicator wording is up to date (e.g. ALP uses aspal/paving, not lantai)
    $check = $pdo->query("
        SELECT i.name
        FROM indicators i
        JOIN rooms r ON r.id = i.room_id
        WHERE r.code = 'ALP' AND i.code = 'LANTAI_GENDAHAN_K3'
        LIMIT 1
    ")->fetchColumn();
    return is_string($check) && str_contains(strtolower($check), 'aspal/paving');
}

function resetAndBootstrapDatabase(PDO $pdo): void
{
    $pdo->exec('PRAGMA foreign_keys = OFF;');
    foreach (['report_details', 'reports', 'rules', 'indicators', 'rooms', 'users'] as $tbl) {
        $pdo->exec("DROP TABLE IF EXISTS {$tbl};");
    }
    $pdo->exec('PRAGMA foreign_keys = ON;');
    bootstrapDatabase($pdo);
}

function bootstrapDatabase(PDO $pdo): void
{
    if (!is_file(MBG_SCHEMA_PATH)) {
        throw new RuntimeException('Schema SQL file not found: ' . MBG_SCHEMA_PATH);
    }
    $sql = (string) file_get_contents(MBG_SCHEMA_PATH);
    $pdo->exec($sql);
}

function startAppSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $localSessionDir = __DIR__ . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($localSessionDir)) {
        @mkdir($localSessionDir, 0777, true);
    }
    if (is_dir($localSessionDir)) {
        session_save_path($localSessionDir);
    }

    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function getCurrentUser(): ?array
{
    startAppSession();
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    $stmt = getDatabase()->prepare('SELECT id, name, username, role FROM users WHERE id = :id');
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function requireLogin(string $loginPath = 'login.php'): array
{
    $user = getCurrentUser();
    if ($user === null) {
        header('Location: ' . $loginPath);
        exit;
    }
    return $user;
}

function requireAdmin(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        echo 'Akses ditolak. Halaman ini hanya untuk admin.';
        exit;
    }
    return $user;
}

function isAdminSetupComplete(): bool
{
    $stmt = getDatabase()->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'admin'
          AND username IS NOT NULL
          AND username <> ''
          AND password_hash IS NOT NULL
          AND password_hash <> ''
    ");
    return (int) $stmt->fetchColumn() > 0;
}

function ensureCsrfToken(): string
{
    startAppSession();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    startAppSession();
    $expected = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && $expected !== '' && hash_equals($expected, $token);
}

function formatRupiah(int|float $amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function getAllRoomsWithStatus(?int $userId = null): array
{
    $pdo = getDatabase();
    $reportScope = $userId === null ? '' : ' AND r.user_id = :user_id';
    $sql = "
        SELECT
            rm.id,
            rm.name,
            rm.code,
            rm.x,
            rm.y,
            rm.width,
            rm.height,
            rm.function_desc,
            rm.connections,
            COALESCE(
                (SELECT r.status_akhir FROM reports r WHERE r.room_id = rm.id{$reportScope} ORDER BY r.id DESC LIMIT 1),
                'Aman'
            ) AS latest_status,
            (SELECT r.problem FROM reports r WHERE r.room_id = rm.id{$reportScope} ORDER BY r.id DESC LIMIT 1) AS latest_problem,
            (SELECT r.confidence FROM reports r WHERE r.room_id = rm.id{$reportScope} ORDER BY r.id DESC LIMIT 1) AS latest_confidence,
            (SELECT r.kerugian_rp FROM reports r WHERE r.room_id = rm.id{$reportScope} ORDER BY r.id DESC LIMIT 1) AS latest_kerugian_rp,
            (SELECT r.report_date FROM reports r WHERE r.room_id = rm.id{$reportScope} ORDER BY r.id DESC LIMIT 1) AS last_report_date,
            (SELECT COUNT(*) FROM reports r WHERE r.room_id = rm.id{$reportScope}) AS report_count,
            (SELECT COUNT(*) FROM indicators i WHERE i.room_id = rm.id) AS indicator_count
        FROM rooms rm
        ORDER BY rm.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    if ($userId !== null) {
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll();
}

function getRoomByIdOrCode(?int $id = null, ?string $code = null, ?string $name = null): ?array
{
    $pdo = getDatabase();
    if ($id !== null && $id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $room = $stmt->fetch();
        return $room ?: null;
    }
    if ($code !== null && trim($code) !== '') {
        $stmt = $pdo->prepare('SELECT * FROM rooms WHERE UPPER(code) = UPPER(:code)');
        $stmt->execute(['code' => trim($code)]);
        $room = $stmt->fetch();
        return $room ?: null;
    }
    if ($name !== null && trim($name) !== '') {
        $stmt = $pdo->prepare('SELECT * FROM rooms WHERE LOWER(name) = LOWER(:name)');
        $stmt->execute(['name' => trim($name)]);
        $room = $stmt->fetch();
        return $room ?: null;
    }
    return null;
}

function getIndicatorsByRoomId(int $roomId): array
{
    $pdo = getDatabase();
    $stmt = $pdo->prepare('SELECT id, room_id, code, name, description, category, points FROM indicators WHERE room_id = :room_id ORDER BY id ASC');
    $stmt->execute(['room_id' => $roomId]);
    return $stmt->fetchAll();
}

function getDistinctIndicatorCodes(): array
{
    $pdo = getDatabase();
    $stmt = $pdo->query('SELECT code, MIN(name) AS sample_name FROM indicators GROUP BY code ORDER BY MIN(id) ASC');
    return $stmt->fetchAll();
}

function normalizeReportDateRange(?string $startDate, ?string $endDate): array
{
    $startDate = $startDate !== null && $startDate !== '' ? $startDate : null;
    $endDate = $endDate !== null && $endDate !== '' ? $endDate : null;

    foreach (['Tanggal mulai' => $startDate, 'Tanggal akhir' => $endDate] as $label => $date) {
        if ($date === null) {
            continue;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException($label . ' tidak valid.');
        }
    }

    if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
        throw new InvalidArgumentException('Tanggal mulai tidak boleh melewati tanggal akhir.');
    }

    return [$startDate, $endDate];
}

function reportFilter(string $alias, ?array $user, ?string $startDate, ?string $endDate): array
{
    $conditions = [];
    $params = [];
    if ($user !== null && $user['role'] !== 'admin') {
        $conditions[] = "{$alias}.user_id = :user_id";
        $params['user_id'] = (int) $user['id'];
    }
    if ($startDate !== null) {
        $conditions[] = "{$alias}.report_date >= :start_date";
        $params['start_date'] = $startDate . ' 00:00:00';
    }
    if ($endDate !== null) {
        $conditions[] = "{$alias}.report_date <= :end_date";
        $params['end_date'] = $endDate . ' 23:59:59';
    }

    return [
        'where' => $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions),
        'params' => $params,
    ];
}

function loadReports(?int $limit = 50, ?string $startDate = null, ?string $endDate = null): array
{
    $pdo = getDatabase();
    $user = getCurrentUser();
    [$startDate, $endDate] = normalizeReportDateRange($startDate, $endDate);
    $filters = reportFilter('r', $user, $startDate, $endDate);
    $limitSql = $limit === null ? '' : ' LIMIT :limit';
    $stmt = $pdo->prepare("
        SELECT
            r.id,
            r.user_id,
            u.name AS user_name,
            r.room_id,
            r.report_date,
            r.status,
            r.status_akhir,
            r.problem,
            r.confidence,
            r.kerugian_rp,
            r.solusi,
            r.notes,
            r.severity,
            r.matched_detail,
            rm.name AS room_name,
            rm.code AS room_code,
            GROUP_CONCAT(i.name || ' (bobot ' || rd.weight || ')', '; ') AS indicator_summary,
            COUNT(rd.id) AS active_indicator_count
        FROM reports r
        JOIN rooms rm ON rm.id = r.room_id
        JOIN users u ON u.id = r.user_id
        LEFT JOIN report_details rd ON rd.report_id = r.id
        LEFT JOIN indicators i ON i.id = rd.indicator_id
        {$filters['where']}
        GROUP BY r.id
        ORDER BY r.id DESC
        {$limitSql}
    ");
    foreach ($filters['params'] as $name => $value) {
        $stmt->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    if ($limit !== null) {
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll();
}

function getReportStats(?string $startDate = null, ?string $endDate = null): array
{
    $pdo = getDatabase();
    $user = getCurrentUser();
    [$startDate, $endDate] = normalizeReportDateRange($startDate, $endDate);
    $filters = reportFilter('r', $user, $startDate, $endDate);
    $bindFilters = static function (PDOStatement $stmt) use ($filters): void {
        foreach ($filters['params'] as $name => $value) {
            $stmt->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    };

    $summaryStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(kerugian_rp), 0) AS total_kerugian,
            COALESCE(AVG(confidence), 0) AS avg_confidence
        FROM reports r
        {$filters['where']}
    ");
    $bindFilters($summaryStmt);
    $summaryStmt->execute();
    $summary = $summaryStmt->fetch();

    $statusCounts = ['Kritis' => 0, 'Bahaya' => 0, 'Waspada' => 0, 'Aman' => 0];
    $statusStmt = $pdo->prepare("SELECT r.status_akhir, COUNT(*) AS cnt FROM reports r{$filters['where']} GROUP BY r.status_akhir");
    $bindFilters($statusStmt);
    $statusStmt->execute();
    foreach ($statusStmt->fetchAll() as $row) {
        $key = (string) $row['status_akhir'];
        if (!isset($statusCounts[$key])) {
            $statusCounts[$key] = 0;
        }
        $statusCounts[$key] = (int) $row['cnt'];
    }

    $roomKerugian = [];
    $roomCounts = [];
    $roomStmt = $pdo->prepare("
        SELECT rm.name AS room_name, COUNT(r.id) AS cnt, COALESCE(SUM(r.kerugian_rp), 0) AS total_loss
        FROM reports r
        JOIN rooms rm ON rm.id = r.room_id
        {$filters['where']}
        GROUP BY rm.id, rm.name
        ORDER BY total_loss DESC, cnt DESC, rm.name ASC
    ");
    $bindFilters($roomStmt);
    $roomStmt->execute();
    foreach ($roomStmt->fetchAll() as $row) {
        $name = (string) $row['room_name'];
        $roomCounts[$name] = (int) $row['cnt'];
        $roomKerugian[$name] = (int) $row['total_loss'];
    }

    $confidenceBuckets = [
        '0-30% (Belum jelas)' => 0,
        '31-60% (Rendah)' => 0,
        '61-79% (Sedang)' => 0,
        '80-100% (Tinggi)' => 0,
    ];
    $confStmt = $pdo->prepare("SELECT r.confidence FROM reports r{$filters['where']}");
    $bindFilters($confStmt);
    $confStmt->execute();
    foreach ($confStmt->fetchAll() as $row) {
        $c = (float) $row['confidence'];
        if ($c <= 30) {
            $confidenceBuckets['0-30% (Belum jelas)']++;
        } elseif ($c <= 60) {
            $confidenceBuckets['31-60% (Rendah)']++;
        } elseif ($c <= 79) {
            $confidenceBuckets['61-79% (Sedang)']++;
        } else {
            $confidenceBuckets['80-100% (Tinggi)']++;
        }
    }

    return [
        'total' => (int) ($summary['total'] ?? 0),
        'total_kerugian' => (int) ($summary['total_kerugian'] ?? 0),
        'avg_confidence' => round((float) ($summary['avg_confidence'] ?? 0), 1),
        'status_counts' => $statusCounts,
        'room_counts' => $roomCounts,
        'room_kerugian' => $roomKerugian,
        'confidence_buckets' => $confidenceBuckets,
    ];
}

function saveReportTransaction(
    int $roomId,
    array $activeItems,
    array $evaluation,
    int $userId,
    string $notes = ''
): array {
    $pdo = getDatabase();
    $reportDate = date('Y-m-d H:i:s');

    $problemsText = implode('; ', $evaluation['problems'] ?? ['Tidak ada masalah']);
    $solusiText = implode("\n", $evaluation['solusi'] ?? []);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO reports (
                user_id, room_id, report_date, status_akhir, problem,
                confidence, kerugian_rp, solusi, notes, severity, matched_detail
            ) VALUES (
                :user_id, :room_id, :report_date, :status_akhir, :problem,
                :confidence, :kerugian_rp, :solusi, :notes, :severity, :matched_detail
            )
        ");
        $stmt->execute([
            'user_id' => $userId,
            'room_id' => $roomId,
            'report_date' => $reportDate,
            'status_akhir' => (string) ($evaluation['status'] ?? 'Aman'),
            'problem' => $problemsText,
            'confidence' => (float) ($evaluation['confidence_pct'] ?? 100),
            'kerugian_rp' => (int) ($evaluation['kerugian_rp'] ?? 0),
            'solusi' => $solusiText,
            'notes' => trim($notes),
            'severity' => (int) ($evaluation['severity'] ?? 1),
            'matched_detail' => (string) ($evaluation['detail'] ?? ''),
        ]);
        $reportId = (int) $pdo->lastInsertId();

        if (!empty($activeItems)) {
            $findIndicator = $pdo->prepare('SELECT id FROM indicators WHERE room_id = :room_id AND UPPER(code) = UPPER(:code) LIMIT 1');
            $insertDetail = $pdo->prepare("INSERT INTO report_details (report_id, indicator_id, status, weight) VALUES (:report_id, :indicator_id, 'ya', :weight)");

            $seenIds = [];
            foreach ($activeItems as $item) {
                $code = strtoupper(trim((string) ($item['indicator_code'] ?? $item['code'] ?? '')));
                $weight = max(1, min(3, (int) ($item['weight'] ?? 1)));
                if ($code === '') {
                    continue;
                }
                $findIndicator->execute(['room_id' => $roomId, 'code' => $code]);
                $indicatorId = $findIndicator->fetchColumn();
                if ($indicatorId && !isset($seenIds[(int) $indicatorId])) {
                    $seenIds[(int) $indicatorId] = true;
                    $insertDetail->execute([
                        'report_id' => $reportId,
                        'indicator_id' => (int) $indicatorId,
                        'weight' => $weight,
                    ]);
                }
            }
        }

        $pdo->commit();
        return [
            'report_id' => $reportId,
            'report_date' => $reportDate,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function deleteReportById(int $reportId): bool
{
    $pdo = getDatabase();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('DELETE FROM reports WHERE id = :id');
        $stmt->execute(['id' => $reportId]);
        $deleted = $stmt->rowCount() > 0;
        $pdo->commit();
        return $deleted;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function getAllRules(): array
{
    $pdo = getDatabase();
    return $pdo->query('
        SELECT id, indicator_code, indicator_value, conclusion, status_level, severity, kerugian_rp, solusi
        FROM rules
        ORDER BY severity DESC, kerugian_rp DESC, id ASC
    ')->fetchAll();
}

function deleteRuleById(int $ruleId): bool
{
    $pdo = getDatabase();
    $stmt = $pdo->prepare('DELETE FROM rules WHERE id = :id');
    $stmt->execute(['id' => $ruleId]);
    return $stmt->rowCount() > 0;
}
