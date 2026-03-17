<?php
/**
 * process_blog.php
 * Blog sheet check pipeline.
 * All sensitive config is loaded from .env via env.php.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(0);
ob_start();

set_time_limit(300);

ob_clean();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/GoogleSheets.php';
require_once __DIR__ . '/Checker.php';

// ── Config (all from .env) ────────────────────────────────────────────────────
$spreadsheetId   = (string) env('SPREADSHEET_ID', '');
$sheetName       = (string) env('SHEET_NAME_BLOG', 'Blog');
$credentialsFile = __DIR__ . '/' . env('CREDENTIALS_FILE', 'credentials.json');

if (!$spreadsheetId) {
    ob_clean();
    echo json_encode(['success' => false, 'error' => 'SPREADSHEET_ID is not set in .env']);
    exit;
}

// ── Column map ────────────────────────────────────────────────────────────────
$blogColumnMap = [
    'menu_silo'       => ['col' => 'D', 'label' => 'Menu & URL SILO',                                                         'method' => 'checkBlogSilo'],
    'blog_img_scroll' => ['col' => 'E', 'label' => 'Blog Image Visible in One Scroll',                                        'manual' => true],
    'medical_review'  => ['col' => 'F', 'label' => 'Medical Review & Author Section in Blog',                                 'manual' => true],
    'date_comment'    => ['col' => 'G', 'label' => 'Date Posted & Comment Section in Blog',                                   'manual' => true],
    'blog_sidebar'    => ['col' => 'H', 'label' => 'Blog Sidebar (Freeze – SEO, Category, Form)',                             'manual' => true],
    'blog_cta'        => ['col' => 'I', 'label' => 'CTA in Blog (>1 – Call & WhatsApp)',                                      'manual' => true],
    'blog_form'       => ['col' => 'J', 'label' => 'Form in Blog (Class/ID/Thank You Page, Scroll Popup, Sidebar Freeze)',    'manual' => true],
    'blog_pagination' => ['col' => 'K', 'label' => 'Blog HomePage – Pagination is Must',                                      'manual' => true],
    'blog_plugins'    => ['col' => 'L', 'label' => 'Plugins (RankMath/Yoast, Classic Editor, TOC, No-Follow External)',       'manual' => true],
];

// ── Helpers ───────────────────────────────────────────────────────────────────
function blogTestUrl(string $url): bool
{
    foreach ([true, false] as $headOnly) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_NOBODY         => $headOnly,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (SEO-Checker/3.0)',
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 400) return true;
        if ($code === 0 && $headOnly)    continue;
        if ($code === 405 && $headOnly)  continue;
        break;
    }
    return false;
}

function blogMakeWwwVariants(string $url): array
{
    return [
        preg_replace('#^(https?://)(?!www\.)#i', '$1www.', $url),
        preg_replace('#^(https?://)www\.#i', '$1', $url),
    ];
}

/**
 * Check Menu & URL SILO:
 * Fetch the blog/listing page, collect all internal links,
 * and verify every blog post link starts with the same base path as the input URL.
 */
function checkBlogSilo(string $baseUrl): array
{
    $parsed   = parse_url($baseUrl);
    $scheme   = $parsed['scheme'] ?? 'https';
    $host     = $parsed['host']   ?? '';
    $basePath = rtrim($parsed['path'] ?? '', '/');

    if (!$host || !$basePath) {
        return ['pass' => false, 'detail' => 'Could not parse URL path for SILO check.', 'log' => '[WARN] SILO check — invalid URL.'];
    }

    $ch = curl_init($baseUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (SEO-Checker/3.0)',
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    if (!$html) {
        return ['pass' => false, 'detail' => 'Could not fetch page for SILO check.', 'log' => '[WARN] SILO — page not fetched.'];
    }

    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xp    = new DOMXPath($dom);
    $links = $xp->query('//a[@href]');

    if (!$links || $links->length === 0) {
        return ['pass' => false, 'detail' => 'No links found on page.', 'log' => '[WARN] SILO — no links found.'];
    }

    $internalLinks  = [];
    $violatingLinks = [];

    foreach ($links as $link) {
        $href = trim($link->getAttribute('href'));
        if (!$href || $href === '#' || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) continue;

        if (str_starts_with($href, '/')) {
            $href = $scheme . '://' . $host . $href;
        } elseif (!preg_match('#^https?://#i', $href)) {
            continue;
        }

        $hrefParsed = parse_url($href);
        $hrefHost   = $hrefParsed['host'] ?? '';
        $hrefPath   = $hrefParsed['path'] ?? '/';

        if (strcasecmp(rtrim($hrefHost, 'www.'), ltrim($host, 'www.')) !== 0) continue;
        if (strlen($hrefPath) <= 1) continue;

        $internalLinks[] = $href;

        if (!str_starts_with($hrefPath, $basePath . '/') && rtrim($hrefPath, '/') !== $basePath) {
            $violatingLinks[] = $hrefPath;
        }
    }

    if (empty($internalLinks)) {
        return ['pass' => false, 'detail' => 'No internal links found to validate SILO.', 'log' => '[WARN] SILO — no internal links.'];
    }

    $violatingLinks = array_unique(array_slice($violatingLinks, 0, 10));
    $pass           = empty($violatingLinks);
    $detail         = $pass
        ? 'All ' . count($internalLinks) . " internal links follow the SILO path ($basePath/*)."
        : count($violatingLinks) . ' link(s) break SILO structure: ' . implode(', ', $violatingLinks);
    $log = '[' . ($pass ? 'OK' : 'WARN') . "] Menu & URL SILO — $detail";

    return ['pass' => $pass, 'detail' => $detail, 'log' => $log];
}

// ── Input ─────────────────────────────────────────────────────────────────────
$logs   = [];
$output = ['success' => false, 'logs' => &$logs];

$clientName = trim($_POST['client_name'] ?? '');
$clientUrl  = trim($_POST['client_url']  ?? '');

if (!$clientName || !$clientUrl) {
    $logs[] = '[ERR] client_name and client_url are required.';
    ob_clean(); echo json_encode($output); exit;
}

if (!preg_match('#^https?://#i', $clientUrl)) $clientUrl = 'https://' . $clientUrl;
$clientUrl = rtrim($clientUrl, '/') . '/';
$logs[]    = "[OK] Input — Name: $clientName | URL: $clientUrl";

// ── Connect to Google Sheets ──────────────────────────────────────────────────
try {
    $sheets = new GoogleSheets($spreadsheetId, $credentialsFile);
    $logs[] = '[OK] Connected to Google Sheets API (Blog sheet).';
} catch (Exception $e) {
    $logs[] = '[ERR] Sheets connection failed: ' . $e->getMessage();
    ob_clean(); echo json_encode($output); exit;
}

// ── Step 1 : Always create a new row ──────────────────────────────────────────────
$rowIndex = null;
$isNew    = true;

$logs[]  = '[OK] Inserting new Blog row.';
$rowData = [date('j F Y g:i A'), $clientName, $clientUrl];
for ($i = 0; $i < 9; $i++) $rowData[] = false;

$appendResp = $sheets->appendRow($sheetName . '!A:L', $rowData);
if (!empty($appendResp['updates']['updatedRange'])) {
    preg_match('/!A(\\d+)/', $appendResp['updates']['updatedRange'], $m);
    $rowIndex = (int)($m[1] ?? 0);
    $logs[]   = "[OK] New Blog row created at row $rowIndex.";
} else {
    $logs[] = '[WARN] Blog append response unexpected: ' . json_encode($appendResp);
}

// ── Step 2 : Apply formatting D–L ─────────────────────────────────────────────────────────────────────────────
if ($rowIndex) {
    try {
        $sheetId = $sheets->getSheetId($sheetName);
        $fmtResp = $sheets->applyRowFormatting($sheetId, $rowIndex - 1, 3, 12, 12);
        if (isset($fmtResp['replies'])) {
            $logs[] = '[OK] Checkboxes (D–L) + Times New Roman + Center alignment applied to Blog row.';
        } else {
            $logs[] = '[WARN] Blog formatting: ' . json_encode($fmtResp);
        }
    } catch (Exception $e) {
        $logs[] = '[WARN] Blog formatting failed: ' . $e->getMessage();
    }
}

// ── Step 3 : Run automated checks ────────────────────────────────────────────
$logs[] = '[OK] Running Blog automated checks...';

$checkResults = [];

foreach ($blogColumnMap as $key => $cfg) {
    if (!empty($cfg['manual'])) {
        $checkResults[$key] = [
            'pass'   => false,
            'detail' => 'Manual check — please tick when verified.',
            'log'    => '[INFO] ' . $cfg['label'] . ' — manual entry.',
        ];
        continue;
    }

    if ($key === 'menu_silo') {
        try {
            $result = checkBlogSilo($clientUrl);
            $checkResults[$key] = $result;
            $logs[] = $result['log'];
        } catch (Throwable $e) {
            $checkResults[$key] = ['pass' => false, 'detail' => 'Error: ' . $e->getMessage(), 'log' => '[ERR] SILO: ' . $e->getMessage()];
            $logs[] = '[ERR] SILO: ' . $e->getMessage();
        }
    }
}

// ── Step 4 : Batch write all values to sheet ─────────────────────────────────
if ($rowIndex) {
    $batchData = [];
    foreach ($blogColumnMap as $key => $cfg) {
        $value       = !empty($cfg['manual']) ? false : ($checkResults[$key]['pass'] ?? false);
        $batchData[] = ['range' => $sheetName . '!' . $cfg['col'] . $rowIndex, 'value' => $value];
    }
    $batchResp = $sheets->batchUpdateValues($batchData);
    $updated   = $batchResp['totalUpdatedCells'] ?? count($batchData);
    $logs[]    = "[OK] Wrote $updated cells to Blog row $rowIndex.";
}

// ── Build final JSON response ─────────────────────────────────────────────────
$checkedCols = [];
foreach ($blogColumnMap as $key => $cfg) {
    $checkedCols[$key] = [
        'pass'   => $checkResults[$key]['pass']   ?? false,
        'detail' => $checkResults[$key]['detail'] ?? '',
        'label'  => $cfg['label'],
        'col'    => $cfg['col'],
        'skip'   => false,
        'manual' => !empty($cfg['manual']),
    ];
}

$response = [
    'success'      => true,
    'is_new'       => $isNew,
    'row_index'    => $rowIndex,
    'sheet'        => 'Blog',
    'url_checks'   => ['with_www' => (bool) $wwwOk, 'without_www' => (bool) $noWwwOk],
    'checked_cols' => $checkedCols,
    'logs'         => $logs,
];

array_walk_recursive($response, static function (mixed &$value): void {
    if (is_string($value)) $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
});

$json = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($json === false) {
    echo json_encode(['success' => false, 'error' => json_last_error_msg()]);
    exit;
}

echo $json;