<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(0);

date_default_timezone_set('Asia/Kolkata');

ob_start();
ob_clean();
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/GoogleSheets.php';

// ── Helpers ───────────────────────────────────────────────────────────────────

function apiError(int $httpCode, string $message): never
{
    http_response_code($httpCode);
    ob_clean();
    echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function apiInput(string $key, string $default = ''): string
{
    static $jsonBody = null;
    if ($jsonBody === null) {
        $raw      = file_get_contents('php://input');
        $jsonBody = $raw ? (json_decode($raw, true) ?? []) : [];
    }
    return trim($_POST[$key] ?? $_GET[$key] ?? (string) ($jsonBody[$key] ?? '') ?: $default);
}

/**
 * Convert a checkedCols array into the labelled display block.
 * Used by both the live pipeline path and the old-data path.
 *
 * @param array $checkedCols [ internalKey => ['pass'=>bool,'col'=>str,'skip'=>bool,'manual'=>bool] ]
 * @param array $labelMap    [ internalKey => displayLabel ]
 */
function buildOutputBlock(array $checkedCols, array $labelMap): array
{
    $checked = [];
    $unchecked = [];
    
    foreach ($labelMap as $internalKey => $displayLabel) {
        $col = $checkedCols[$internalKey] ?? null;
        if ($col === null) continue;

        $isSkipped = !empty($col['skip']);
        $isPassed  = $isSkipped ? false : (bool) $col['pass'];

        if ($isPassed) {
            $checked[] = $displayLabel;
        } else {
            $unchecked[] = $displayLabel;
        }
    }
    
    return [
        'checked'   => $checked,
        'unchecked' => $unchecked,
    ];
}

/**
 * Process a single sheet type and return results
 */
function processSheet(string $sheetName, string $clientName, string $clientUrl, array $processFileMap, array $labelMaps): ?array
{
    $processFile = $processFileMap[$sheetName] ?? null;
    if (!$processFile || !is_file($processFile)) {
        return null;
    }

    $_POST['client_name'] = $clientName;
    $_POST['client_url']  = $clientUrl;

    ob_start();
    require $processFile;
    $raw = ob_get_clean();

    $data = json_decode($raw, true);

    if (!$data || !isset($data['success']) || !$data['success']) {
        return null;
    }

    $labelMap    = $labelMaps[$sheetName] ?? [];
    $checkedCols = $data['checked_cols'] ?? [];

    $checked   = [];
    $unchecked = [];

    foreach ($labelMap as $internalKey => $displayLabel) {
        $col = $checkedCols[$internalKey] ?? null;
        if ($col === null) continue;
        
        $isSkipped = !empty($col['skip']);
        $isPassed  = $isSkipped ? false : (bool) $col['pass'];
        
        if ($isPassed) {
            $checked[] = $displayLabel;
        } else {
            $unchecked[] = $displayLabel;
        }
    }

    return [
        'sheet'      => $sheetName,
        'row_index'  => $data['row_index'] ?? null,
        'checked'    => $checked,
        'unchecked'  => $unchecked,
        'total_checked' => count($checked),
        'total_unchecked' => count($unchecked),
    ];
}

// ── Optional API-key auth ─────────────────────────────────────────────────────
$requiredKey = (string) env('API_KEY', '');
if ($requiredKey !== '') {
    $authHeader  = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $bearerToken = '';
    if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
        $bearerToken = trim($m[1]);
    }
    $providedKey = $bearerToken ?: apiInput('api_key');
    if (!hash_equals($requiredKey, $providedKey)) {
        apiError(401, 'Unauthorized: invalid or missing API key.');
    }
}

// ── Read inputs ───────────────────────────────────────────────────────────────
$clientName = apiInput('client_name');
$clientUrl  = apiInput('client_url') ?: apiInput('domain');
$sheetName  = apiInput('sheet_name');
$sheetSelect = filter_var(apiInput('sheet_select', 'false'), FILTER_VALIDATE_BOOLEAN);
$fetchOld   = filter_var(apiInput('old', 'false'), FILTER_VALIDATE_BOOLEAN);

if ($clientName === '') apiError(400, 'Missing required parameter: client_name');
if ($clientUrl  === '') apiError(400, 'Missing required parameter: client_url (or domain)');

// ── Sheet resolution ──────────────────────────────────────────────────────────
$sheetWebsite = (string) env('SHEET_NAME_WEBSITE', 'Website');
$sheetBlog    = (string) env('SHEET_NAME_BLOG',    'Blog');
$sheetLp      = (string) env('SHEET_NAME_LP',      'Landing Page');

$sheetAliases = [
    strtolower($sheetWebsite) => $sheetWebsite,
    'website'                 => $sheetWebsite,
    'web'                     => $sheetWebsite,
    strtolower($sheetBlog)    => $sheetBlog,
    'blog'                    => $sheetBlog,
    strtolower($sheetLp)      => $sheetLp,
    'landing page'            => $sheetLp,
    'lp'                      => $sheetLp,
    'landingpage'             => $sheetLp,
];

// Check for sheet_select parameter
if ($sheetSelect && $sheetName === '') {
    // Execute all sheets
    $allSheets = [$sheetWebsite, $sheetBlog, $sheetLp];
    
    $processFileMap = [
        $sheetWebsite => __DIR__ . '/process.php',
        $sheetBlog    => __DIR__ . '/process_blog.php',
        $sheetLp      => __DIR__ . '/process_lp.php',
    ];
    
    $labelMaps = [
        $sheetWebsite => [
            'url_no_www'        => 'Url (no multiple urls, open with www.)',
            'website_speed'     => 'Website Speed (70)',
            'footer_quicklinks' => 'Footer (Quicklinks section to be made)',
            'fav_icon'          => 'Fav icon & site name should be in site',
            'testimonials'      => 'Testimonials on home page',
            'service_page'      => 'Service page Posted Date',
            'blog_section'      => 'Blog Section in Home',
            'images'            => 'Image (alt tag, webp, resolution, compressed, area defined for image)',
            'social_media'      => 'Social Media Links',
            'mobile_responsive' => 'Mobile Responsive',
            'address'           => 'Address (before adding to be verified by SEO)',
            'no_ext_link'       => 'No External Link in Footer (if denied by client then add no follow link)',
            'table_responsive'  => 'Table Responsive',
            'content_justified' => 'Content Justified (Text Justified)',
            'cta'               => 'CTA',
            'form'              => 'Form (Define Class, Id or Make a Thank you Page)',
            'ga_gtm_og'         => 'GA, GTM, OG Tags',
            'using_theme'       => 'Using Theme (Remove Page, Remove Image, Remove Category)',
            'plugins'           => 'Add Plugin (RankMath, Yoast SEO, Elementor, Classic Editor, Table of Content, No Follow External)',
        ],
        $sheetBlog => [
            'menu_silo'       => 'Menu & URL SILO',
            'blog_img_scroll' => 'Blog Image Visible in One Scroll',
            'medical_review'  => 'Medical Review & Author Section in Blog',
            'date_comment'    => 'Date Posted & Comment Section in Blog',
            'blog_sidebar'    => 'Blog Sidebar (Freeze – SEO, Category, Form)',
            'blog_cta'        => 'CTA in Blog (>1 – Call & WhatsApp)',
            'blog_form'       => 'Form in Blog (Class/ID/Thank You Page, Scroll Popup, Sidebar Freeze)',
            'blog_pagination' => 'Blog HomePage – Pagination is Must',
            'blog_plugins'    => 'Plugins (RankMath/Yoast, Classic Editor, TOC, No-Follow External)',
        ],
        $sheetLp => [
            'gtm'            => 'GTM',
            'forms'          => 'Forms',
            'calls_whatsapp' => 'Calls / WhatsApp',
            'doctor_profile' => 'Doctor/Clinic Profile (Services, Experience, No of surgeries, No of Happy Patients)',
            'service_page'   => 'IF Service Page (Include Doctor Profile Section)',
            'testimonials'   => 'Testimonial / Videos',
            'faqs'           => 'FAQs',
            'content'        => 'Content (Speciality + Location in Heading)',
            'mobile_speed'   => 'Minimum Mobile Speed 70',
        ],
    ];
    
    $results = [];
    $totalChecked = 0;
    $totalUnchecked = 0;
    
    foreach ($allSheets as $sheet) {
        $result = processSheet($sheet, $clientName, $clientUrl, $processFileMap, $labelMaps);
        if ($result) {
            $totalChecked += $result['total_checked'];
            $totalUnchecked += $result['total_unchecked'];
            $results[$sheet] = [
                'row_index' => $result['row_index'],
                'checked' => $result['checked'],
                'unchecked' => $result['unchecked'],
                'total_checked' => $result['total_checked'],
                'total_unchecked' => $result['total_unchecked']
            ];
        }
    }
    
    if (empty($results)) {
        apiError(500, 'No sheets could be processed successfully');
    }
    
    $output = [
        'success'    => true,
        'message'    => 'All sheets processed successfully',
        'client'     => $clientName,
        'websiteUrl' => $clientUrl,
        'total_sheets_processed' => count($results),
        'total_checked_items' => $totalChecked,
        'total_unchecked_items' => $totalUnchecked,
        'results'    => $results,
    ];
    
    ob_clean();
    echo json_encode($output, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Regular flow - require sheet_name for non-select mode
if ($sheetName === '') {
    apiError(400, 'Missing required parameter: sheet_name (or set sheet_select=true to process all sheets)');
}

$canonicalSheet = $sheetAliases[strtolower($sheetName)] ?? null;
if ($canonicalSheet === null) {
    apiError(400, "Unknown sheet_name '$sheetName'. Accepted: Website, Blog, Landing Page (aliases: web, lp).");
}

$processFileMap = [
    $sheetWebsite => __DIR__ . '/process.php',
    $sheetBlog    => __DIR__ . '/process_blog.php',
    $sheetLp      => __DIR__ . '/process_lp.php',
];

$processFile = $processFileMap[$canonicalSheet];
if (!is_file($processFile)) {
    apiError(500, "Process file not found for sheet '$canonicalSheet'.");
}

// ── Human-readable label maps (internal key → display label) ─────────────────
$labelMaps = [

    $sheetWebsite => [
        'url_no_www'        => 'Url (no multiple urls, open with www.)',
        'website_speed'     => 'Website Speed (70)',
        'footer_quicklinks' => 'Footer (Quicklinks section to be made)',
        'fav_icon'          => 'Fav icon & site name should be in site',
        'testimonials'      => 'Testimonials on home page',
        'service_page'      => 'Service page Posted Date',
        'blog_section'      => 'Blog Section in Home',
        'images'            => 'Image (alt tag, webp, resolution, compressed, area defined for image)',
        'social_media'      => 'Social Media Links',
        'mobile_responsive' => 'Mobile Responsive',
        'address'           => 'Address (before adding to be verified by SEO)',
        'no_ext_link'       => 'No External Link in Footer (if denied by client then add no follow link)',
        'table_responsive'  => 'Table Responsive',
        'content_justified' => 'Content Justified (Text Justified)',
        'cta'               => 'CTA',
        'form'              => 'Form (Define Class, Id or Make a Thank you Page)',
        'ga_gtm_og'         => 'GA, GTM, OG Tags',
        'using_theme'       => 'Using Theme (Remove Page, Remove Image, Remove Category)',
        'plugins'           => 'Add Plugin (RankMath, Yoast SEO, Elementor, Classic Editor, Table of Content, No Follow External)',
    ],

    $sheetBlog => [
        'menu_silo'       => 'Menu & URL SILO',
        'blog_img_scroll' => 'Blog Image Visible in One Scroll',
        'medical_review'  => 'Medical Review & Author Section in Blog',
        'date_comment'    => 'Date Posted & Comment Section in Blog',
        'blog_sidebar'    => 'Blog Sidebar (Freeze – SEO, Category, Form)',
        'blog_cta'        => 'CTA in Blog (>1 – Call & WhatsApp)',
        'blog_form'       => 'Form in Blog (Class/ID/Thank You Page, Scroll Popup, Sidebar Freeze)',
        'blog_pagination' => 'Blog HomePage – Pagination is Must',
        'blog_plugins'    => 'Plugins (RankMath/Yoast, Classic Editor, TOC, No-Follow External)',
    ],

    $sheetLp => [
        'gtm'            => 'GTM',
        'forms'          => 'Forms',
        'calls_whatsapp' => 'Calls / WhatsApp',
        'doctor_profile' => 'Doctor/Clinic Profile (Services, Experience, No of surgeries, No of Happy Patients)',
        'service_page'   => 'IF Service Page (Include Doctor Profile Section)',
        'testimonials'   => 'Testimonial / Videos',
        'faqs'           => 'FAQs',
        'content'        => 'Content (Speciality + Location in Heading)',
        'mobile_speed'   => 'Minimum Mobile Speed 70',
    ],
];

// ── Column-index → internal-key maps (0-based, mirrors sheet column order) ────
// Col A=0, B=1, C=2, data starts at D=3.
// skip / manual flags are needed to correctly rebuild the output block.
$colIndexMaps = [

    $sheetWebsite => [
        3  => ['key' => 'url_no_www',       'col' => 'D', 'skip' => false, 'manual' => false],
        4  => ['key' => 'website_speed',     'col' => 'E', 'skip' => false, 'manual' => false],
        5  => ['key' => 'footer_quicklinks', 'col' => 'F', 'skip' => false, 'manual' => false],
        6  => ['key' => 'fav_icon',          'col' => 'G', 'skip' => false, 'manual' => false],
        7  => ['key' => 'testimonials',      'col' => 'H', 'skip' => false, 'manual' => false],
        8  => ['key' => 'service_page',      'col' => 'I', 'skip' => false, 'manual' => false],
        9  => ['key' => 'blog_section',      'col' => 'J', 'skip' => false, 'manual' => false],
        10 => ['key' => 'images',            'col' => 'K', 'skip' => false, 'manual' => false],
        11 => ['key' => 'social_media',      'col' => 'L', 'skip' => false, 'manual' => false],
        12 => ['key' => 'mobile_responsive', 'col' => 'M', 'skip' => false, 'manual' => false],
        13 => ['key' => 'address',           'col' => 'N', 'skip' => false, 'manual' => false],
        14 => ['key' => 'no_ext_link',       'col' => 'O', 'skip' => false, 'manual' => false],
        15 => ['key' => 'table_responsive',  'col' => 'P', 'skip' => false, 'manual' => false],
        16 => ['key' => 'content_justified', 'col' => 'Q', 'skip' => false, 'manual' => false],
        17 => ['key' => 'cta',               'col' => 'R', 'skip' => false, 'manual' => false],
        18 => ['key' => 'form',              'col' => 'S', 'skip' => false, 'manual' => false],
        19 => ['key' => 'ga_gtm_og',         'col' => 'T', 'skip' => false, 'manual' => false],
        20 => ['key' => 'using_theme',       'col' => 'U', 'skip' => true,  'manual' => false],
        21 => ['key' => 'plugins',           'col' => 'V', 'skip' => false, 'manual' => false],
    ],

    $sheetBlog => [
        3  => ['key' => 'menu_silo',       'col' => 'D', 'skip' => false, 'manual' => false],
        4  => ['key' => 'blog_img_scroll', 'col' => 'E', 'skip' => false, 'manual' => true],
        5  => ['key' => 'medical_review',  'col' => 'F', 'skip' => false, 'manual' => true],
        6  => ['key' => 'date_comment',    'col' => 'G', 'skip' => false, 'manual' => true],
        7  => ['key' => 'blog_sidebar',    'col' => 'H', 'skip' => false, 'manual' => true],
        8  => ['key' => 'blog_cta',        'col' => 'I', 'skip' => false, 'manual' => true],
        9  => ['key' => 'blog_form',       'col' => 'J', 'skip' => false, 'manual' => true],
        10 => ['key' => 'blog_pagination', 'col' => 'K', 'skip' => false, 'manual' => true],
        11 => ['key' => 'blog_plugins',    'col' => 'L', 'skip' => false, 'manual' => true],
    ],

    $sheetLp => [
        3  => ['key' => 'gtm',            'col' => 'D', 'skip' => false, 'manual' => false],
        4  => ['key' => 'forms',          'col' => 'E', 'skip' => false, 'manual' => false],
        5  => ['key' => 'calls_whatsapp', 'col' => 'F', 'skip' => false, 'manual' => false],
        6  => ['key' => 'doctor_profile', 'col' => 'G', 'skip' => false, 'manual' => true],
        7  => ['key' => 'service_page',   'col' => 'H', 'skip' => false, 'manual' => true],
        8  => ['key' => 'testimonials',   'col' => 'I', 'skip' => false, 'manual' => false],
        9  => ['key' => 'faqs',           'col' => 'J', 'skip' => false, 'manual' => false],
        10 => ['key' => 'content',        'col' => 'K', 'skip' => false, 'manual' => true],
        11 => ['key' => 'mobile_speed',   'col' => 'L', 'skip' => false, 'manual' => false],
    ],
];

// ─────────────────────────────────────────────────────────────────────────────
// MODE: old=true  →  read existing sheet rows, group by date
// ─────────────────────────────────────────────────────────────────────────────
if ($fetchOld) {

    $spreadsheetId   = (string) env('SPREADSHEET_ID', '');
    $credentialsFile = __DIR__ . '/' . env('CREDENTIALS_FILE', 'credentials.json');

    if (!$spreadsheetId) apiError(500, 'SPREADSHEET_ID is not set in .env');

    try {
        $sheets = new GoogleSheets($spreadsheetId, $credentialsFile);
    } catch (Throwable $e) {
        apiError(500, 'Sheets connection failed: ' . $e->getMessage());
    }

    $colMap     = $colIndexMaps[$canonicalSheet];
    $lastColLtr = $colMap[max(array_keys($colMap))]['col'];   // e.g. 'V' for Website
    $rows       = $sheets->readRange($canonicalSheet . '!A:' . $lastColLtr);

    $labelMap  = $labelMaps[$canonicalSheet];
    $normalise = static fn(string $u): string => strtolower(rtrim($u, '/'));
    $targetUrl = $normalise($clientUrl);

    // Group matched rows by date (col A)
    $grouped = [];

    foreach ($rows as $rowNum => $row) {
        $rowUrl = $normalise($row[2] ?? '');
        if ($rowUrl !== $targetUrl) continue;

        $date          = trim($row[0] ?? '');
        $rowClient     = trim($row[1] ?? '');
        $sheetRowIndex = $rowNum + 1;   // Sheets API is 0-based; sheet rows are 1-based

        // Rebuild checkedCols from raw TRUE/FALSE cell values
        $checkedCols = [];
        foreach ($colMap as $colIdx => $meta) {
            $rawVal = strtoupper(trim($row[$colIdx] ?? ''));
            $checkedCols[$meta['key']] = [
                'pass'   => ($rawVal === 'TRUE' || $rawVal === '1'),
                'col'    => $meta['col'],
                'skip'   => $meta['skip'],
                'manual' => $meta['manual'],
            ];
        }

        $entry = [
            'row_index' => $sheetRowIndex,
            'client'    => $rowClient,
        ] + buildOutputBlock($checkedCols, $labelMap);

        $grouped[$date][] = $entry;
    }

    ob_clean();
    echo json_encode([
        'success'    => true,
        'client'     => $clientName,
        'websiteUrl' => $clientUrl,
        'sheet'      => $canonicalSheet,
        'total'      => array_sum(array_map('count', $grouped)),
        'history'    => $grouped,   // keyed by date, each value is array of entries
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// MODE: old=false (default)  →  run full SEO check pipeline for single sheet
// ─────────────────────────────────────────────────────────────────────────────
$_POST['client_name'] = $clientName;
$_POST['client_url']  = $clientUrl;

ob_start();
require $processFile;
$raw = ob_get_clean();

$data = json_decode($raw, true);

if (!$data || !isset($data['success'])) {
    ob_clean();
    echo $raw;
    exit;
}

if (!$data['success']) {
    ob_clean();
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

$labelMap    = $labelMaps[$canonicalSheet] ?? [];
$checkedCols = $data['checked_cols'] ?? [];

$checked   = [];
$unchecked = [];

foreach ($labelMap as $internalKey => $displayLabel) {
    $col = $checkedCols[$internalKey] ?? null;
    if ($col === null) continue;
    
    $isSkipped = !empty($col['skip']);
    $isPassed  = $isSkipped ? false : (bool) $col['pass'];
    
    if ($isPassed) {
        $checked[] = $displayLabel;
    } else {
        $unchecked[] = $displayLabel;
    }
}

$output = [
    'success'    => true,
    'message'    => 'Data inserted successfully',
    'client'     => $clientName,
    'websiteUrl' => $clientUrl,
    'sheet'      => $canonicalSheet,
    'row_index'  => $data['row_index'] ?? null,
    'checked'    => $checked,
    'unchecked'  => $unchecked,
];

ob_clean();
echo json_encode($output, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);