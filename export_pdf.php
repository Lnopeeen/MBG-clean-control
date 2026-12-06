<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
startAppSession();
requireLogin();

$rawStartDate = isset($_GET['start_date']) && is_string($_GET['start_date']) ? $_GET['start_date'] : null;
$rawEndDate = isset($_GET['end_date']) && is_string($_GET['end_date']) ? $_GET['end_date'] : null;
try {
    [$startDate, $endDate] = normalizeReportDateRange($rawStartDate, $rawEndDate);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo $e->getMessage();
    exit;
}

$reports = loadReports(null, $startDate, $endDate);
$rangeLabel = $startDate === null && $endDate === null
    ? 'Semua tanggal'
    : ($startDate ?? 'Awal') . ' s.d. ' . ($endDate ?? 'Sekarang');

$autoloadPath = __DIR__ . '/vendor/autoload.php';
if (is_file($autoloadPath)) {
    require_once $autoloadPath;
}

if (class_exists(\Dompdf\Dompdf::class)) {
    $escape = static fn(mixed $value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    $rows = '';
    foreach ($reports as $report) {
        $rows .= '<tr>'
            . '<td>' . $escape($report['report_date']) . '</td>'
            . '<td>' . $escape($report['room_name']) . '</td>'
            . '<td>' . $escape($report['user_name']) . '</td>'
            . '<td>' . $escape($report['status_akhir']) . '</td>'
            . '<td>' . $escape($report['problem']) . '</td>'
            . '<td>' . number_format((float) $report['confidence'], 1, ',', '.') . '%</td>'
            . '<td>' . $escape(formatRupiah((int) $report['kerugian_rp'])) . '</td>'
            . '<td>' . nl2br($escape($report['solusi'])) . '</td>'
            . '</tr>';
    }
    if ($rows === '') {
        $rows = '<tr><td colspan="8">Tidak ada laporan pada rentang tanggal ini.</td></tr>';
    }
    $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>'
        . 'body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#172033}'
        . 'h1{font-size:18px;margin:0 0 6px}.meta{margin-bottom:14px;color:#475569}'
        . 'table{width:100%;border-collapse:collapse}th,td{border:1px solid #cbd5e1;padding:5px;text-align:left;vertical-align:top}'
        . 'th{background:#e2e8f0}tr{page-break-inside:avoid}'
        . '</style></head><body><h1>Laporan MBG Clean Control</h1><div class="meta">Rentang tanggal: '
        . $escape($rangeLabel) . ' · Dibuat: ' . $escape(date('d-m-Y H:i')) . '</div>'
        . '<table><thead><tr><th>Tanggal</th><th>Ruangan</th><th>Dibuat oleh</th><th>Status</th>'
        . '<th>Masalah</th><th>Confidence</th><th>Kerugian/hari</th><th>Solusi</th></tr></thead><tbody>'
        . $rows . '</tbody></table></body></html>';

    $dompdf = new \Dompdf\Dompdf();
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();
    $pdf = $dompdf->output();
} else {
    $lines = [
        'Laporan MBG Clean Control',
        'Rentang tanggal: ' . $rangeLabel,
        'Dibuat: ' . date('d-m-Y H:i'),
        str_repeat('-', 88),
    ];
    if ($reports === []) {
        $lines[] = 'Tidak ada laporan pada rentang tanggal ini.';
    }
    foreach ($reports as $report) {
        appendWrappedPdfText($lines, '', '#' . (int) $report['id'] . ' | ' . $report['report_date'] . ' | ' . $report['room_name']);
        appendWrappedPdfText(
            $lines,
            '',
            'Dibuat oleh: ' . $report['user_name'] . ' | Status: ' . $report['status_akhir']
                . ' | Confidence: ' . number_format((float) $report['confidence'], 1) . '%'
        );
        appendWrappedPdfText($lines, 'Masalah: ', (string) $report['problem']);
        appendWrappedPdfText($lines, 'Kerugian per hari: ', formatRupiah((int) $report['kerugian_rp']));
        appendWrappedPdfText($lines, 'Solusi: ', (string) $report['solusi']);
        if (trim((string) $report['notes']) !== '') {
            appendWrappedPdfText($lines, 'Catatan: ', (string) $report['notes']);
        }
        $lines[] = str_repeat('-', 88);
    }

    $pages = array_chunk($lines, 55);
    $pdf = createNativeTextPdf($pages);
}

$filename = 'laporan-mbg-' . date('Ymd') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;

function appendWrappedPdfText(array &$lines, string $prefix, string $text): void
{
    $paragraphs = preg_split('/\R/u', trim($text)) ?: [];
    foreach ($paragraphs as $index => $paragraph) {
        $linePrefix = $index === 0 ? $prefix : '  ';
        foreach (explode("\n", wordwrap($linePrefix . $paragraph, 92, "\n", true)) as $line) {
            $lines[] = $line;
        }
    }
}

function createNativeTextPdf(array $pages): string
{
    $pageCount = max(1, count($pages));
    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
    $pageReferences = [];

    foreach ($pages as $index => $lines) {
        $pageObjectId = 4 + ($index * 2);
        $contentObjectId = $pageObjectId + 1;
        $pageReferences[] = $pageObjectId . ' 0 R';
        $content = "BT\n/F1 9 Tf\n40 805 Td\n13 TL\n";
        foreach ($lines as $line) {
            $content .= '(' . pdfEscapeText((string) $line) . ") Tj\nT*\n";
        }
        $content .= "ET\nBT\n/F1 8 Tf\n500 24 Td\n(Page " . ($index + 1) . ' of ' . $pageCount . ") Tj\nET";
        $objects[$pageObjectId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
            . '/Resources << /Font << /F1 3 0 R >> >> /Contents ' . $contentObjectId . ' 0 R >>';
        $objects[$contentObjectId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
    }

    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageReferences) . '] /Count ' . $pageCount . ' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $objectCount = max(array_keys($objects)) + 1;
    $pdf .= "xref\n0 " . $objectCount . "\n0000000000 65535 f \n";
    for ($id = 1; $id < $objectCount; $id++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
    }
    $pdf .= 'trailer << /Size ' . $objectCount . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
    return $pdf;
}

function pdfEscapeText(string $text): string
{
    $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;
    if (is_string($ascii)) {
        $text = $ascii;
    } else {
        $text = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
    }
    return str_replace(["\\", "(", ")", "\r", "\n"], ["\\\\", "\\(", "\\)", ' ', ' '], $text);
}
