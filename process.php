<?php
/**
 * process.php
 * Full SEO check pipeline — Website sheet.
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
$sheetName       = (string) env('SHEET_NAME_WEBSITE', 'Website');
$credentialsFile = __DIR__ . '/' . env('CREDENTIALS_FILE', 'credentials.json');
$pageSpeedKey    = (string) env('PAGESPEED_KEY', '');

if (!$spreadsheetId) {
    ob_clean();
    echo json_encode(['success' => false, 'error' => 'SPREADSHEET_ID is not set in .env']);
    exit;
}

// ── Column map ────────────────────────────────────────────────────────────────
$columnMap = [
    'url_no_www'        => ['col' => 'D', 'label' => 'URL (no multiple / opens with www)'],
    'website_speed'     => ['col' => 'E', 'label' => 'Website Speed (≥70)',               'method' => 'checkWebsiteSpeed'],
    'footer_quicklinks' => ['col' => 'F', 'label' => 'Footer Quicklinks',                 'method' => 'checkFooterQuicklinks'],
    'fav_icon'          => ['col' => 'G', 'label' => 'Favicon & Site Name',               'method' => 'checkFaviconAndSiteName'],
    'testimonials'      => ['col' => 'H', 'label' => 'Testimonials on Home Page',         'method' => 'checkTestimonials'],
    'service_page'      => ['col' => 'I', 'label' => 'Service Page in Header',            'method' => 'checkServicePageInHeader'],
    'blog_section'      => ['col' => 'J', 'label' => 'Blog Section on Home',              'method' => 'checkBlogSection'],
    'images'            => ['col' => 'K', 'label' => 'Images (alt/webp/res/compressed)',  'method' => 'checkImages'],
    'social_media'      => ['col' => 'L', 'label' => 'Social Media Links',               'method' => 'checkSocialMedia'],
    'mobile_responsive' => ['col' => 'M', 'label' => 'Mobile Responsive',                'method' => 'checkMobileResponsive'],
    'address'           => ['col' => 'N', 'label' => 'Address in Footer',                 'method' => 'checkAddressInFooter'],
    'no_ext_link'       => ['col' => 'O', 'label' => 'No External Links in Footer',       'method' => 'checkNoExternalLinksInFooter'],
    'table_responsive'  => ['col' => 'P', 'label' => 'Table Responsive',                  'method' => 'checkTableResponsive'],
    'content_justified' => ['col' => 'Q', 'label' => 'Content Justified (Text Justified)','method' => 'checkContentJustified'],
    'cta'               => ['col' => 'R', 'label' => 'CTA (Button in Content)',           'method' => 'checkCTA'],
    'form'              => ['col' => 'S', 'label' => 'Form (Class, ID, Thank You Page)',  'method' => 'checkForm'],
    'ga_gtm_og'         => ['col' => 'T', 'label' => 'GA, GTM, OG Tags',                 'method' => 'checkGAGTMOGTags'],
    'using_theme'       => ['col' => 'U', 'label' => 'Using Theme (Ignored)',             'skip'   => true],
    'plugins'           => ['col' => 'V', 'label' => 'Plugins (RankMath/Yoast/etc.)',     'method' => 'checkPlugins'],
];

// ── Helpers ───────────────────────────────────────────────────────────────────
function testUrl(string $url): bool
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
        if ($code === 0   && $headOnly)  continue;
        if ($code === 405 && $headOnly)  continue;
        break;
    }
    return false;
}

function makeWwwVariants(string $url): array
{
    return [
        preg_replace('#^(https?://)(?!www\.)#i', '$1www.', $url),
        preg_replace('#^(https?://)www\.#i',      '$1',     $url),
    ];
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
$logs[] = "[OK] Input — Name: $clientName | URL: $clientUrl";

// ── Connect to Google Sheets ──────────────────────────────────────────────────
try {
    $sheets = new GoogleSheets($spreadsheetId, $credentialsFile);
    $logs[] = '[OK] Connected to Google Sheets API.';
} catch (Exception $e) {
    $logs[] = '[ERR] Sheets connection failed: ' . $e->getMessage();
    ob_clean(); echo json_encode($output); exit;
}

// ── Step 0 : Ensure column headers exist in row 1 (cols P–V) ─────────────────
$existingHdrs = $sheets->readRange($sheetName . '!P1:V1');
if (count($existingHdrs[0] ?? []) < 7) {
    $sheets->appendHeadersIfEmpty($sheetName . '!P1:V1', [
        'Table Responsive',
        'Content Justified',
        'CTA (Button in Content)',
        'Form (Class,Id,Thank You)',
        'GA, GTM, OG Tags',
        'Using Theme',
        'Plugins (RankMath/Yoast/etc.)',
    ]);
    $logs[] = '[OK] Column headers P–V written to row 1.';
}

// ── Step 1 : Always create a new row ──────────────────────────────────────────────
$rowIndex = null;
$isNew    = true;

$logs[]  = '[OK] Inserting new row.';
$rowData = [date('j F Y g:i A'), $clientName, $clientUrl];
for ($i = 3; $i <= 21; $i++) $rowData[$i] = false;

$appendResp = $sheets->appendRow($sheetName . '!A:V', $rowData);
if (!empty($appendResp['updates']['updatedRange'])) {
    preg_match('/!A(\\d+)/', $appendResp['updates']['updatedRange'], $m);
    $rowIndex = (int)($m[1] ?? 0);
    $logs[]   = "[OK] New row created at row $rowIndex.";
} else {
    $logs[] = '[WARN] Append response unexpected: ' . json_encode($appendResp);
}

// ── Step 2 : Apply formatting D–V ─────────────────────────────────────────────────────────────────────────────
if ($rowIndex) {
    try {
        $sheetId = $sheets->getSheetId($sheetName);
        $fmtResp = $sheets->applyRowFormatting($sheetId, $rowIndex - 1, 3, 22, 22);
        if (isset($fmtResp['replies'])) {
            $logs[] = '[OK] Checkboxes (D–V) + Times New Roman + Center alignment applied.';
        } else {
            $logs[] = '[WARN] Formatting: ' . json_encode($fmtResp);
        }
    } catch (Exception $e) {
        $logs[] = '[WARN] Formatting failed: ' . $e->getMessage();
    }
}

// ── Step 3 : WWW check (col D) ───────────────────────────────────────────────
[$urlWithWww, $urlWithoutWww] = makeWwwVariants($clientUrl);
$wwwOk   = testUrl($urlWithWww);
$noWwwOk = testUrl($urlWithoutWww);
$colDVal = $wwwOk || $noWwwOk;
$logs[]  = '[' . ($wwwOk   ? 'OK' : 'WARN') . "] With www ($urlWithWww): "       . ($wwwOk   ? 'Accessible' : 'Failed');
$logs[]  = '[' . ($noWwwOk ? 'OK' : 'WARN') . "] Without www ($urlWithoutWww): " . ($noWwwOk ? 'Accessible' : 'Failed');

// ── Step 4 : Run Checker ─────────────────────────────────────────────────────
$logs[] = '[OK] Fetching page HTML for SEO checks...';
try {
    $checker = new Checker($clientUrl, $pageSpeedKey);
    $logs[]  = '[OK] Page fetched. Running all checks...';
} catch (Throwable $e) {
    $logs[]  = '[WARN] Page fetch error: ' . $e->getMessage() . ' — checks will run with empty DOM.';
    $checker = new Checker($clientUrl, '');
}

$checkResults = [
    'url_no_www'  => [
        'pass'   => $colDVal,
        'detail' => 'With www: ' . ($wwwOk ? 'OK' : 'Fail') . ' | Without www: ' . ($noWwwOk ? 'OK' : 'Fail'),
        'log'    => '[' . ($colDVal ? 'OK' : 'WARN') . '] WWW check done.',
    ],
    'using_theme' => [
        'pass'   => false,
        'detail' => 'Ignored — manual check required.',
        'log'    => '[INFO] Using Theme — skipped per configuration.',
    ],
];

foreach ($columnMap as $key => $cfg) {
    if (isset($checkResults[$key])) continue;

    if (!empty($cfg['skip'])) {
        $checkResults[$key] = ['pass' => false, 'detail' => 'Skipped.', 'log' => '[INFO] ' . $cfg['label'] . ' — skipped.'];
        continue;
    }

    $method = $cfg['method'];
    try {
        $result             = $checker->$method();
        $checkResults[$key] = $result;
        $logs[]             = $result['log'];
    } catch (Throwable $e) {
        $checkResults[$key] = ['pass' => false, 'detail' => 'Error: ' . $e->getMessage(), 'log' => '[ERR] ' . $cfg['label'] . ': ' . $e->getMessage()];
        $logs[]             = '[ERR] ' . $cfg['label'] . ': ' . $e->getMessage();
    }
}

// ── Step 5 : Batch write all values to sheet ─────────────────────────────────
if ($rowIndex) {
    $batchData = [];
    foreach ($columnMap as $key => $cfg) {
        $batchData[] = [
            'range' => $sheetName . '!' . $cfg['col'] . $rowIndex,
            'value' => $checkResults[$key]['pass'] ?? false,
        ];
    }
    $batchResp = $sheets->batchUpdateValues($batchData);
    $updated   = $batchResp['totalUpdatedCells'] ?? count($batchData);
    $logs[]    = "[OK] Wrote $updated cells to row $rowIndex in Google Sheet.";
}

// ── Build final JSON response ─────────────────────────────────────────────────
$checkedCols = [];
foreach ($columnMap as $key => $cfg) {
    $checkedCols[$key] = [
        'pass'   => $checkResults[$key]['pass']   ?? false,
        'detail' => $checkResults[$key]['detail'] ?? '',
        'label'  => $cfg['label'],
        'col'    => $cfg['col'],
        'skip'   => !empty($cfg['skip']),
        'type'   => $cfg['type'] ?? 'checkbox',
    ];
}

$response = [
    'success'      => true,
    'is_new'       => $isNew,
    'row_index'    => $rowIndex,
    'url_checks'   => [
        'with_www'      => (bool) $wwwOk,
        'without_www'   => (bool) $noWwwOk,
        'col_d_checked' => (bool) $colDVal,
    ],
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