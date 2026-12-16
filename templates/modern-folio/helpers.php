<?php
/**
 * Helper utilities for Modern Folio (Reference + Timelines + Ticket Stamps + Dock)
 */

declare(strict_types=1);

/**
 * Parse a free-form duration string like "Jan 2024 - May 2026" or "2020 — Present"
 * into normalized fractional year boundaries [startYearFloat, endYearFloat, isPresent].
 *
 * @return array{start: float, end: float, is_present: bool}
 */
function mf_parse_year_range(string $duration, ?int $fallbackYear = null): array
{
    $nowYear = (int)date('Y');
    $nowMonth = (int)date('n');
    $nowFrac = $nowYear + (($nowMonth - 1) / 12.0);
    $fb = $fallbackYear ?? $nowYear;

    $raw = strtolower(trim($duration));
    if ($raw === '') {
        return ['start' => (float)$fb, 'end' => (float)$fb + 0.75, 'is_present' => false];
    }

    $isPresent = (bool)preg_match('/\b(present|current|now|ongoing|till\s*date)\b/i', $raw);
    $months = [
        'jan' => 0, 'january' => 0, 'feb' => 1, 'february' => 1, 'mar' => 2, 'march' => 2,
        'apr' => 3, 'april' => 3, 'may' => 4, 'jun' => 5, 'june' => 5, 'jul' => 6, 'july' => 6,
        'aug' => 7, 'august' => 7, 'sep' => 8, 'sept' => 8, 'september' => 8,
        'oct' => 9, 'october' => 9, 'nov' => 10, 'november' => 10, 'dec' => 11, 'december' => 11,
    ];

    // Match optional month + 4-digit year pairs
    preg_match_all('/(?:(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t|tember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)\s*[\',.\-]?\s*)?((?:19|20)\d{2})/i', $raw, $matches, PREG_SET_ORDER);

    $points = [];
    foreach ($matches as $m) {
        $yr = (int)$m[2];
        $moName = strtolower($m[1] ?? '');
        $moFrac = isset($months[$moName]) ? ($months[$moName] / 12.0) : 0.0;
        $points[] = $yr + $moFrac;
    }

    if (empty($points)) {
        return ['start' => (float)$fb, 'end' => $isPresent ? $nowFrac : (float)$fb + 0.8, 'is_present' => $isPresent];
    }

    $start = $points[0];
    if (count($points) >= 2) {
        $end = max($start + 0.15, $points[count($points) - 1]);
        // If only bare years like 2021 - 2025, include partial end year visibility
        if (fmod($end, 1.0) === 0.0 && !$isPresent) {
            $end += 0.5;
        }
    } elseif ($isPresent) {
        $end = max($start + 0.15, $nowFrac);
    } else {
        $end = $start + 0.65;
    }

    return ['start' => $start, 'end' => $end, 'is_present' => $isPresent];
}

/**
 * Build axis years and pre-computed start%/width% positions for a timeline list.
 *
 * @param array<int, array<string, mixed>> $items
 * @return array{years: int[], tracks: array<int, array{left: float, width: float}>}
 */
function mf_build_timeline_metrics(array $items, string $dateField): array
{
    $currentYear = (int)date('Y');
    $parsed = [];
    $minYear = $currentYear;
    $maxYear = $currentYear;

    foreach ($items as $idx => $item) {
        $range = mf_parse_year_range((string)($item[$dateField] ?? ''), $currentYear);
        $parsed[$idx] = $range;
        $minYear = min($minYear, (int)floor($range['start']));
        $maxYear = max($maxYear, (int)ceil($range['end']));
    }

    // Keep at least a clean 5-year ruler window matching reference visual density
    if (($maxYear - $minYear) < 4) {
        $minYear = max(2016, $maxYear - 5);
    }
    $maxYear = max($maxYear, $currentYear);

    $years = range($minYear, $maxYear);
    // Ruler span ends at end of maxYear (+1 tick window so "2026" sits nicely before right edge)
    $spanStart = (float)$minYear;
    $spanTotal = max(1.0, (float)($maxYear - $minYear + 1));

    $tracks = [];
    foreach ($parsed as $idx => $r) {
        $left = (($r['start'] - $spanStart) / $spanTotal) * 100.0;
        $right = (($r['end'] - $spanStart) / $spanTotal) * 100.0;
        $left = max(0.0, min(94.0, $left));
        $width = max(4.5, min(100.0 - $left, $right - $left));
        $tracks[$idx] = [
            'left' => round($left, 2),
            'width' => round($width, 2),
        ];
    }

    return ['years' => $years, 'tracks' => $tracks];
}

/**
 * Generate a crisp deterministic decorative barcode SVG for project ticket stubs.
 */
function mf_barcode_svg(int $seed, string $label = ''): string
{
    $hash = md5($seed . '|' . $label);
    $x = 0;
    $rects = '';
    for ($i = 0; $i < 34; $i++) {
        $val = hexdec($hash[$i % strlen($hash)]);
        $w = ($val % 3 === 0) ? 3.2 : (($val % 2 === 0) ? 2.0 : 1.1);
        $gap = ($val > 10) ? 2.2 : 1.4;
        $rects .= '<rect x="' . number_format($x, 1, '.', '') . '" y="0" width="' . number_format($w, 1, '.', '') . '" height="34" rx="0.4" fill="currentColor"/>';
        $x += $w + $gap;
    }
    $viewW = number_format($x, 1, '.', '');
    return '<svg class="ticket-barcode-svg" viewBox="0 0 ' . $viewW . ' 34" preserveAspectRatio="none" aria-hidden="true">' . $rects . '</svg>';
}

/**
 * Map a social platform string / icon_key to dock color class & crisp SVG icon.
 *
 * @return array{cls: string, svg: string}
 */
function mf_social_dock_meta(string $platform, string $iconKey = ''): array
{
    $k = strtolower(trim($iconKey !== '' ? $iconKey : $platform));
    if (str_contains($k, 'github')) {
        return [
            'cls' => 'dock-github',
            'svg' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .5C5.65.5.5 5.65.5 12c0 5.08 3.29 9.39 7.86 10.91.57.11.78-.25.78-.55 0-.27-.01-1.17-.02-2.12-3.2.69-3.87-1.36-3.87-1.36-.52-1.33-1.28-1.68-1.28-1.68-1.05-.72.08-.71.08-.71 1.16.08 1.77 1.19 1.77 1.19 1.03 1.77 2.7 1.26 3.36.96.1-.75.4-1.26.73-1.55-2.55-.29-5.24-1.28-5.24-5.68 0-1.26.45-2.28 1.19-3.09-.12-.29-.52-1.46.11-3.05 0 0 .97-.31 3.18 1.18a11.1 11.1 0 0 1 5.8 0c2.2-1.49 3.17-1.18 3.17-1.18.63 1.59.23 2.76.11 3.05.74.81 1.19 1.83 1.19 3.09 0 4.41-2.69 5.39-5.25 5.67.41.36.78 1.06.78 2.14 0 1.55-.01 2.8-.01 3.18 0 .3.21.66.79.55C20.21 21.39 23.5 17.08 23.5 12 23.5 5.65 18.35.5 12 .5Z"/></svg>',
        ];
    }
    if (str_contains($k, 'mail') || str_contains($k, 'email')) {
        return [
            'cls' => 'dock-mail',
            'svg' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm8 7.6L20 7.5V7H4v.5l8 5.1Z"/></svg>',
        ];
    }
    if (str_contains($k, 'linkedin')) {
        return [
            'cls' => 'dock-linkedin',
            'svg' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14Zm-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75ZM6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68Zm1.39 9.94v-8.37H5.5v8.37h2.77Z"/></svg>',
        ];
    }
    if (str_contains($k, 'thread')) {
        return [
            'cls' => 'dock-threads',
            'svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12a7 7 0 1 0-3 5.74"/><path d="M15.5 11.5c0-2.5-1.5-4-3.5-4s-3.5 1.5-3.5 3.5c0 2.2 1.8 3.5 4 3.5 2 0 3.5-1.2 3.5-3.2V9.5c0 3 1 4.5 2.5 4.5 1 0 1.5-.8 1.5-2"/></svg>',
        ];
    }
    if (str_contains($k, 'telegram')) {
        return [
            'cls' => 'dock-telegram',
            'svg' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.4 4.4 2.9 11.5c-1.2.5-1.2 1.2-.2 1.5l4.7 1.5 11-6.9c.5-.3 1-.1.6.2l-8.9 8-.3 4.8c.5 0 .7-.2 1-.5l2.3-2.2 4.8 3.5c.9.5 1.5.2 1.7-.8l3.1-14.6c.3-1.3-.5-1.9-1.3-1.6Z"/></svg>',
        ];
    }
    if (str_contains($k, 'instagram')) {
        return [
            'cls' => 'dock-instagram',
            'svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>',
        ];
    }
    if (str_contains($k, 'twitter') || $k === 'x') {
        return [
            'cls' => 'dock-threads',
            'svg' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.24 2.25h3.3l-7.22 8.26 8.5 11.24h-6.65l-5.21-6.82-5.97 6.82H1.68l7.73-8.84L1.25 2.25h6.82l4.71 6.23 5.46-6.23Z"/></svg>',
        ];
    }
    if (str_contains($k, 'dribbble')) {
        return [
            'cls' => 'dock-instagram',
            'svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3.6 9h16.8M3.6 15h16.8M8.5 3.6a14 14 0 0 0 0 16.8M15.5 3.6a14 14 0 0 1 0 16.8"/></svg>',
        ];
    }

    return [
        'cls' => 'dock-web',
        'svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>',
    ];
}

/**
 * Render a colorful crisp tech badge (uploaded icon or recognizable vector/monogram icon).
 */
function mf_tech_badge_html(string $name, ?string $customIconPath = null): string
{
    $label = trim($name);
    if (!empty($customIconPath)) {
        return '<span class="mf-bento-ico" title="' . e($label) . '"><img src="' . e(asset_url($customIconPath)) . '" alt="' . e($label) . '"></span>';
    }

    $k = strtolower($label);
    $defs = [
        'python' => ['#3776AB', '#FFD43B', 'Py'],
        'php' => ['#777BB4', '#ffffff', 'php'],
        'javascript' => ['#F7DF1E', '#111827', 'JS'],
        'typescript' => ['#3178C6', '#ffffff', 'TS'],
        'sql' => ['#0284C7', '#ffffff', 'SQL'],
        'mysql' => ['#00758F', '#ffffff', 'SQL'],
        'rag' => ['#7C3AED', '#ffffff', 'RAG'],
        'retrieval' => ['#7C3AED', '#ffffff', 'RAG'],
        'langchain' => ['#10B981', '#ffffff', 'LC'],
        'agent' => ['#8B5CF6', '#ffffff', 'AI'],
        'gemini' => ['#3B82F6', '#ffffff', '✦'],
        'openai' => ['#111827', '#10B981', '◎'],
        'chatgpt' => ['#111827', '#10B981', '◎'],
        'llm' => ['#6366F1', '#ffffff', 'LLM'],
        'genai' => ['#8B5CF6', '#ffffff', 'Gen'],
        'tensorflow' => ['#FF6F00', '#ffffff', 'TF'],
        'pytorch' => ['#EE4C2C', '#ffffff', '🔥'],
        'scikit' => ['#F7931E', '#111827', 'sk'],
        'machine' => ['#EC4899', '#ffffff', 'ML'],
        'deep' => ['#F43F5E', '#ffffff', 'DL'],
        'numpy' => ['#013243', '#38BDF8', 'Np'],
        'pandas' => ['#150458', '#FACC15', 'Pd'],
        'data' => ['#0EA5E9', '#ffffff', '📊'],
        'flask' => ['#1E293B', '#ffffff', 'Fl'],
        'fastapi' => ['#009688', '#ffffff', '⚡'],
        'react' => ['#0F172A', '#38BDF8', '⚛'],
        'git' => ['#F05032', '#ffffff', 'Git'],
        'github' => ['#181717', '#ffffff', 'GH'],
        'vs code' => ['#007ACC', '#ffffff', 'VS'],
        'html' => ['#E34F26', '#ffffff', 'H5'],
        'css' => ['#1572B6', '#ffffff', 'C3'],
        'java' => ['#EA2D2E', '#ffffff', 'Jv'],
        'c++' => ['#00599C', '#ffffff', 'C++'],
    ];

    $bg = '#4f46e5';
    $fg = '#ffffff';
    $glyph = strtoupper(substr(preg_replace('/[^a-zA-Z0-9+]/', '', $label) ?: 'SK', 0, 3));
    foreach ($defs as $needle => $pair) {
        if (str_contains($k, $needle)) {
            [$bg, $fg, $glyph] = $pair;
            break;
        }
    }

    return '<span class="mf-bento-ico mf-bento-ico-badge" title="' . e($label) . '" style="background:' . e($bg) . ';color:' . e($fg) . ';">' . e($glyph) . '</span>';
}

/**
 * Bucket any user's dynamic skills cleanly across 5 numbered Tech Stack Bento cards (01..05).
 *
 * @param array<int, array<string, mixed>> $skills
 * @return array<int, array{num: string, key: string, title: string, skills: array<int, array<string, mixed>>}>
 */
function mf_bucket_skills_bento(array $skills): array
{
    $byCat = [];
    foreach ($skills as $sk) {
        $cat = trim((string)($sk['category'] ?? 'Technical')) ?: 'Technical';
        $byCat[$cat][] = $sk;
    }

    $buckets = [];
    $idx = 1;
    foreach ($byCat as $catName => $catList) {
        if ($idx <= 5) {
            $buckets[] = [
                'num' => str_pad((string)$idx, 2, '0', STR_PAD_LEFT),
                'key' => $catName,
                'title' => $catName,
                'skills' => $catList,
            ];
            $idx++;
        } else {
            // Merge overflow categories into card 05 cleanly
            $buckets[4]['skills'] = array_merge($buckets[4]['skills'], $catList);
        }
    }

    // Pad gracefully up to 5 Bento slots if user has fewer categories so the visual layout stays balanced
    $fallbackTitles = [
        'Programming Languages',
        'AI & Machine Learning',
        'Generative & Agentic AI',
        'Data & Databases',
        'Frameworks & Tools',
    ];
    while (count($buckets) < 5) {
        $num = str_pad((string)(count($buckets) + 1), 2, '0', STR_PAD_LEFT);
        $title = $fallbackTitles[count($buckets)] ?? ('Stack Area ' . $num);
        $buckets[] = [
            'num' => $num,
            'key' => 'all',
            'title' => $title,
            'skills' => array_slice($skills, 0, 4),
        ];
    }

    return $buckets;
}

/**
 * Render custom glowing 3D-style neon pedestal SVG artwork for "WHAT I DO." cards.
 */
function mf_do_artwork_svg(string $key): string
{
    if ($key === 'brain') {
        return '<svg viewBox="0 0 130 130" fill="none" aria-hidden="true">'
            . '<defs><radialGradient id="ped1" cx="50%" cy="50%" r="50%"><stop offset="0%" stop-color="#8b5cf6" stop-opacity="0.65"/><stop offset="100%" stop-color="#1e1b4b" stop-opacity="0"/></radialGradient></defs>'
            . '<ellipse cx="65" cy="108" rx="48" ry="11" fill="url(#ped1)"/>'
            . '<ellipse cx="65" cy="106" rx="40" ry="8" stroke="#a855f7" stroke-width="2" fill="#0f0a1e"/>'
            . '<ellipse cx="65" cy="60" rx="44" ry="18" stroke="#6366f1" stroke-width="1.2" opacity="0.55" transform="rotate(-14 65 60)"/>'
            . '<path d="M46 72c-10 0-16-8-16-18 0-8 5-14 11-16 2-9 10-15 19-15 4 0 8 1 11 4 3-3 7-4 11-4 9 0 17 6 19 15 6 2 11 8 11 16 0 10-6 18-16 18H46Z" fill="#1e1b4b" stroke="#c084fc" stroke-width="2.2"/>'
            . '<path d="M65 27v45M45 45c6 0 10 4 10 9M85 45c-6 0-10 4-10 9M48 61c5 0 9-3 9-7M82 61c-5 0-9-3-9-7" stroke="#38bdf8" stroke-width="2" stroke-linecap="round"/>'
            . '<circle cx="45" cy="45" r="2.6" fill="#38bdf8"/><circle cx="85" cy="45" r="2.6" fill="#c084fc"/><circle cx="65" cy="36" r="2.6" fill="#a78bfa"/>'
            . '</svg>';
    }
    if ($key === 'robot') {
        return '<svg viewBox="0 0 130 130" fill="none" aria-hidden="true">'
            . '<ellipse cx="65" cy="106" rx="40" ry="8" stroke="#a855f7" stroke-width="2" fill="#0f0a1e"/>'
            . '<line x1="65" y1="22" x2="65" y2="32" stroke="#c084fc" stroke-width="2.5"/>'
            . '<circle cx="65" cy="20" r="4" fill="#38bdf8"/>'
            . '<rect x="38" y="32" width="54" height="36" rx="14" fill="#1e1b4b" stroke="#c084fc" stroke-width="2"/>'
            . '<rect x="46" y="40" width="38" height="20" rx="8" fill="#090714"/>'
            . '<circle cx="57" cy="50" r="4.5" fill="#c084fc"/><circle cx="73" cy="50" r="4.5" fill="#38bdf8"/>'
            . '<rect x="44" y="72" width="42" height="28" rx="10" fill="#1e1b4b" stroke="#8b5cf6" stroke-width="2"/>'
            . '<rect x="82" y="64" width="26" height="20" rx="4" fill="#3b0764" stroke="#38bdf8" stroke-width="1.5"/>'
            . '<text x="88" y="78" fill="#38bdf8" font-family="monospace" font-size="10" font-weight="bold">AI</text>'
            . '</svg>';
    }
    if ($key === 'chart') {
        return '<svg viewBox="0 0 130 130" fill="none" aria-hidden="true">'
            . '<ellipse cx="65" cy="106" rx="40" ry="8" stroke="#a855f7" stroke-width="2" fill="#0f0a1e"/>'
            . '<rect x="30" y="72" width="14" height="26" rx="3" fill="#6366f1"/>'
            . '<rect x="49" y="58" width="14" height="40" rx="3" fill="#8b5cf6"/>'
            . '<rect x="68" y="44" width="14" height="54" rx="3" fill="#a855f7"/>'
            . '<rect x="87" y="32" width="14" height="66" rx="3" fill="#c084fc"/>'
            . '<polyline points="35,62 55,48 75,38 96,22" stroke="#38bdf8" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>'
            . '<circle cx="35" cy="62" r="3" fill="#fff"/><circle cx="55" cy="48" r="3" fill="#fff"/><circle cx="75" cy="38" r="3" fill="#fff"/><circle cx="96" cy="22" r="3.5" fill="#38bdf8"/>'
            . '</svg>';
    }
    return '<svg viewBox="0 0 130 130" fill="none" aria-hidden="true">'
        . '<ellipse cx="65" cy="106" rx="40" ry="8" stroke="#a855f7" stroke-width="2" fill="#0f0a1e"/>'
        . '<g transform="rotate(-8 65 65)">'
        . '<rect x="30" y="28" width="70" height="46" rx="6" fill="#0f0a1e" stroke="#c084fc" stroke-width="2"/>'
        . '<text x="46" y="57" fill="#a78bfa" font-family="monospace" font-size="18" font-weight="bold">&lt;/&gt;</text>'
        . '<polygon points="30,74 100,74 112,92 18,92" fill="#4c1d95" stroke="#8b5cf6" stroke-width="1.5"/>'
        . '</g></svg>';
}

/**
 * Build 4 glowing Bento expertise cards for "WHAT I DO." from real DB skills & roles.
 *
 * @return array<int, array{num:string, title:string, desc:string, filterKey:string, artwork:string, badges:array, extra:int}>
 */
function mf_what_expertise_cards(array $skills, array $typingRoles): array
{
    $byCat = [];
    foreach ($skills as $sk) {
        $cat = trim((string)($sk['category'] ?? 'Technical')) ?: 'Technical';
        $byCat[$cat][] = $sk;
    }

    $defaults = [
        [
            'title' => 'AI & Machine Learning',
            'desc' => 'Building smart models and data-driven solutions to solve real-world problems.',
            'artwork' => 'brain',
            'keywords' => ['machine', 'ai', 'ml', 'tensor', 'scikit', 'pytorch', 'python', 'deep'],
        ],
        [
            'title' => 'Generative AI & Agentic AI',
            'desc' => 'Exploring the next frontier with LLMs, RAG and intelligent autonomous agents.',
            'artwork' => 'robot',
            'keywords' => ['gen', 'rag', 'llm', 'agent', 'langchain', 'openai', 'mcp', 'prompt'],
        ],
        [
            'title' => 'Data Science & Analytics',
            'desc' => 'Turning data into insights with advanced analytics, SQL and visualization.',
            'artwork' => 'chart',
            'keywords' => ['data', 'pandas', 'numpy', 'sql', 'analytics', 'matplotlib', 'power', 'excel'],
        ],
        [
            'title' => 'Full Stack Development',
            'desc' => 'Building modern, scalable and responsive web applications and APIs.',
            'artwork' => 'laptop',
            'keywords' => ['web', 'php', 'js', 'javascript', 'react', 'next', 'html', 'css', 'flask', 'fastapi', 'front', 'back'],
        ],
    ];

    $catNames = array_keys($byCat);
    $cards = [];
    foreach ($defaults as $i => $def) {
        $matched = [];
        foreach ($skills as $sk) {
            $hay = strtolower(($sk['name'] ?? '') . ' ' . ($sk['category'] ?? ''));
            foreach ($def['keywords'] as $kw) {
                if (str_contains($hay, $kw)) {
                    $matched[] = $sk;
                    break;
                }
            }
        }
        $filterKey = 'all';
        if (!empty($matched)) {
            $filterKey = trim((string)($matched[0]['category'] ?? 'all')) ?: 'all';
        } elseif (isset($catNames[$i])) {
            $filterKey = $catNames[$i];
            $matched = $byCat[$filterKey];
        }
        if (empty($matched)) {
            $matched = array_slice($skills, $i * 2, 3);
            if (empty($matched)) {
                $matched = array_slice($skills, 0, 3);
            }
        }

        // Prefer role/category naming if user's portfolio isn't AI-focused (e.g. brand new registered user)
        $cardTitle = $def['title'];
        if (count($skills) <= 4 && isset($typingRoles[$i]) && trim((string)$typingRoles[$i]) !== '') {
            $cardTitle = trim((string)$typingRoles[$i]);
        }

        $cards[] = [
            'num' => str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) . ' /',
            'title' => $cardTitle,
            'desc' => $def['desc'],
            'filterKey' => $filterKey,
            'artwork' => $def['artwork'],
            'badges' => array_slice($matched, 0, 3),
            'extra' => max(0, count($matched) - 3),
        ];
    }

    return $cards;
}

/**
 * Sort experiences from bottom-to-top chronologically (latest/Present first at top, oldest at bottom).
 * Falls back to reversing DB display order when explicit year/month ranges aren't present.
 *
 * @param array<int, array<string, mixed>> $experiences
 * @return array<int, array<string, mixed>>
 */
function mf_sort_experiences_bottom_to_top(array $experiences): array
{
    if (count($experiences) <= 1) {
        return $experiences;
    }

    $monthMap = [
        'jan' => 1, 'january' => 1, 'feb' => 2, 'february' => 2, 'mar' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4, 'may' => 5, 'jun' => 6, 'june' => 6, 'jul' => 7, 'july' => 7,
        'aug' => 8, 'august' => 8, 'sep' => 9, 'sept' => 9, 'september' => 9,
        'oct' => 10, 'october' => 10, 'nov' => 11, 'november' => 11, 'dec' => 12, 'december' => 12,
    ];

    $scoreDuration = static function (array $exp, int $origIdx) use ($monthMap): array {
        $dur = strtolower(trim((string)($exp['duration'] ?? '')));
        $isPresent = (bool)preg_match('/\b(present|current|now|ongoing|till\s*date)\b/i', $dur);
        $maxYm = 0;
        $minYm = PHP_INT_MAX;

        if (preg_match_all('/(?:([a-z]{3,9})\s*[\.,\-]*\s*)?(20\d{2}|19\d{2})/i', $dur, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $yr = (int)$hit[2];
                $moStr = strtolower(trim((string)($hit[1] ?? '')));
                $mo = $monthMap[$moStr] ?? 12;
                $ym = ($yr * 100) + $mo;
                if ($ym > $maxYm) {
                    $maxYm = $ym;
                }
                if ($ym < $minYm) {
                    $minYm = $ym;
                }
            }
        }
        if ($minYm === PHP_INT_MAX) {
            $minYm = 0;
        }
        if ($isPresent) {
            $maxYm = 999900 + (int)($maxYm > 0 ? ($maxYm % 10000) : 0);
        }
        return [$maxYm, $minYm, $origIdx];
    };

    $indexed = [];
    foreach (array_values($experiences) as $idx => $exp) {
        [$score, $startScore, $origIdx] = $scoreDuration($exp, $idx);
        $indexed[] = ['score' => $score, 'start' => $startScore, 'idx' => $origIdx, 'row' => $exp];
    }

    usort($indexed, static function (array $a, array $b): int {
        if ($a['score'] !== $b['score']) {
            return $b['score'] <=> $a['score'];
        }
        if ($a['start'] !== $b['start']) {
            return $b['start'] <=> $a['start'];
        }
        return $b['idx'] <=> $a['idx'];
    });

    return array_column($indexed, 'row');
}
