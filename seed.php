<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$pdo = getDatabase();
resetAndBootstrapDatabase($pdo);

$rooms = (int) $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
$indicators = (int) $pdo->query('SELECT COUNT(*) FROM indicators')->fetchColumn();
$distinctInd = (int) $pdo->query('SELECT COUNT(DISTINCT code) FROM indicators')->fetchColumn();
$rules = (int) $pdo->query('SELECT COUNT(*) FROM rules')->fetchColumn();

echo "Database SQLite v2 siap digunakan (" . MBG_DB_PATH . ")\n";
echo "  Ruangan   : {$rooms}\n";
echo "  Indikator : {$indicators} ({$distinctInd} indikator standar per ruangan)\n";
echo "  Aturan FC : {$rules}\n";
