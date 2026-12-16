<?php
/**
 * PHP Wrapper for Automatic Background Removal & Signature Computerization
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function media_can_exec(): bool
{
    if (!function_exists('exec')) {
        return false;
    }
    $disabled = array_filter(array_map(
        static fn(string $fn): string => strtolower(trim($fn)),
        explode(',', (string)@ini_get('disable_functions'))
    ));
    return !in_array('exec', $disabled, true);
}

function find_python_binary(): string
{
    if (!media_can_exec()) {
        return '';
    }
    $candidates = PHP_OS_FAMILY === 'Windows'
        ? [
            'C:\\Users\\INTEL\\AppData\\Local\\Programs\\Python\\Python311\\python.exe',
            'C:\\Python311\\python.exe',
            'python3',
            'python',
        ]
        : ['/usr/bin/python3', 'python3', 'python'];

    foreach ($candidates as $cand) {
        if ($cand === 'python' || $cand === 'python3') {
            $probe = PHP_OS_FAMILY === 'Windows' ? "where {$cand} 2>NUL" : "command -v {$cand} 2>/dev/null";
            $lines = [];
            $code = 1;
            @exec($probe, $lines, $code);
            if ($code === 0 && !empty($lines[0])) {
                return trim((string)$lines[0]);
            }
        } elseif (@is_file($cand)) {
            return $cand;
        }
    }
    return '';
}

function media_gd_load_image(string $path)
{
    if (!extension_loaded('gd') || !function_exists('imagecreatefromstring') || !function_exists('imagecreatetruecolor') || !is_file($path)) {
        return null;
    }
    $bytes = @file_get_contents($path);
    if (!is_string($bytes) || $bytes === '') {
        return null;
    }
    $im = @imagecreatefromstring($bytes);
    if (!$im) {
        return null;
    }
    $w = imagesx($im);
    $h = imagesy($im);
    $maxDim = 1000;
    if ($w > $maxDim || $h > $maxDim) {
        $scale = $maxDim / max($w, $h);
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $trans = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, $trans);
        imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($im);
        return $dst;
    }
    return $im;
}

/**
 * Pure-PHP GD background remover (border flood-fill + soft edge feather).
 */
function php_gd_remove_background(string $sourceFullPath, string $outFullPath, float $tolerance = 42.0): bool
{
    $im = media_gd_load_image($sourceFullPath);
    if (!$im) {
        return false;
    }

    $w = imagesx($im);
    $h = imagesy($im);
    $tolSq = max(16.0, min(110.0, $tolerance)) ** 2;

    $seeds = [
        [0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1],
        [(int)($w / 2), 0], [0, (int)($h / 2)], [$w - 1, (int)($h / 2)],
    ];
    $refColors = [];
    foreach ($seeds as [$sx, $sy]) {
        $rgb = imagecolorat($im, $sx, $sy);
        $refColors[] = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
    }

    $n = $w * $h;
    $visited = str_repeat("\0", $n);
    $bgMask = str_repeat("\0", $n);
    $queue = new SplQueue();

    $enqueueIfBg = static function (int $x, int $y) use ($im, $w, $visited, $bgMask, $queue, $refColors, $tolSq): void {
        $idx = $y * $w + $x;
        if ($visited[$idx] === "\1") {
            return;
        }
        $visited[$idx] = "\1";
        $rgb = imagecolorat($im, $x, $y);
        if ((($rgb >> 24) & 0x7F) >= 110) {
            $bgMask[$idx] = "\1";
            $queue->enqueue($idx);
            return;
        }
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;
        foreach ($refColors as [$rr, $rg, $rb]) {
            if ((($r - $rr) ** 2 + ($g - $rg) ** 2 + ($b - $rb) ** 2) <= $tolSq * 1.15) {
                $bgMask[$idx] = "\1";
                $queue->enqueue($idx);
                return;
            }
        }
    };

    for ($x = 0; $x < $w; $x++) {
        $enqueueIfBg($x, 0);
        $enqueueIfBg($x, $h - 1);
    }
    for ($y = 0; $y < $h; $y++) {
        $enqueueIfBg(0, $y);
        $enqueueIfBg($w - 1, $y);
    }

    $pixels = [];
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $pixels[] = imagecolorat($im, $x, $y);
        }
    }

    $localTolSq = $tolSq * 0.85;
    while (!$queue->isEmpty()) {
        $cur = $queue->dequeue();
        $cx = $cur % $w;
        $cy = intdiv($cur, $w);
        $cRgb = $pixels[$cur];
        $cr = ($cRgb >> 16) & 0xFF;
        $cg = ($cRgb >> 8) & 0xFF;
        $cb = $cRgb & 0xFF;

        foreach ([[$cx - 1, $cy], [$cx + 1, $cy], [$cx, $cy - 1], [$cx, $cy + 1]] as [$nx, $ny]) {
            if ($nx < 0 || $nx >= $w || $ny < 0 || $ny >= $h) {
                continue;
            }
            $nIdx = $ny * $w + $nx;
            if ($visited[$nIdx] === "\1") {
                continue;
            }
            $visited[$nIdx] = "\1";
            $nRgb = $pixels[$nIdx];
            if ((($nRgb >> 24) & 0x7F) >= 110) {
                $bgMask[$nIdx] = "\1";
                $queue->enqueue($nIdx);
                continue;
            }
            $nr = ($nRgb >> 16) & 0xFF;
            $ng = ($nRgb >> 8) & 0xFF;
            $nb = $nRgb & 0xFF;
            $dStep = ($nr - $cr) ** 2 + ($ng - $cg) ** 2 + ($nb - $cb) ** 2;
            $matchesRef = false;
            foreach ($refColors as [$rr, $rg, $rb]) {
                if ((($nr - $rr) ** 2 + ($ng - $rg) ** 2 + ($nb - $rb) ** 2) <= $tolSq * 1.15) {
                    $matchesRef = true;
                    break;
                }
            }
            if ($matchesRef || $dStep <= ($localTolSq * 0.45)) {
                $bgMask[$nIdx] = "\1";
                $queue->enqueue($nIdx);
            }
        }
    }

    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    $trans = imagecolorallocatealpha($out, 0, 0, 0, 127);
    imagefilledrectangle($out, 0, 0, $w, $h, $trans);

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $idx = $y * $w + $x;
            if ($bgMask[$idx] === "\1") {
                continue;
            }
            $rgb = $pixels[$idx];
            $r = ($rgb >> 16) & 0xFF;
            $g = ($rgb >> 8) & 0xFF;
            $b = $rgb & 0xFF;
            $origA = ($rgb >> 24) & 0x7F;
            $adjBg = ($x > 0 && $bgMask[$idx - 1] === "\1")
                || ($x + 1 < $w && $bgMask[$idx + 1] === "\1")
                || ($y > 0 && $bgMask[$idx - $w] === "\1")
                || ($y + 1 < $h && $bgMask[$idx + $w] === "\1");
            $alpha = $adjBg ? max($origA, 55) : $origA;
            imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $r, $g, $b, $alpha));
        }
    }

    $ok = imagepng($out, $outFullPath, 6);
    imagedestroy($im);
    imagedestroy($out);
    return $ok && is_file($outFullPath);
}

/**
 * Pure-PHP GD signature vectorizer.
 */
function php_gd_computerize_signature(string $sourceFullPath, string $outFullPath, string $inkColor = '#FFFFFF'): bool
{
    $im = media_gd_load_image($sourceFullPath);
    if (!$im) {
        return false;
    }
    $w = imagesx($im);
    $h = imagesy($im);
    if ($w > 320) {
        $nw = 320;
        $nh = max(1, (int)round($h * (320 / $w)));
        $small = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($small, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($im);
        $im = $small;
        $w = $nw;
        $h = $nh;
    }

    $lums = [];
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $rgb = imagecolorat($im, $x, $y);
            if ((($rgb >> 24) & 0x7F) > 100) {
                $lums[] = 255.0;
                continue;
            }
            $lums[] = 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
        }
    }
    $sorted = $lums;
    sort($sorted);
    $paperLum = $sorted[(int)(count($sorted) * 0.85)] ?? 240.0;
    $thresh = max(40.0, min(200.0, $paperLum - 38.0));

    $minX = $w;
    $minY = $h;
    $maxX = 0;
    $maxY = 0;
    $runs = [];
    for ($y = 0; $y < $h; $y++) {
        $runStart = -1;
        for ($x = 0; $x < $w; $x++) {
            $rgb = imagecolorat($im, $x, $y);
            $isInk = (($rgb >> 24) & 0x7F) <= 90 && $lums[$y * $w + $x] < $thresh;
            if ($isInk) {
                if ($x < $minX) $minX = $x;
                if ($x > $maxX) $maxX = $x;
                if ($y < $minY) $minY = $y;
                if ($y > $maxY) $maxY = $y;
                if ($runStart === -1) {
                    $runStart = $x;
                }
            } elseif ($runStart !== -1) {
                $runs[] = [$runStart, $y, $x - $runStart];
                $runStart = -1;
            }
        }
        if ($runStart !== -1) {
            $runs[] = [$runStart, $y, $w - $runStart];
        }
    }
    imagedestroy($im);

    if (empty($runs) || $maxX <= $minX || $maxY <= $minY) {
        return false;
    }

    $pad = 8;
    $vw = ($maxX - $minX + 1) + ($pad * 2);
    $vh = ($maxY - $minY + 1) + ($pad * 2);
    $safeInk = preg_match('/^#[0-9a-f]{3,8}$/i', trim($inkColor)) ? trim($inkColor) : '#FFFFFF';
    $d = '';
    foreach ($runs as [$rx, $ry, $rw]) {
        $px = ($rx - $minX) + $pad;
        $py = ($ry - $minY) + $pad;
        $d .= "M{$px} {$py}h{$rw}v1h-{$rw}Z";
    }
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $vw . ' ' . $vh . '" fill="none">'
        . '<path d="' . $d . '" fill="' . htmlspecialchars($safeInk, ENT_QUOTES, 'UTF-8') . '"/>'
        . '</svg>';
    return file_put_contents($outFullPath, $svg) !== false;
}

/**
 * Remove background from an image file and produce a transparent PNG inside uploads/<subdir>/
 *
 * @return array{ok:bool, path?:string, error?:string}
 */
function process_remove_background(string $sourceFullPath, string $subdir, float $tolerance = 40.0, ?int $portfolioId = null): array
{
    $safeSubdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
    $scope = current_upload_portfolio_scope($portfolioId);
    $relDir = $scope . $safeSubdir;
    $targetDir = ROOT_PATH . '/uploads/' . $relDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Could not create upload directory.'];
    }

    $outFile = bin2hex(random_bytes(12)) . '.png';
    $outFull = $targetDir . '/' . $outFile;

    $python = find_python_binary();
    if ($python !== '') {
        $script = ROOT_PATH . '/includes/media_processor.py';
        $cmd = '"' . $python . '" ' . escapeshellarg($script)
            . ' remove_bg ' . escapeshellarg($sourceFullPath)
            . ' ' . escapeshellarg($outFull)
            . ' ' . escapeshellarg((string)$tolerance) . ' 2>&1';

        $outLines = [];
        $code = 1;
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
    }

    if (php_gd_remove_background($sourceFullPath, $outFull, $tolerance)) {
        return ['ok' => true, 'path' => 'uploads/' . $relDir . '/' . $outFile];
    }

    return ['ok' => false, 'error' => 'Background removal failed.'];
}

/**
 * Convert a handwritten signature image into a clean computerized vector SVG
 *
 * @return array{ok:bool, path?:string, error?:string}
 */
function process_computerize_signature(string $sourceFullPath, string $subdir = 'branding', string $inkColor = '#FFFFFF', ?int $portfolioId = null): array
{
    $safeSubdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
    $scope = current_upload_portfolio_scope($portfolioId);
    $relDir = $scope . $safeSubdir;
    $targetDir = ROOT_PATH . '/uploads/' . $relDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Could not create upload directory.'];
    }

    $outFile = 'sig_' . bin2hex(random_bytes(10)) . '.svg';
    $outFull = $targetDir . '/' . $outFile;

    $python = find_python_binary();
    if ($python !== '') {
        $script = ROOT_PATH . '/includes/media_processor.py';
        $cmd = '"' . $python . '" ' . escapeshellarg($script)
            . ' signature ' . escapeshellarg($sourceFullPath)
            . ' ' . escapeshellarg($outFull)
            . ' ' . escapeshellarg($inkColor) . ' 2>&1';

        $outLines = [];
        $code = 1;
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
    }

    if (php_gd_computerize_signature($sourceFullPath, $outFull, $inkColor)) {
        return ['ok' => true, 'path' => 'uploads/' . $relDir . '/' . $outFile];
    }

    return ['ok' => false, 'error' => 'Signature conversion failed.'];
}
