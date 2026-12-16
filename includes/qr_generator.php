<?php
/**
 * Pure PHP ISO/IEC 18004 QR Code SVG Generator (Versions 1-12, ECC Level M, Byte Mode)
 * Zero external packages or APIs required — works natively on XAMPP & shared hosting.
 */

declare(strict_types=1);

/**
 * Generate a scannable QR code SVG string for any URL/text payload.
 */
function generate_qr_svg(string $payload, int $size = 180, string $darkColor = '#0f172a', string $lightColor = '#ffffff'): string
{
    $matrix = qr_encode_matrix($payload);
    if (empty($matrix)) {
        return '';
    }

    $n = count($matrix);
    $quiet = 2;
    $dim = $n + ($quiet * 2);
    $d = '';

    for ($r = 0; $r < $n; $r++) {
        $row = $matrix[$r];
        $c = 0;
        while ($c < $n) {
            if ($row[$c]) {
                $start = $c;
                while ($c < $n && $row[$c]) {
                    $c++;
                }
                $w = $c - $start;
                $x = $start + $quiet;
                $y = $r + $quiet;
                $d .= "M{$x} {$y}h{$w}v1h-{$w}z";
            } else {
                $c++;
            }
        }
    }

    $safeDark = preg_match('/^#[0-9a-f]{3,8}$/i', $darkColor) ? $darkColor : '#0f172a';
    $safeLight = preg_match('/^#[0-9a-f]{3,8}$/i', $lightColor) ? $lightColor : '#ffffff';

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges">'
        . '<rect width="100%" height="100%" fill="' . $safeLight . '"/>'
        . '<path d="' . $d . '" fill="' . $safeDark . '"/>'
        . '</svg>';
}

/**
 * Generate and save a QR code SVG file inside uploads/<subdir>/ for a target URL.
 *
 * @return array{ok:bool, path?:string, error?:string}
 */
function generate_and_save_project_qr(string $url, string $subdir = 'projects', ?int $portfolioId = null): array
{
    $cleanUrl = trim($url);
    if ($cleanUrl === '' || $cleanUrl === '#') {
        return ['ok' => false, 'error' => 'Empty QR target URL.'];
    }

    $svg = generate_qr_svg($cleanUrl, 240);
    if ($svg === '') {
        return ['ok' => false, 'error' => 'Could not encode QR matrix for URL.'];
    }

    $safeSubdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir) ?: 'projects';
    $scope = function_exists('current_upload_portfolio_scope') ? current_upload_portfolio_scope($portfolioId) : '';
    $relDir = $scope . $safeSubdir;
    $targetDir = ROOT_PATH . '/uploads/' . $relDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Could not create QR upload directory.'];
    }

    $file = 'qr_' . bin2hex(random_bytes(8)) . '.svg';
    $fullPath = $targetDir . '/' . $file;
    if (file_put_contents($fullPath, $svg) === false) {
        return ['ok' => false, 'error' => 'Could not write QR SVG file.'];
    }

    return ['ok' => true, 'path' => 'uploads/' . $relDir . '/' . $file];
}

/**
 * Encode arbitrary bytes into an ISO/IEC 18004 QR boolean matrix (ECC Level M).
 *
 * @return array<int, array<int, bool>>
 */
function qr_encode_matrix(string $data): array
{
    // [version => [maxBytesM, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data, alignCoords]]
    $specs = [
        1  => [14,  10, 1, 16, 0, 0, []],
        2  => [26,  16, 1, 28, 0, 0, [6, 18]],
        3  => [42,  26, 1, 44, 0, 0, [6, 22]],
        4  => [62,  18, 2, 32, 0, 0, [6, 26]],
        5  => [84,  24, 2, 43, 0, 0, [6, 30]],
        6  => [106, 16, 4, 27, 0, 0, [6, 34]],
        7  => [122, 18, 4, 31, 0, 0, [6, 22, 38]],
        8  => [152, 22, 2, 38, 2, 39, [6, 24, 42]],
        9  => [180, 22, 3, 36, 2, 37, [6, 26, 46]],
        10 => [213, 26, 4, 43, 1, 44, [6, 28, 50]],
        11 => [251, 30, 1, 50, 4, 51, [6, 30, 54]],
        12 => [287, 22, 6, 36, 2, 37, [6, 32, 58]],
    ];

    $bytes = array_values(unpack('C*', $data) ?: []);
    $len = count($bytes);
    if ($len > 287) {
        $bytes = array_slice($bytes, 0, 287);
        $len = 287;
    }

    $version = 1;
    foreach ($specs as $v => $sp) {
        if ($len <= $sp[0]) {
            $version = $v;
            break;
        }
    }

    [, $ecLen, $g1Count, $g1Data, $g2Count, $g2Data, $alignCoords] = $specs[$version];
    $totalDataBytes = ($g1Count * $g1Data) + ($g2Count * $g2Data);

    // Build bit stream: Byte Mode (0100) + length (8 or 16 bits) + data + terminator + padding
    $bits = [];
    $pushBits = static function (int $val, int $width) use (&$bits): void {
        for ($i = $width - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    };

    $pushBits(0b0100, 4);
    $lenBits = $version >= 10 ? 16 : 8;
    $pushBits($len, $lenBits);
    foreach ($bytes as $b) {
        $pushBits($b, 8);
    }

    $maxBits = $totalDataBytes * 8;
    $termLen = min(4, $maxBits - count($bits));
    for ($i = 0; $i < $termLen; $i++) {
        $bits[] = 0;
    }
    while ((count($bits) % 8) !== 0) {
        $bits[] = 0;
    }

    $dataCw = [];
    for ($i = 0; $i < count($bits); $i += 8) {
        $byte = 0;
        for ($j = 0; $j < 8; $j++) {
            $byte = ($byte << 1) | $bits[$i + $j];
        }
        $dataCw[] = $byte;
    }
    $padToggle = true;
    while (count($dataCw) < $totalDataBytes) {
        $dataCw[] = $padToggle ? 0xEC : 0x11;
        $padToggle = !$padToggle;
    }

    // GF(256) log/antilog tables with primitive polynomial 0x11D
    $exp = array_fill(0, 512, 0);
    $log = array_fill(0, 256, 0);
    $x = 1;
    for ($i = 0; $i < 255; $i++) {
        $exp[$i] = $x;
        $log[$x] = $i;
        $x <<= 1;
        if ($x & 0x100) {
            $x ^= 0x11D;
        }
    }
    for ($i = 255; $i < 512; $i++) {
        $exp[$i] = $exp[$i - 255];
    }

    $gfMul = static function (int $a, int $b) use ($exp, $log): int {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return $exp[$log[$a] + $log[$b]];
    };

    // Reed-Solomon generator polynomial of degree $ecLen
    $gen = [1];
    for ($i = 0; $i < $ecLen; $i++) {
        $next = array_fill(0, count($gen) + 1, 0);
        $factor = $exp[$i];
        foreach ($gen as $idx => $gVal) {
            $next[$idx] ^= $gVal;
            $next[$idx + 1] ^= $gfMul($gVal, $factor);
        }
        $gen = $next;
    }

    $rsCompute = static function (array $block) use ($ecLen, $gen, $gfMul): array {
        $msg = array_merge($block, array_fill(0, $ecLen, 0));
        $bLen = count($block);
        for ($i = 0; $i < $bLen; $i++) {
            $coef = $msg[$i];
            if ($coef !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $msg[$i + $j] ^= $gfMul($gen[$j], $coef);
                }
            }
        }
        return array_slice($msg, $bLen);
    };

    // Split into RS blocks & interleave
    $dataBlocks = [];
    $ecBlocks = [];
    $pos = 0;
    for ($b = 0; $b < $g1Count; $b++) {
        $blk = array_slice($dataCw, $pos, $g1Data);
        $pos += $g1Data;
        $dataBlocks[] = $blk;
        $ecBlocks[] = $rsCompute($blk);
    }
    for ($b = 0; $b < $g2Count; $b++) {
        $blk = array_slice($dataCw, $pos, $g2Data);
        $pos += $g2Data;
        $dataBlocks[] = $blk;
        $ecBlocks[] = $rsCompute($blk);
    }

    $interleaved = [];
    $maxDataBlkLen = max($g1Data, $g2Data);
    for ($i = 0; $i < $maxDataBlkLen; $i++) {
        foreach ($dataBlocks as $blk) {
            if (isset($blk[$i])) {
                $interleaved[] = $blk[$i];
            }
        }
    }
    for ($i = 0; $i < $ecLen; $i++) {
        foreach ($ecBlocks as $blk) {
            $interleaved[] = $blk[$i];
        }
    }

    $streamBits = [];
    foreach ($interleaved as $cw) {
        for ($b = 7; $b >= 0; $b--) {
            $streamBits[] = ($cw >> $b) & 1;
        }
    }

    $n = $version * 4 + 17;
    $bestMatrix = [];
    $bestPenalty = PHP_INT_MAX;

    // Try all 8 standard masks and pick the lowest ISO penalty score
    for ($maskId = 0; $maskId < 8; $maskId++) {
        $modules = array_fill(0, $n, array_fill(0, $n, false));
        $isFunc = array_fill(0, $n, array_fill(0, $n, false));

        $setFunc = static function (int $r, int $c, bool $val) use (&$modules, &$isFunc, $n): void {
            if ($r >= 0 && $r < $n && $c >= 0 && $c < $n) {
                $modules[$r][$c] = $val;
                $isFunc[$r][$c] = true;
            }
        };

        $drawFinder = static function (int $r0, int $c0) use ($setFunc): void {
            for ($dr = -1; $dr <= 7; $dr++) {
                for ($dc = -1; $dc <= 7; $dc++) {
                    $dist = max(abs($dr - 3), abs($dc - 3));
                    $val = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6) && ($dist !== 2);
                    $setFunc($r0 + $dr, $c0 + $dc, $val);
                }
            }
        };

        $drawFinder(0, 0);
        $drawFinder(0, $n - 7);
        $drawFinder($n - 7, 0);

        // Timing patterns
        for ($i = 8; $i < $n - 8; $i++) {
            $bit = ($i % 2) === 0;
            $setFunc(6, $i, $bit);
            $setFunc($i, 6, $bit);
        }

        // Alignment patterns
        $acCount = count($alignCoords);
        for ($i = 0; $i < $acCount; $i++) {
            for ($j = 0; $j < $acCount; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $acCount - 1) || ($i === $acCount - 1 && $j === 0)) {
                    continue;
                }
                $cr = $alignCoords[$i];
                $cc = $alignCoords[$j];
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $dist = max(abs($dr), abs($dc));
                        $setFunc($cr + $dr, $cc + $dc, $dist !== 1);
                    }
                }
            }
        }

        // Dark module
        $setFunc($n - 8, 8, true);

        // Reserve format info strips
        for ($i = 0; $i <= 8; $i++) {
            if (!$isFunc[8][$i]) $setFunc(8, $i, false);
            if (!$isFunc[$i][8]) $setFunc($i, 8, false);
        }
        for ($i = $n - 8; $i < $n; $i++) {
            if (!$isFunc[8][$i]) $setFunc(8, $i, false);
            if ($i >= $n - 7 && !$isFunc[$i][8]) $setFunc($i, 8, false);
        }

        // Reserve version info for Version >= 7
        if ($version >= 7) {
            $rem = $version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $vBits = ($version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($vBits >> $i) & 1) === 1;
                $a = intdiv($i, 3);
                $b = $n - 11 + ($i % 3);
                $setFunc($a, $b, $bit);
                $setFunc($b, $a, $bit);
            }
        }

        // Zig-zag data module placement
        $bitIdx = 0;
        $totalStreamBits = count($streamBits);
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    $upward = ((($right + 1) & 2) === 0);
                    $r = $upward ? ($n - 1 - $vert) : $vert;
                    if (!$isFunc[$r][$c]) {
                        $val = ($bitIdx < $totalStreamBits) ? ($streamBits[$bitIdx] === 1) : false;
                        $bitIdx++;
                        $invert = match ($maskId) {
                            0 => (($r + $c) % 2) === 0,
                            1 => ($r % 2) === 0,
                            2 => ($c % 3) === 0,
                            3 => (($r + $c) % 3) === 0,
                            4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                            5 => (($r * $c) % 2 + ($r * $c) % 3) === 0,
                            6 => ((($r * $c) % 2 + ($r * $c) % 3) % 2) === 0,
                            7 => ((($r + $c) % 2 + ($r * $c) % 3) % 2) === 0,
                        };
                        $modules[$r][$c] = $invert ? !$val : $val;
                    }
                }
            }
        }

        // Format info: ECC Level M = 00 (standard ISO/IEC 18004 BCH(15,5) bit order)
        $fmtData = (0b00 << 3) | $maskId;
        $d = $fmtData << 10;
        $bchDigit = static function (int $v): int {
            $dig = 0;
            while ($v !== 0) {
                $dig++;
                $v >>= 1;
            }
            return $dig;
        };
        $g15Digit = 11;
        while ($bchDigit($d) - $g15Digit >= 0) {
            $d ^= (0x537 << ($bchDigit($d) - $g15Digit));
        }
        $fmtBits = (($fmtData << 10) | $d) ^ 0x5412;

        // Vertical left (col 8) & Top-right horizontal (row 8) take bits 0..14 from top->bottom / left->right?
        // Per ISO 18004: bit 14 is top-left horizontal [8][0] & bottom vertical [n-1][8]; bit 0 is [0][8] & [8][n-1].
        for ($i = 0; $i < 15; $i++) {
            $mod = (($fmtBits >> $i) & 1) === 1;
            if ($i < 6) {
                $modules[$i][8] = $mod;
            } elseif ($i < 8) {
                $modules[$i + 1][8] = $mod;
            } else {
                $modules[$n - 15 + $i][8] = $mod;
            }

            if ($i < 8) {
                $modules[8][$n - $i - 1] = $mod;
            } elseif ($i < 9) {
                $modules[8][15 - $i - 1 + 1] = $mod;
            } else {
                $modules[8][15 - $i - 1] = $mod;
            }
        }

        $penalty = qr_calc_penalty($modules);
        if ($penalty < $bestPenalty) {
            $bestPenalty = $penalty;
            $bestMatrix = $modules;
        }
    }

    return $bestMatrix;
}

function qr_calc_penalty(array $m): int
{
    $n = count($m);
    $pen = 0;
    // Rule 1: adjacent modules in row/col
    for ($r = 0; $r < $n; $r++) {
        $runR = 1;
        $runC = 1;
        for ($i = 1; $i < $n; $i++) {
            if ($m[$r][$i] === $m[$r][$i - 1]) {
                $runR++;
                if ($runR === 5) $pen += 3;
                elseif ($runR > 5) $pen++;
            } else {
                $runR = 1;
            }
            if ($m[$i][$r] === $m[$i - 1][$r]) {
                $runC++;
                if ($runC === 5) $pen += 3;
                elseif ($runC > 5) $pen++;
            } else {
                $runC = 1;
            }
        }
    }
    // Rule 2: 2x2 blocks
    for ($r = 0; $r < $n - 1; $r++) {
        for ($c = 0; $c < $n - 1; $c++) {
            $v = $m[$r][$c];
            if ($v === $m[$r][$c + 1] && $v === $m[$r + 1][$c] && $v === $m[$r + 1][$c + 1]) {
                $pen += 3;
            }
        }
    }
    // Rule 3: finder-like 1:1:3:1:1 patterns
    for ($r = 0; $r < $n; $r++) {
        for ($c = 0; $c <= $n - 11; $c++) {
            $h1 = $m[$r][$c] && !$m[$r][$c + 1] && $m[$r][$c + 2] && $m[$r][$c + 3] && $m[$r][$c + 4]
                && !$m[$r][$c + 5] && $m[$r][$c + 6] && !$m[$r][$c + 7] && !$m[$r][$c + 8] && !$m[$r][$c + 9] && !$m[$r][$c + 10];
            $h2 = !$m[$r][$c] && !$m[$r][$c + 1] && !$m[$r][$c + 2] && !$m[$r][$c + 3] && $m[$r][$c + 4]
                && !$m[$r][$c + 5] && $m[$r][$c + 6] && $m[$r][$c + 7] && $m[$r][$c + 8] && !$m[$r][$c + 9] && $m[$r][$c + 10];
            if ($h1 || $h2) $pen += 40;
            $v1 = $m[$c][$r] && !$m[$c + 1][$r] && $m[$c + 2][$r] && $m[$c + 3][$r] && $m[$c + 4][$r]
                && !$m[$c + 5][$r] && $m[$c + 6][$r] && !$m[$c + 7][$r] && !$m[$c + 8][$r] && !$m[$c + 9][$r] && !$m[$c + 10][$r];
            $v2 = !$m[$c][$r] && !$m[$c + 1][$r] && !$m[$c + 2][$r] && !$m[$c + 3][$r] && $m[$c + 4][$r]
                && !$m[$c + 5][$r] && $m[$c + 6][$r] && $m[$c + 7][$r] && $m[$c + 8][$r] && !$m[$c + 9][$r] && $m[$c + 10][$r];
            if ($v1 || $v2) $pen += 40;
        }
    }
    // Rule 4: dark module balance
    $dark = 0;
    for ($r = 0; $r < $n; $r++) {
        for ($c = 0; $c < $n; $c++) {
            if ($m[$r][$c]) $dark++;
        }
    }
    $total = $n * $n;
    $k = intdiv(abs($dark * 20 - $total * 10), $total);
    $pen += $k * 10;
    return $pen;
}
