<?php
/**
 * Resume Text Extraction & Structured Portfolio Data Parser
 * Supports PDF (via pdftotext or pure-PHP stream parser), DOCX (via Zip/zlib), and TXT.
 */

declare(strict_types=1);

/**
 * Extract plain text from an uploaded resume file (.pdf, .docx, .txt)
 *
 * @return array{ok:bool, text?:string, method?:string, error?:string}
 */
function extract_resume_text(string $filePath, string $ext): array
{
    $ext = strtolower($ext);
    if (!is_file($filePath)) {
        return ['ok' => false, 'error' => 'Resume file not found on server.'];
    }

    if ($ext === 'txt') {
        $txt = (string)file_get_contents($filePath);
        return ['ok' => true, 'text' => normalize_resume_text($txt), 'method' => 'txt'];
    }

    if ($ext === 'docx') {
        $xml = extract_docx_document_xml($filePath);
        if ($xml === '') {
            return ['ok' => false, 'error' => 'Unable to read DOCX document XML.'];
        }
        $xml = preg_replace('/<\/w:p>/', "\n", $xml);
        $xml = preg_replace('/<w:br[^>]*\/>/', "\n", $xml);
        $xml = preg_replace('/<w:tab[^>]*\/>/', ' ', $xml);
        $plain = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
        return ['ok' => true, 'text' => normalize_resume_text($plain), 'method' => 'docx'];
    }

    if ($ext === 'pdf') {
        // Tier 1: pdftotext CLI (MiKTeX / Poppler) ONLY if exec() is enabled on this server
        if (can_exec_cli()) {
            $pdftotextPath = find_pdftotext_binary();
            if ($pdftotextPath !== '') {
                $tmpOut = @tempnam(sys_get_temp_dir(), 'res_');
                if ($tmpOut !== false) {
                    $cmd = '"' . $pdftotextPath . '" -layout -enc UTF-8 ' . escapeshellarg($filePath) . ' ' . escapeshellarg($tmpOut) . ' 2>&1';
                    $outLines = [];
                    $exitCode = 1;
                    @exec($cmd, $outLines, $exitCode);
                    if ($exitCode === 0 && @is_file($tmpOut)) {
                        $extracted = (string)@file_get_contents($tmpOut);
                        @unlink($tmpOut);
                        if (trim($extracted) !== '') {
                            return ['ok' => true, 'text' => normalize_resume_text($extracted), 'method' => 'pdftotext'];
                        }
                    }
                    @unlink($tmpOut);
                }
            }
        }

        // Tier 2: Pure-PHP PDF stream extractor fallback (safe for shared hosting / InfinityFree)
        $pureText = extract_pdf_text_pure_php($filePath);
        if (trim($pureText) !== '') {
            return ['ok' => true, 'text' => normalize_resume_text($pureText), 'method' => 'php-pdf'];
        }

        return ['ok' => false, 'error' => 'Could not extract readable text from this PDF (it may use compressed object streams or scanned images). Try pasting your resume text on the right or uploading a DOCX/TXT resume.'];
    }

    return ['ok' => false, 'error' => 'Unsupported resume file format.'];
}

function can_exec_cli(): bool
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

function find_pdftotext_binary(): string
{
    if (!can_exec_cli()) {
        return '';
    }
    $candidates = PHP_OS_FAMILY === 'Windows'
        ? [
            'C:\\Users\\INTEL\\AppData\\Local\\Programs\\MiKTeX\\miktex\\bin\\x64\\pdftotext.exe',
            'C:\\Program Files\\MiKTeX\\miktex\\bin\\x64\\pdftotext.exe',
            'pdftotext',
        ]
        : ['/usr/bin/pdftotext', 'pdftotext'];

    foreach ($candidates as $cand) {
        if ($cand === 'pdftotext') {
            $probe = PHP_OS_FAMILY === 'Windows' ? 'where pdftotext 2>NUL' : 'command -v pdftotext 2>/dev/null';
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

/**
 * Extract word/document.xml from DOCX without requiring php_zip extension
 */
function extract_docx_document_xml(string $filePath): string
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($filePath) === true) {
            $content = (string)$zip->getFromName('word/document.xml');
            $zip->close();
            if ($content !== '') {
                return $content;
            }
        }
    }

    // Pure-PHP ZIP local file header scanner using zlib
    $data = (string)file_get_contents($filePath);
    $offset = 0;
    $len = strlen($data);
    while ($offset + 30 < $len) {
        if (substr($data, $offset, 4) !== "PK\x03\x04") {
            break;
        }
        $hdr = unpack('vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($data, $offset + 4, 26));
        if (!$hdr) {
            break;
        }
        $nameStart = $offset + 30;
        $name = substr($data, $nameStart, $hdr['namelen']);
        $dataStart = $nameStart + $hdr['namelen'] + $hdr['extralen'];
        $compData = substr($data, $dataStart, $hdr['csize']);

        if ($name === 'word/document.xml') {
            if ($hdr['method'] === 0) {
                return $compData;
            }
            if ($hdr['method'] === 8 && function_exists('gzinflate')) {
                $inflated = @gzinflate($compData);
                if ($inflated !== false) {
                    return $inflated;
                }
            }
        }
        $offset = $dataStart + $hdr['csize'];
    }
    return '';
}

/**
 * Safe pure-PHP PDF stream text extractor (zero regex backtracking over raw binary)
 */
function extract_pdf_text_pure_php(string $filePath): string
{
    $raw = (string)@file_get_contents($filePath);
    if ($raw === '') {
        return '';
    }

    $chunks = [];
    $tounicodeMap = [];
    $textStreams = [];
    $len = strlen($raw);
    $pos = 0;

    while (($sPos = strpos($raw, 'stream', $pos)) !== false) {
        $lineStart = $sPos + 6;
        if ($lineStart >= $len) {
            break;
        }
        $ch = $raw[$lineStart];
        if ($ch !== "\r" && $ch !== "\n") {
            $pos = $lineStart;
            continue;
        }
        if ($ch === "\r" && ($lineStart + 1 < $len) && $raw[$lineStart + 1] === "\n") {
            $dataStart = $lineStart + 2;
        } else {
            $dataStart = $lineStart + 1;
        }

        $ePos = strpos($raw, 'endstream', $dataStart);
        if ($ePos === false) {
            break;
        }
        $pos = $ePos + 9;

        $streamLen = $ePos - $dataStart;
        $stream = rtrim(substr($raw, $dataStart, $streamLen), "\r\n");
        if ($stream === '' || strlen($stream) > 4194304) {
            continue;
        }

        $dictLookback = substr($raw, max(0, $sPos - 280), min(280, $sPos));
        if (preg_match('#/Subtype\s*/Image\b#i', $dictLookback)) {
            continue;
        }

        $decoded = @gzuncompress($stream);
        if ($decoded === false) {
            $decoded = @gzinflate($stream);
        }
        if ($decoded === false && strlen($stream) > 2) {
            $decoded = @gzinflate(substr($stream, 2));
        }
        if ($decoded === false) {
            $decoded = $stream;
        }

        if (strpos($decoded, 'beginbfchar') !== false || strpos($decoded, 'beginbfrange') !== false) {
            parse_pdf_tounicode_stream($decoded, $tounicodeMap);
            continue;
        }

        if (strpos($decoded, 'BT') !== false && (strpos($decoded, 'Tj') !== false || strpos($decoded, 'TJ') !== false)) {
            $textStreams[] = $decoded;
        }
    }

    foreach ($textStreams as $decoded) {
        if (preg_match_all('/BT(.*?)ET/s', $decoded, $btBlocks)) {
            foreach ($btBlocks[1] as $block) {
                $line = '';
                $pattern = '/\[(.*?)\]\s*TJ|\((.*?)\)\s*Tj|<([0-9A-Fa-f\s]+)>\s*Tj|(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+T[dD]|\b(T\*|Tm)\b/s';
                if (preg_match_all($pattern, $block, $ops, PREG_SET_ORDER)) {
                    foreach ($ops as $op) {
                        if (!empty($op[1])) {
                            if (preg_match_all('/\((.*?)\)|<([0-9A-Fa-f\s]+)>/s', $op[1], $inner, PREG_SET_ORDER)) {
                                foreach ($inner as $part) {
                                    if ($part[1] !== '') {
                                        $line .= unescape_pdf_string($part[1]);
                                    } elseif (!empty($part[2])) {
                                        $line .= decode_pdf_hex_string($part[2], $tounicodeMap);
                                    }
                                }
                            }
                        } elseif (isset($op[2]) && $op[2] !== '') {
                            $line .= unescape_pdf_string($op[2]);
                        } elseif (!empty($op[3])) {
                            $line .= decode_pdf_hex_string($op[3], $tounicodeMap);
                        } elseif (isset($op[4]) && $op[4] !== '') {
                            $dy = (float)($op[5] ?? 0);
                            if (abs($dy) > 1.0 && trim($line) !== '') {
                                $chunks[] = trim($line);
                                $line = '';
                            } elseif ($line !== '' && !str_ends_with($line, ' ')) {
                                $line .= ' ';
                            }
                        } elseif (!empty($op[6])) {
                            if (trim($line) !== '') {
                                $chunks[] = trim($line);
                                $line = '';
                            }
                        }
                    }
                }
                if (trim($line) !== '') {
                    $chunks[] = trim($line);
                }
            }
        }
    }

    return implode("\n", $chunks);
}

/**
 * Parse PDF CMap beginbfchar & beginbfrange entries into a hex-glyph -> UTF-8 lookup table.
 */
function parse_pdf_tounicode_stream(string $cmap, array &$map): void
{
    if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks)) {
        foreach ($blocks[1] as $blk) {
            if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $blk, $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $p) {
                    $src = strtoupper($p[1]);
                    $dst = hex_utf16be_to_utf8($p[2]);
                    if ($dst !== '') {
                        $map[$src] = $dst;
                    }
                }
            }
        }
    }
    if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $rBlocks)) {
        foreach ($rBlocks[1] as $blk) {
            if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $blk, $ranges, PREG_SET_ORDER)) {
                foreach ($ranges as $r) {
                    $start = (int)hexdec($r[1]);
                    $end   = (int)hexdec($r[2]);
                    $dst   = (int)hexdec($r[3]);
                    $hexLen = strlen($r[1]);
                    if ($end - $start > 512) {
                        continue;
                    }
                    for ($c = $start; $c <= $end; $c++) {
                        $k = strtoupper(str_pad(dechex($c), $hexLen, '0', STR_PAD_LEFT));
                        $u = $dst + ($c - $start);
                        $map[$k] = function_exists('mb_chr') ? (string)mb_chr($u, 'UTF-8') : (string)json_decode('"\u' . str_pad(dechex($u), 4, '0', STR_PAD_LEFT) . '"');
                    }
                }
            }
        }
    }
}

function hex_utf16be_to_utf8(string $hex): string
{
    $hex = preg_replace('/\s+/', '', $hex);
    if ($hex === '' || (strlen($hex) % 2) === 1) {
        return '';
    }
    $bin = @hex2bin($hex);
    if ($bin === false || $bin === '') {
        return '';
    }
    if (strlen($bin) === 1) {
        return preg_replace('/[^\x20-\x7E]/', '', $bin) ?: '';
    }
    if (function_exists('mb_convert_encoding')) {
        $utf8 = @mb_convert_encoding($bin, 'UTF-8', 'UTF-16BE');
        return is_string($utf8) ? $utf8 : '';
    }
    return '';
}

function decode_pdf_hex_string(string $hex, array $tounicodeMap = []): string
{
    $hex = strtoupper((string)preg_replace('/\s+/', '', $hex));
    if ($hex === '') {
        return '';
    }
    if (!empty($tounicodeMap)) {
        $out = '';
        $step = (strlen($hex) >= 4 && isset($tounicodeMap[substr($hex, 0, 4)])) ? 4 : 2;
        $n = strlen($hex);
        for ($i = 0; $i + $step <= $n; $i += $step) {
            $tok = substr($hex, $i, $step);
            if (isset($tounicodeMap[$tok])) {
                $out .= $tounicodeMap[$tok];
            } elseif ($step === 4 && isset($tounicodeMap[substr($tok, 2, 2)])) {
                $out .= $tounicodeMap[substr($tok, 2, 2)];
            }
        }
        if (trim($out) !== '') {
            return $out;
        }
    }
    if ((strlen($hex) % 2) === 1) {
        $hex .= '0';
    }
    $bin = @hex2bin($hex);
    if ($bin === false || $bin === '') {
        return '';
    }
    if (str_starts_with($bin, "\xFE\xFF")) {
        $utf8 = function_exists('mb_convert_encoding') ? @mb_convert_encoding(substr($bin, 2), 'UTF-8', 'UTF-16BE') : '';
        return is_string($utf8) ? $utf8 : '';
    }
    $clean = preg_replace('/[^\x20-\x7E\r\n\t]/', '', $bin);
    return is_string($clean) ? $clean : '';
}

function unescape_pdf_string(string $s): string
{
    $s = strtr($s, ['\\(' => '(', '\\)' => ')', '\\\\' => '\\', '\\r' => "\r", '\\n' => "\n", '\\t' => "\t"]);
    return (string)preg_replace_callback('/\\\\([0-7]{1,3})/', static fn(array $m): string => chr(((int)octdec($m[1])) & 0xFF), $s);
}

function normalize_resume_text(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    // Split flattened PDF lines before AND after uppercase resume section headings so sections spread cleanly
    $upperHeadings = 'PROFESSIONAL\s+SUMMARY|CAREER\s+OBJECTIVE|TECHNICAL\s+SKILLS|CORE\s+COMPETENCIES|WORK\s+EXPERIENCE|PROFESSIONAL\s+EXPERIENCE|INTERNSHIP\s+EXPERIENCE|KEY\s+PROJECTS|ACADEMIC\s+PROJECTS|FEATURED\s+PROJECTS|SELECTED\s+PROJECTS|ACADEMIC\s+BACKGROUND|ACADEMIC\s+QUALIFICATIONS|LICENSES\s+AND\s+CERTIFICATIONS|SUMMARY|OBJECTIVE|ABOUT\s+ME|SKILLS|EXPERIENCE|INTERNSHIPS|PROJECTS|EDUCATION|CERTIFICATIONS|CERTIFICATES|ACHIEVEMENTS|AWARDS';
    $text = (string)preg_replace('/(?<=[^\n])\s+(?=(?:' . $upperHeadings . ')\b\s*[:\-|]?)/', "\n", $text);
    $text = (string)preg_replace('/^([ \t]*(?:' . $upperHeadings . '))\s*[:\-|]?\s+(.+)$/m', "$1\n$2", $text);

    $lines = explode("\n", $text);
    $cleaned = [];
    foreach ($lines as $line) {
        $line = preg_replace('/[ \t]{2,}/', '  ', trim($line));
        $cleaned[] = $line;
    }
    return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $cleaned)));
}

/**
 * Parse normalized resume text into structured Portfolio CMS fields
 */
function parse_resume_text(string $text): array
{
    $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn($l) => $l !== ''));

    $result = [
        'name'            => '',
        'email'           => '',
        'phone'           => '',
        'location'        => '',
        'title'           => '',
        'typing_roles'    => [],
        'summary'         => '',
        'achievements'    => '',
        'skills'          => [],
        'experience'      => [],
        'projects'        => [],
        'education'       => [],
        'certifications'  => [],
        'social_links'    => [],
    ];

    // 1. Extract Email, Phone, Social Links across full text
    if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $em)) {
        $result['email'] = $em[0];
    }

    if (preg_match('/(?:\+?\d{1,3}[\s\-.]?)?(?:\(?\d{3,4}\)?[\s\-.]?)\d{3,4}[\s\-.]?\d{4}/', $text, $ph)) {
        $result['phone'] = trim($ph[0]);
    }

    if (preg_match_all('#(?:https?://)?(?:www\.)?(github\.com/[A-Za-z0-9_.\-]+|linkedin\.com/in/[A-Za-z0-9_.\-/]+|instagram\.com/[A-Za-z0-9_.\-]+|twitter\.com/[A-Za-z0-9_.\-]+|x\.com/[A-Za-z0-9_.\-]+|behance\.net/[A-Za-z0-9_.\-]+|dribbble\.com/[A-Za-z0-9_.\-]+)#i', $text, $socMatches)) {
        $seenUrls = [];
        foreach ($socMatches[0] as $rawUrl) {
            $url = preg_match('#^https?://#i', $rawUrl) ? $rawUrl : 'https://' . $rawUrl;
            $url = rtrim($url, '.,;)|');
            $lower = strtolower($url);
            if (isset($seenUrls[$lower])) {
                continue;
            }
            $seenUrls[$lower] = true;
            $platform = 'Website';
            $key = 'globe';
            if (str_contains($lower, 'github.com')) { $platform = 'GitHub'; $key = 'github'; }
            elseif (str_contains($lower, 'linkedin.com')) { $platform = 'LinkedIn'; $key = 'linkedin'; }
            elseif (str_contains($lower, 'instagram.com')) { $platform = 'Instagram'; $key = 'instagram'; }
            elseif (str_contains($lower, 'twitter.com') || str_contains($lower, 'x.com')) { $platform = 'Twitter'; $key = 'twitter'; }
            elseif (str_contains($lower, 'dribbble.com')) { $platform = 'Dribbble'; $key = 'dribbble'; }
            elseif (str_contains($lower, 'behance.net')) { $platform = 'Behance'; $key = 'behance'; }
            $result['social_links'][] = ['platform' => $platform, 'url' => $url, 'icon_key' => $key];
        }
    }

    // 2. Guess Name & Top Role from first few lines
    foreach (array_slice($lines, 0, 6) as $idx => $ln) {
        if ($result['name'] === '' && !preg_match('/@|http|resume|curriculum|\d{5,}/i', $ln)) {
            $cleanName = preg_replace('/[^A-Za-z.\'\-\s]/', '', $ln);
            $words = array_filter(explode(' ', trim($cleanName)));
            if (count($words) >= 1 && count($words) <= 5) {
                $result['name'] = trim($cleanName);
                continue;
            }
        }
        if ($result['name'] !== '' && $result['title'] === '' && $idx <= 4 && !preg_match('/@|http|\d{4,}/i', $ln)) {
            if (strlen($ln) <= 90 && !is_section_heading($ln)) {
                $result['title'] = trim(preg_replace('/\s*\|\s*.*$/', '', $ln));
            }
        }
    }

    // Location heuristic in header lines
    foreach (array_slice($lines, 0, 8) as $ln) {
        if (preg_match('/\b([A-Z][a-zA-Z\s]{2,25},\s*(?:[A-Z]{2}|India|USA|UK|Canada|Remote|[A-Z][a-zA-Z\s]{2,20}))\b/', $ln, $locM)) {
            $result['location'] = trim($locM[1]);
            break;
        }
    }

    // 3. Split resume into named sections
    $sections = split_resume_sections($lines);

    // Summary / Intro
    $summaryLines = $sections['summary'] ?? [];
    if (!empty($summaryLines)) {
        $result['summary'] = implode(' ', $summaryLines);
    } elseif (!empty($sections['header'])) {
        // Look for bio sentence in header
        foreach ($sections['header'] as $hl) {
            if (strlen($hl) > 65 && !str_contains($hl, '@')) {
                $result['summary'] .= ($result['summary'] ? ' ' : '') . $hl;
            }
        }
    }

    // Achievements
    if (!empty($sections['achievements'])) {
        $result['achievements'] = implode("\n", $sections['achievements']);
    }

    // 4. Parse Skills
    $result['skills'] = extract_skills_from_lines($sections['skills'] ?? [], $text);

    // 5. Parse Experience
    $result['experience'] = extract_experience_from_lines($sections['experience'] ?? []);

    // 6. Parse Projects
    $result['projects'] = extract_projects_from_lines($sections['projects'] ?? []);

    // 7. Parse Education
    $result['education'] = extract_education_from_lines($sections['education'] ?? []);

    // 8. Parse Certifications
    $result['certifications'] = extract_certifications_from_lines($sections['certifications'] ?? []);

    // 9. Derive typing_roles
    $roles = [];
    if ($result['title'] !== '') {
        foreach (preg_split('/\s*[|\/•,&]\s*/', $result['title']) ?: [] as $part) {
            $part = trim($part);
            if ($part !== '' && strlen($part) <= 45) {
                $roles[] = $part;
            }
        }
    }
    foreach ($result['experience'] as $exp) {
        if (!empty($exp['role']) && !in_array($exp['role'], $roles, true)) {
            $roles[] = $exp['role'];
        }
    }
    if (empty($roles)) {
        $roles = ['Software Developer', 'Full-Stack Engineer', 'UI/UX Designer'];
    }
    $result['typing_roles'] = array_slice(array_values(array_unique($roles)), 0, 4);

    return $result;
}

function is_section_heading(string $line): ?string
{
    $clean = strtolower(trim(preg_replace('/[:\-–—|_•*#]+/', ' ', $line)));
    $clean = preg_replace('/\s+/', ' ', $clean);

    $map = [
        'summary' => ['summary', 'professional summary', 'profile', 'about', 'about me', 'objective', 'career objective'],
        'skills' => ['skills', 'technical skills', 'core competencies', 'technologies', 'tech stack', 'tools and technologies', 'programming languages'],
        'experience' => ['experience', 'work experience', 'professional experience', 'employment', 'employment history', 'internships', 'internship experience'],
        'projects' => ['projects', 'personal projects', 'academic projects', 'key projects', 'featured projects', 'selected projects'],
        'education' => ['education', 'academic background', 'academic qualifications', 'qualifications'],
        'certifications' => ['certifications', 'certificates', 'licenses certifications', 'licenses and certifications', 'courses', 'training'],
        'achievements' => ['achievements', 'awards', 'honors', 'honors and awards', 'accomplishments'],
    ];

    foreach ($map as $canonical => $aliases) {
        if (in_array($clean, $aliases, true)) {
            return $canonical;
        }
    }
    return null;
}

function split_resume_sections(array $lines): array
{
    $sections = ['header' => []];
    $current = 'header';

    foreach ($lines as $line) {
        $heading = is_section_heading($line);
        if ($heading !== null) {
            $current = $heading;
            if (!isset($sections[$current])) {
                $sections[$current] = [];
            }
            continue;
        }
        // Handle inline heading like "SKILLS: PHP, MySQL, React"
        if (preg_match('/^([A-Za-z\s]{3,28}):\s+(.+)$/', $line, $m)) {
            $inlineHeading = is_section_heading($m[1]);
            if ($inlineHeading !== null) {
                $current = $inlineHeading;
                $sections[$current][] = trim($m[2]);
                continue;
            }
        }
        $sections[$current][] = $line;
    }

    return $sections;
}

function extract_skills_from_lines(array $skillLines, string $fullText): array
{
    $skills = [];
    $seen = [];

    $addSkill = function (string $name, string $cat = 'Technical', int $pct = 85) use (&$skills, &$seen) {
        $name = trim($name, " \t\n\r\0\x0B•-*|,.;:");
        if ($name === '' || strlen($name) > 40 || strlen($name) < 2) {
            return;
        }
        $key = strtolower($name);
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        $skills[] = [
            'name'        => $name,
            'category'    => $cat,
            'proficiency' => $pct,
        ];
    };

    foreach ($skillLines as $line) {
        $category = 'Technical';
        if (preg_match('/^([A-Za-z\s&\/]{2,30}):\s*(.+)$/', $line, $m)) {
            $category = trim($m[1]);
            $line = $m[2];
        }
        foreach (preg_split('/\s*[,|•;\/]\s*|\s{2,}/', $line) ?: [] as $tok) {
            $addSkill($tok, $category, 85);
        }
    }

    // Fallback keyword scan if skills section wasn't explicit
    if (empty($skills)) {
        $catalog = [
            'PHP' => 'Backend', 'MySQL' => 'Database', 'PostgreSQL' => 'Database', 'MongoDB' => 'Database',
            'HTML5' => 'Frontend', 'HTML' => 'Frontend', 'CSS3' => 'Frontend', 'CSS' => 'Frontend',
            'JavaScript' => 'Languages', 'TypeScript' => 'Languages', 'Python' => 'Languages', 'Java' => 'Languages',
            'React' => 'Frontend', 'Next.js' => 'Frontend', 'React Native' => 'Mobile', 'Tailwind CSS' => 'Frontend',
            'Bootstrap' => 'Frontend', 'Node.js' => 'Backend', 'Laravel' => 'Backend', 'Git' => 'Tools', 'Figma' => 'Design',
        ];
        foreach ($catalog as $kw => $cat) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $fullText)) {
                $addSkill($kw, $cat, 85);
            }
        }
    }

    return array_slice($skills, 0, 18);
}

function extract_experience_from_lines(array $lines): array
{
    if (empty($lines)) {
        return [];
    }

    $dateRegex = '/((?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+\d{4}|\b(?:19|20)\d{2}\b)\s*(?:-|–|—|to)\s*((?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+\d{4}|\b(?:19|20)\d{2}\b|Present|Current)/i';

    $blocks = [];
    $current = null;

    foreach ($lines as $line) {
        $isBullet = (bool)preg_match('/^[•\-\*]\s+/', $line);
        $hasDate = (bool)preg_match($dateRegex, $line);

        if (!$isBullet && ($hasDate || $current === null)) {
            if ($current !== null) {
                $blocks[] = $current;
            }
            $current = ['header' => [$line], 'desc' => []];
        } elseif ($current !== null) {
            if (!$isBullet && count($current['header']) === 1 && empty($current['desc']) && strlen($line) < 80) {
                $current['header'][] = $line;
            } else {
                $current['desc'][] = preg_replace('/^[•\-\*]\s+/', '', $line);
            }
        }
    }
    if ($current !== null) {
        $blocks[] = $current;
    }

    $entries = [];
    foreach ($blocks as $b) {
        $headerStr = implode(' | ', $b['header']);
        $duration = '';
        if (preg_match($dateRegex, $headerStr, $dm)) {
            $duration = trim($dm[0]);
            $headerStr = trim(str_replace($dm[0], '', $headerStr));
        }
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s*[|@\-–—]\s*|\s{2,}/', $headerStr) ?: [])));
        $role = $parts[0] ?? 'Software Developer';
        $company = $parts[1] ?? '';
        $title = $company !== '' ? ($company . ' - ' . $role) : $role;
        $desc = implode(' ', $b['desc']);
        if ($desc === '') {
            $desc = 'Contributed to design, development, and delivery of core product features.';
        }

        $entries[] = [
            'title'        => mb_substr($title, 0, 170),
            'company_name' => mb_substr($company, 0, 110),
            'role'         => mb_substr($role, 0, 110),
            'duration'     => mb_substr($duration, 0, 90),
            'description'  => $desc,
        ];
    }

    return array_slice($entries, 0, 8);
}

function extract_projects_from_lines(array $lines): array
{
    if (empty($lines)) {
        return [];
    }

    $blocks = [];
    $current = null;

    foreach ($lines as $line) {
        $isBullet = (bool)preg_match('/^[•\-\*]\s+/', $line);
        $isTechLine = (bool)preg_match('/^(?:Tech(?:nologies)?|Stack|Built with|Tools)\s*:/i', $line);
        $isContinuation = (bool)preg_match('/^[a-z]/', $line)
            || (str_ends_with($line, '.') && substr_count($line, ' ') <= 5)
            || (bool)preg_match('#^https?://#i', $line)
            || (substr_count(trim($line), ' ') === 0 && strlen($line) <= 24);

        if (!$isBullet && !$isTechLine && !$isContinuation && strlen($line) <= 95 && ($current === null || !empty($current['desc']))) {
            if ($current !== null) {
                $blocks[] = $current;
            }
            $current = ['title' => $line, 'tech' => '', 'desc' => [], 'url' => '', 'github' => ''];
        } elseif ($current !== null) {
            if ($isTechLine) {
                $current['tech'] = trim(preg_replace('/^(?:Tech(?:nologies)?|Stack|Built with|Tools)\s*:\s*/i', '', $line));
            } else {
                $clean = preg_replace('/^[•\-\*]\s+/', '', $line);
                if (preg_match('#https?://github\.com/\S+#i', $clean, $gm)) {
                    $current['github'] = rtrim($gm[0], '.,;)');
                } elseif (preg_match('#https?://\S+#i', $clean, $um)) {
                    $current['url'] = rtrim($um[0], '.,;)');
                }
                $current['desc'][] = $clean;
            }
        }
    }
    if ($current !== null) {
        $blocks[] = $current;
    }

    $projects = [];
    foreach ($blocks as $b) {
        $rawTitle = trim(preg_replace('/\s*[|]\s*.*$/', '', $b['title']));
        $tech = $b['tech'];
        if ($tech === '' && preg_match('/[|(]([^|)]+(?:,[^|)]+)+)[)]?$/', $b['title'], $tm)) {
            $tech = trim($tm[1]);
        }
        $desc = implode(' ', $b['desc']);
        if ($desc === '') {
            $desc = $rawTitle;
        }
        $projects[] = [
            'title'        => mb_substr($rawTitle, 0, 170),
            'category'     => 'Featured Project',
            'overview'     => mb_substr($desc, 0, 200),
            'description'  => $desc,
            'technologies' => mb_substr($tech, 0, 240),
            'github_url'   => $b['github'],
            'live_url'     => $b['url'],
        ];
    }

    return array_slice($projects, 0, 8);
}

function extract_education_from_lines(array $lines): array
{
    if (empty($lines)) {
        return [];
    }

    $degreePattern = '/\b(B\.?Tech|M\.?Tech|B\.?E\.?|M\.?E\.?|B\.?S\.?|M\.?S\.?|B\.?Sc|M\.?Sc|BCA|MCA|MBA|Ph\.?D|Bachelor[^,\n]*|Master[^,\n]*|Diploma[^,\n]*|High School|Secondary)\b/i';
    $yearPattern = '/\b((?:19|20)\d{2}\s*(?:-|–|—|to)\s*(?:(?:19|20)\d{2}|Present|Current)|(?:19|20)\d{2})\b/i';
    $gradePattern = '/((?:CGPA|GPA|Percentage|Score)\s*[:\-]?\s*\d+(?:\.\d+)?(?:\s*\/\s*\d+(?:\.\d+)?)?|\d+(?:\.\d+)?\s*%|\d\.\d{1,2}\s*\/\s*(?:4|10)(?:\.0)?)/i';

    $blocks = [];
    $current = null;

    foreach ($lines as $line) {
        if (preg_match($degreePattern, $line) || $current === null) {
            if ($current !== null) {
                $blocks[] = $current;
            }
            $current = [$line];
        } else {
            $current[] = $line;
        }
    }
    if ($current !== null) {
        $blocks[] = $current;
    }

    $entries = [];
    foreach ($blocks as $b) {
        $joined = implode(' | ', $b);
        $degree = '';
        $branch = '';
        $year = '';
        $grade = '';
        $institution = '';

        if (preg_match($degreePattern, $joined, $dm)) {
            $degree = trim($dm[1]);
        }
        if (preg_match('/\bin\s+([A-Za-z\s&]{3,45})/i', $joined, $bm)) {
            $branch = trim($bm[1]);
        }
        if (preg_match($yearPattern, $joined, $ym)) {
            $year = trim($ym[1]);
        }
        if (preg_match($gradePattern, $joined, $gm)) {
            $grade = trim($gm[1]);
        }

        // Institution is usually the line without the degree, or second segment
        foreach ($b as $ln) {
            if ($degree === '' || !stripos($ln, $degree)) {
                $cleanInst = trim(preg_replace([$yearPattern, $gradePattern], '', $ln), " |,-–");
                if ($cleanInst !== '' && $institution === '') {
                    $institution = $cleanInst;
                }
            }
        }
        if ($institution === '') {
            $institution = trim(preg_replace([$degreePattern, $yearPattern, $gradePattern], '', $b[0]), " |,-–");
        }

        if ($degree === '' && $institution === '') {
            continue;
        }

        $entries[] = [
            'institution'   => mb_substr($institution ?: 'University / Institute', 0, 170),
            'university'    => '',
            'degree'        => mb_substr($degree ?: 'Degree', 0, 110),
            'branch'        => mb_substr($branch, 0, 110),
            'academic_year' => mb_substr($year ?: 'Completed', 0, 50),
            'grade'         => mb_substr($grade, 0, 50),
            'description'   => '',
        ];
    }

    return array_slice($entries, 0, 5);
}

function extract_certifications_from_lines(array $lines): array
{
    if (empty($lines)) {
        return [];
    }

    $certs = [];
    foreach ($lines as $line) {
        $clean = trim(preg_replace('/^[•\-\*]\s+/', '', $line));
        if ($clean === '' || strlen($clean) < 4) {
            continue;
        }
        $url = '';
        if (preg_match('#https?://\S+#i', $clean, $um)) {
            $url = rtrim($um[0], '.,;)');
            $clean = trim(str_replace($um[0], '', $clean));
        }
        $date = '';
        if (preg_match('/\b((?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+\d{4}|(?:19|20)\d{2})\b/i', $clean, $dm)) {
            $date = trim($dm[1]);
            $clean = trim(str_replace($dm[0], '', $clean), " -–|,()");
        }
        $parts = array_map('trim', preg_split('/\s*[|\-–—]\s*|\s+by\s+/i', $clean) ?: [$clean]);
        $certs[] = [
            'name'           => mb_substr($parts[0] ?? $clean, 0, 170),
            'issuing_org'    => mb_substr($parts[1] ?? 'Verified Organization', 0, 140),
            'issue_date'     => mb_substr($date, 0, 50),
            'credential_url' => $url,
        ];
    }

    return array_slice($certs, 0, 10);
}
