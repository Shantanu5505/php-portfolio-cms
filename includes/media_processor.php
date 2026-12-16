<?php
/**
 * PHP Wrapper for Automatic Background Removal & Signature Computerization
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function find_python_binary(): string
{
    $candidates = [
        'C:\\Users\\INTEL\\AppData\\Local\\Programs\\Python\\Python311\\python.exe',
        'C:\\Python311\\python.exe',
        '/usr/bin/python3',
        'python3',
        'python',
    ];
    foreach ($candidates as $cand) {
        if ($cand === 'python' || $cand === 'python3') {
            $probe = PHP_OS_FAMILY === 'Windows' ? "where {$cand} 2>NUL" : "command -v {$cand} 2>/dev/null";
            @exec($probe, $lines, $code);
            if ($code === 0 && !empty($lines[0])) {
                return trim($lines[0]);
            }
        } elseif (is_file($cand)) {
            return $cand;
        }
    }
    return '';
}

/**
 * Remove background from an image file and produce a transparent PNG inside uploads/<subdir>/
 *
 * @return array{ok:bool, path?:string, error?:string}
 */
function process_remove_background(string $sourceFullPath, string $subdir, float $tolerance = 40.0, ?int $portfolioId = null): array
{
    $python = find_python_binary();
    if ($python === '') {
        return ['ok' => false, 'error' => 'Python runtime not found for background removal.'];
    }

    $safeSubdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
    $scope = current_upload_portfolio_scope($portfolioId);
    $relDir = $scope . $safeSubdir;
    $targetDir = ROOT_PATH . '/uploads/' . $relDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Could not create upload directory.'];
    }

    $outFile = bin2hex(random_bytes(12)) . '.png';
    $outFull = $targetDir . '/' . $outFile;
    $script = ROOT_PATH . '/includes/media_processor.py';

    $cmd = '"' . $python . '" ' . escapeshellarg($script)
        . ' remove_bg ' . escapeshellarg($sourceFullPath)
        . ' ' . escapeshellarg($outFull)
        . ' ' . escapeshellarg((string)$tolerance) . ' 2>&1';

    $outLines = [];
    @exec($cmd, $outLines, $code);
    $json = null;
    foreach (array_reverse($outLines) as $ln) {
        $decoded = json_decode(trim($ln), true);
        if (is_array($decoded)) {
            $json = $decoded;
            break;
        }
    }

    if ($code === 0 && is_array($json) && !empty($json['ok']) && is_file($outFull)) {
        return ['ok' => true, 'path' => 'uploads/' . $relDir . '/' . $outFile];
    }

    return ['ok' => false, 'error' => $json['error'] ?? 'Background removal failed.'];
}

/**
 * Convert a handwritten signature image into a clean computerized vector SVG
 *
 * @return array{ok:bool, path?:string, error?:string}
 */
function process_computerize_signature(string $sourceFullPath, string $subdir = 'branding', string $inkColor = '#FFFFFF', ?int $portfolioId = null): array
{
    $python = find_python_binary();
    if ($python === '') {
        return ['ok' => false, 'error' => 'Python runtime not found for signature vectorization.'];
    }

    $safeSubdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
    $scope = current_upload_portfolio_scope($portfolioId);
    $relDir = $scope . $safeSubdir;
    $targetDir = ROOT_PATH . '/uploads/' . $relDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Could not create upload directory.'];
    }

    $outFile = 'sig_' . bin2hex(random_bytes(10)) . '.svg';
    $outFull = $targetDir . '/' . $outFile;
    $script = ROOT_PATH . '/includes/media_processor.py';

    $cmd = '"' . $python . '" ' . escapeshellarg($script)
        . ' signature ' . escapeshellarg($sourceFullPath)
        . ' ' . escapeshellarg($outFull)
        . ' ' . escapeshellarg($inkColor) . ' 2>&1';

    $outLines = [];
    @exec($cmd, $outLines, $code);
    $json = null;
    foreach (array_reverse($outLines) as $ln) {
        $decoded = json_decode(trim($ln), true);
        if (is_array($decoded)) {
            $json = $decoded;
            break;
        }
    }

    if ($code === 0 && is_array($json) && !empty($json['ok']) && is_file($outFull)) {
        return ['ok' => true, 'path' => 'uploads/' . $relDir . '/' . $outFile];
    }

    return ['ok' => false, 'error' => $json['error'] ?? 'Signature conversion failed.'];
}
