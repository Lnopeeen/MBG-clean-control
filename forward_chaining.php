<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Map confidence percentage (0-100%) to level and action (PRD v2 Section 10.4).
 */
function confidenceMeta(float $pct): array
{
    if ($pct >= 80.0) {
        return ['level' => 'Berpotensi tinggi', 'action' => 'Segera lakukan solusi'];
    }
    if ($pct >= 61.0) {
        return ['level' => 'Berpotensi sedang', 'action' => 'Waspada + siapkan solusi'];
    }
    if ($pct >= 31.0) {
        return ['level' => 'Berpotensi rendah', 'action' => 'Monitor + cek detail'];
    }
    return ['level' => 'Belum jelas', 'action' => 'Lanjut cek ulang'];
}

/**
 * Map numeric severity (1-10) to 4-tier sanitation status.
 */
function statusFromSeverity(int $severity): string
{
    if ($severity >= 8) {
        return 'Kritis';
    }
    if ($severity >= 5) {
        return 'Bahaya';
    }
    if ($severity >= 2) {
        return 'Waspada';
    }
    return 'Aman';
}

/**
 * Normalize raw input items into Working Memory facts:
 * [{ indicator_code: string, weight: int(1..3) }, ...]
 */
function normalizeWorkingMemory(array $inputItems): array
{
    $facts = [];

    foreach ($inputItems as $item) {
        if (is_string($item)) {
            $code = strtoupper(trim($item));
            if ($code !== '') {
                $facts[$code] = [
                    'indicator_code' => $code,
                    'status' => 'ya',
                    'weight' => 1,
                ];
            }
            continue;
        }

        if (!is_array($item)) {
            continue;
        }

        $code = strtoupper(trim((string) ($item['indicator_code'] ?? $item['code'] ?? '')));
        if ($code === '') {
            continue;
        }

        // Accept status='ya' / true / 1, or omitted status (assumed active)
        if (array_key_exists('status', $item)) {
            $rawStatus = $item['status'];
            $isActive = $rawStatus === true
                || $rawStatus === 1
                || $rawStatus === '1'
                || in_array(strtolower(trim((string) $rawStatus)), ['ya', 'yes', 'true', 'aktif'], true);
            if (!$isActive) {
                continue;
            }
        }

        $weight = (int) ($item['weight'] ?? $item['bobot'] ?? 1);
        $weight = max(1, min(3, $weight));

        if (!isset($facts[$code]) || $weight > $facts[$code]['weight']) {
            $facts[$code] = [
                'indicator_code' => $code,
                'status' => 'ya',
                'weight' => $weight,
            ];
        }
    }

    return array_values($facts);
}

/**
 * Forward Chaining Expert System Engine (PRD v2).
 *
 * Accepts array of { indicator_code, status ('ya'|'tidak'), weight (1|2|3) } or string codes.
 * Outputs problems, status, confidence_pct, confidence_level, kerugian_rp (per hari/minggu/bulan),
 * solusi, matched_rules, detail, and inference_ms.
 */
function cek_aturan(array $gejalaInput, ?PDO $pdo = null): array
{
    $start = microtime(true);
    $facts = normalizeWorkingMemory($gejalaInput);

    // T1: All indicators = "tidak" (no active problems)
    if ($facts === []) {
        return [
            'status' => 'Aman',
            'problems' => ['Tidak ada masalah'],
            'confidence_pct' => 100.0,
            'confidence_level' => 'Kondisi Aman',
            'confidence_action' => 'Pertahankan standar kebersihan',
            'kerugian_rp' => 0,
            'kerugian_minggu_rp' => 0,
            'kerugian_bulan_rp' => 0,
            'solusi' => ['Pembersihan rutin dan pemantauan berkala.'],
            'severity' => 1,
            'matched_rules' => [],
            'active_count' => 0,
            'detail' => 'Seluruh indikator dinyatakan normal (tidak ada masalah terdeteksi).',
            'inference_ms' => round((microtime(true) - $start) * 1000, 3),
        ];
    }

    $db = $pdo ?? getDatabase();
    $rules = $db->query('
        SELECT id, indicator_code, indicator_value, conclusion, status_level, severity, kerugian_rp, solusi
        FROM rules
        ORDER BY severity DESC, indicator_value DESC, id ASC
    ')->fetchAll();

    // Index rules by indicator_code
    $rulesByCode = [];
    foreach ($rules as $rule) {
        $code = strtoupper(trim((string) $rule['indicator_code']));
        if ($code === '') {
            continue;
        }
        $rulesByCode[$code][] = $rule;
    }

    // Weight multipliers aligned with PRD v2 Section 10.5 (1=rendah, 2=sedang, 3=tinggi)
    $weightMultiplier = [1 => 1.0, 2 => 1.5, 3 => 2.5];
    $fallbackLossByWeight = [1 => 500000, 2 => 1500000, 3 => 5000000];

    $matchedRules = [];
    $totalKerugian = 0;
    $weightSum = 0;

    foreach ($facts as $fact) {
        $code = $fact['indicator_code'];
        $weight = $fact['weight'];
        $weightSum += $weight;

        $candidates = $rulesByCode[$code] ?? [];
        $bestForFact = null;

        foreach ($candidates as $rule) {
            $reqVal = max(1, (int) $rule['indicator_value']);
            if ($weight >= $reqVal) {
                $bestForFact = $rule;
                break; // Already sorted by severity DESC, indicator_value DESC
            }
        }

        if ($bestForFact !== null) {
            $baseLoss = (int) $bestForFact['kerugian_rp'];
            $effectiveLoss = (int) round($baseLoss * $weightMultiplier[$weight]);
            $effectiveSeverity = min(10, (int) $bestForFact['severity'] + ($weight - 1));
            $totalKerugian += $effectiveLoss;

            $matchedRules[] = [
                'id' => (int) $bestForFact['id'],
                'indicator_code' => $code,
                'weight' => $weight,
                'conclusion' => (string) $bestForFact['conclusion'],
                'status_level' => (string) $bestForFact['status_level'],
                'severity' => $effectiveSeverity,
                'kerugian_rp' => $effectiveLoss,
                'solusi' => (string) $bestForFact['solusi'],
            ];
        }
    }

    // Fallback when no rule in DB matches the reported facts
    if ($matchedRules === []) {
        $activeCount = count($facts);
        if ($activeCount >= 2) {
            $fallbackLoss = 0;
            foreach ($facts as $f) {
                $fallbackLoss += $fallbackLossByWeight[$f['weight']];
            }
            $conf = 60.0;
            $meta = confidenceMeta($conf);
            return [
                'status' => 'Waspada',
                'problems' => ['Waspada'],
                'confidence_pct' => $conf,
                'confidence_level' => $meta['level'],
                'confidence_action' => $meta['action'],
                'kerugian_rp' => $fallbackLoss,
                'kerugian_minggu_rp' => $fallbackLoss * 7,
                'kerugian_bulan_rp' => $fallbackLoss * 30,
                'solusi' => ['Cek lebih lanjut pada indikator yang dilaporkan dan lakukan pembersihan area.'],
                'severity' => 4,
                'matched_rules' => [],
                'active_count' => $activeCount,
                'detail' => "Fallback: {$activeCount} indikator aktif tanpa aturan spesifik di database.",
                'inference_ms' => round((microtime(true) - $start) * 1000, 3),
            ];
        }

        $singleWeight = $facts[0]['weight'];
        $status = $singleWeight >= 2 ? 'Waspada' : 'Aman';
        $conf = $singleWeight >= 2 ? 55.0 : 45.0;
        $meta = confidenceMeta($conf);
        return [
            'status' => $status,
            'problems' => [$status],
            'confidence_pct' => $conf,
            'confidence_level' => $meta['level'],
            'confidence_action' => $meta['action'],
            'kerugian_rp' => $singleWeight >= 2 ? $fallbackLossByWeight[$singleWeight] : 0,
            'kerugian_minggu_rp' => ($singleWeight >= 2 ? $fallbackLossByWeight[$singleWeight] : 0) * 7,
            'kerugian_bulan_rp' => ($singleWeight >= 2 ? $fallbackLossByWeight[$singleWeight] : 0) * 30,
            'solusi' => ['Butuh cek lebih lanjut dan pembersihan rutin.'],
            'severity' => $singleWeight >= 2 ? 3 : 1,
            'matched_rules' => [],
            'active_count' => 1,
            'detail' => 'Fallback: 1 indikator ringan terdeteksi (' . $facts[0]['indicator_code'] . ').',
            'inference_ms' => round((microtime(true) - $start) * 1000, 3),
        ];
    }

    // Rank matched rules by severity DESC, kerugian DESC
    usort($matchedRules, static function (array $a, array $b): int {
        return ($b['severity'] <=> $a['severity']) ?: ($b['kerugian_rp'] <=> $a['kerugian_rp']);
    });

    $highestSeverity = $matchedRules[0]['severity'];
    $avgWeight = $weightSum / count($facts);
    $coverage = count($matchedRules) / count($facts);

    // Confidence score (0-100%): combines rule coverage, highest severity, weight, and multi-rule evidence
    $severityFactor = min(1.0, ($highestSeverity + ($avgWeight - 1.0) * 1.2) / 10.0);
    $evidenceBoost = min(12.0, count($matchedRules) * 3.0);
    $confidencePct = round(min(98.0, max(35.0, ($coverage * 42.0) + ($severityFactor * 44.0) + $evidenceBoost)), 1);

    $meta = confidenceMeta($confidencePct);
    $overallStatus = statusFromSeverity($highestSeverity);

    $problems = [];
    $solutions = [];
    $detailParts = [];
    foreach ($matchedRules as $mr) {
        if (!in_array($mr['conclusion'], $problems, true)) {
            $problems[] = $mr['conclusion'];
        }
        if (!in_array($mr['solusi'], $solutions, true)) {
            $solutions[] = $mr['solusi'];
        }
        $detailParts[] = "Rule #{$mr['id']} ({$mr['indicator_code']}, bobot {$mr['weight']}) → {$mr['conclusion']}";
    }

    return [
        'status' => $overallStatus,
        'problems' => $problems,
        'confidence_pct' => $confidencePct,
        'confidence_level' => $meta['level'],
        'confidence_action' => $meta['action'],
        'kerugian_rp' => $totalKerugian,
        'kerugian_minggu_rp' => $totalKerugian * 7,
        'kerugian_bulan_rp' => $totalKerugian * 30,
        'solusi' => $solutions,
        'severity' => $highestSeverity,
        'matched_rules' => $matchedRules,
        'active_count' => count($facts),
        'detail' => implode(' | ', $detailParts),
        'inference_ms' => round((microtime(true) - $start) * 1000, 3),
    ];
}

function evaluateForwardChaining(array $indicators): array
{
    return cek_aturan($indicators);
}
