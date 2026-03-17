<?php
/**
 * process_lp.php
 * Landing Page sheet check pipeline.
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

// ── Config (all from .env) ────────────────────────────────────────────────────
$spreadsheetId   = (string) env('SPREADSHEET_ID', '');
$sheetName       = (string) env('SHEET_NAME_LP', 'Landing Page');
$credentialsFile = __DIR__ . '/' . env('CREDENTIALS_FILE', 'credentials.json');
$pageSpeedKey    = (string) env('PAGESPEED_KEY', '');

if (!$spreadsheetId) {
    ob_clean();
    echo json_encode(['success' => false, 'error' => 'SPREADSHEET_ID is not set in .env']);
    exit;
}

// ── Column map ────────────────────────────────────────────────────────────────
$lpColumnMap = [
    'gtm'            => ['col' => 'D', 'label' => 'GTM',                                                                               'method' => 'lpCheckGTM'],
    'forms'          => ['col' => 'E', 'label' => 'Forms',                                                                             'method' => 'lpCheckForms'],
    'calls_whatsapp' => ['col' => 'F', 'label' => 'Calls / WhatsApp',                                                                  'method' => 'lpCheckCallsWhatsapp'],
    'doctor_profile' => ['col' => 'G', 'label' => 'Doctor/Clinic Profile (Services, Experience, No of surgeries, No of Happy Patients)', 'manual' => true],
    'service_page'   => ['col' => 'H', 'label' => 'IF Service Page (Include Doctor Profile Section)',                                  'manual' => true],
    'testimonials'   => ['col' => 'I', 'label' => 'Testimonial / Videos',                                                              'method' => 'lpCheckTestimonialVideos'],
    'faqs'           => ['col' => 'J', 'label' => 'FAQs',                                                                             'method' => 'lpCheckFAQ'],
    'content'        => ['col' => 'K', 'label' => 'Content (Speciality + Location in Heading)',                                        'manual' => true],
    'mobile_speed'   => ['col' => 'L', 'label' => 'Minimum Mobile Speed 70',                                                          'method' => 'lpCheckMobileSpeed'],
];

// ── HTTP fetch helper ─────────────────────────────────────────────────────────
function lpFetch(string $url, int $timeout = 20): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (SEO-Checker/4.0; +https://seo.local)',
        CURLOPT_HTTPHEADER     => ['Accept-Language: en-US,en;q=0.9'],
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    return $body ?: '';
}

function lpTestUrl(string $url): bool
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
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (SEO-Checker/4.0)',
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 400) return true;
        if (($code === 0 || $code === 405) && $headOnly) continue;
        break;
    }
    return false;
}

function lpMakeWwwVariants(string $url): array
{
    return [
        preg_replace('#^(https?://)(?!www\.)#i', '$1www.', $url),
        preg_replace('#^(https?://)www\.#i', '$1', $url),
    ];
}

function lpBuildDom(string $html): array
{
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return [$dom, new DOMXPath($dom)];
}

// ── Check functions ───────────────────────────────────────────────────────────

function lpCheckGTM(string $html): array
{
    $low  = strtolower($html);
    $pass = str_contains($low, 'googletagmanager.com')
         || str_contains($low, 'gtm.js')
         || (bool) preg_match('/gtm-[a-z0-9]{4,}/i', $html);

    $detail = $pass ? 'GTM script / container ID detected.' : 'No GTM tag found in page source.';
    return ['pass' => $pass, 'detail' => $detail, 'log' => '[' . ($pass ? 'OK' : 'WARN') . "] GTM — $detail"];
}

function lpCheckForms(string $html, DOMXPath $xpath): array
{
    $forms = $xpath->query('//form');
    if ($forms && $forms->length > 0) {
        $detail = $forms->length . ' <form> element(s) found on page.';
        return ['pass' => true, 'detail' => $detail, 'log' => "[OK] Forms — $detail"];
    }

    $low      = strtolower($html);
    $patterns = ['wpcf7', 'gform_', 'wpforms', 'ninja-forms', 'contact-form', 'formidable', 'vc_row_form'];
    foreach ($patterns as $p) {
        if (str_contains($low, $p)) {
            $detail = "Form plugin shortcode/class detected: '$p'.";
            return ['pass' => true, 'detail' => $detail, 'log' => "[OK] Forms — $detail"];
        }
    }

    return ['pass' => false, 'detail' => 'No <form> elements or form plugins detected.', 'log' => '[WARN] Forms — none found.'];
}

function lpCheckCallsWhatsapp(string $html, DOMXPath $xpath): array
{
    $found = [];

    $telLinks = $xpath->query('//a[starts-with(@href, "tel:")]');
    if ($telLinks && $telLinks->length > 0) {
        $found[] = 'Call button (tel: link ×' . $telLinks->length . ')';
    }

    $waLinks = $xpath->query('//a[contains(@href, "wa.me") or contains(@href, "whatsapp.com/send") or contains(@href, "api.whatsapp")]');
    if ($waLinks && $waLinks->length > 0) {
        $found[] = 'WhatsApp link (×' . $waLinks->length . ')';
    }

    $low = strtolower($html);
    if (!str_contains(implode('', $found), 'WhatsApp')) {
        if (preg_match('/class=["\'][^"\']*whatsapp[^"\']*["\']|id=["\'][^"\']*whatsapp[^"\']*["\']/', $low)) {
            $found[] = 'WhatsApp element (class/id)';
        }
    }
    if (!str_contains(implode('', $found), 'Call')) {
        if (preg_match('/class=["\'][^"\']*call-btn[^"\']*["\']|class=["\'][^"\']*call_btn[^"\']*["\']/', $low)) {
            $found[] = 'Call button (class)';
        }
    }

    $pass   = count($found) >= 1;
    $detail = $pass ? implode(' | ', $found) : 'No tel: call link or WhatsApp link detected.';
    return ['pass' => $pass, 'detail' => $detail, 'log' => '[' . ($pass ? 'OK' : 'WARN') . "] Calls/WhatsApp — $detail"];
}

function lpCheckTestimonialVideos(string $html, DOMXPath $xpath): array
{
    $text = strtolower(strip_tags($html));
    $low  = strtolower($html);

    foreach (['testimonial', 'review', 'what our', 'patient say', 'client say', 'happy patient', 'success stor', 'feedback', 'rating'] as $kw) {
        if (str_contains($text, $kw)) {
            return ['pass' => true, 'detail' => "Testimonial indicator found: '$kw'.", 'log' => "[OK] Testimonial/Videos — '$kw'."];
        }
    }

    $videos = $xpath->query('//iframe[contains(@src,"youtube") or contains(@src,"youtu.be") or contains(@src,"vimeo")] | //video');
    if ($videos && $videos->length > 0) {
        $detail = $videos->length . ' video embed(s) found.';
        return ['pass' => true, 'detail' => $detail, 'log' => "[OK] Testimonial/Videos — $detail"];
    }
    if (str_contains($low, 'youtube') || str_contains($low, 'youtu.be') || str_contains($low, 'vimeo')) {
        return ['pass' => true, 'detail' => 'Video embed URL detected in HTML.', 'log' => '[OK] Testimonial/Videos — video URL found.'];
    }

    return ['pass' => false, 'detail' => 'No testimonial section or video embeds found.', 'log' => '[WARN] Testimonial/Videos — not found.'];
}

function lpCheckFAQ(string $html, DOMXPath $xpath): array
{
    $text = strtolower(strip_tags($html));
    $low  = strtolower($html);

    foreach (['faq', 'frequently asked', 'common question', 'question & answer', 'question and answer', 'q&a', 'q & a'] as $kw) {
        if (str_contains($text, $kw)) {
            return ['pass' => true, 'detail' => "FAQ indicator found: '$kw'.", 'log' => "[OK] FAQs — '$kw' in text."];
        }
    }

    if (str_contains($low, 'faqpage') || str_contains($low, '"faq"') || str_contains($low, '@type":"faq')) {
        return ['pass' => true, 'detail' => 'FAQPage schema markup detected.', 'log' => '[OK] FAQs — schema markup found.'];
    }

    $accordions = $xpath->query('//*[contains(@class,"accordion") or contains(@class,"faq") or contains(@id,"faq")]');
    if ($accordions && $accordions->length > 0) {
        return ['pass' => true, 'detail' => 'FAQ/accordion element detected (class or id contains "faq"/"accordion").', 'log' => '[OK] FAQs — accordion/faq element found.'];
    }

    return ['pass' => false, 'detail' => 'No FAQ section detected (keywords, schema, or accordion elements).', 'log' => '[WARN] FAQs — not found.'];
}

function lpCheckMobileSpeed(string $url, string $apiKey): array
{
    if (!$apiKey) {
        return ['pass' => false, 'detail' => 'No PageSpeed API key configured.', 'log' => '[WARN] Mobile Speed — no API key.'];
    }

    $apiUrl = sprintf(
        'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=%s&strategy=mobile&key=%s',
        urlencode($url), urlencode($apiKey)
    );
    $resp  = lpFetch($apiUrl, 30);
    $data  = json_decode($resp, true);
    $score = isset($data['lighthouseResult']['categories']['performance']['score'])
        ? (int) round($data['lighthouseResult']['categories']['performance']['score'] * 100)
        : null;

    if ($score === null) {
        return ['pass' => false, 'detail' => 'Could not retrieve PageSpeed score.', 'log' => '[WARN] Mobile Speed — API returned no score.'];
    }

    $pass   = $score >= 70;
    $detail = "Mobile performance score: $score/100 " . ($pass ? '✔ (≥70)' : '✘ (<70)');
    return ['pass' => $pass, 'detail' => $detail, 'log' => '[' . ($pass ? 'OK' : 'WARN') . "] Mobile Speed — $detail"];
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
    $logs[] = '[OK] Connected to Google Sheets API (Landing Page sheet).';
} catch (Exception $e) {
    $logs[] = '[ERR] Sheets connection failed: ' . $e->getMessage();
    ob_clean(); echo json_encode($output); exit;
}

// ── WWW check ────────────────────────────────────────────────────────────────────────────
[$urlWithWww, $urlWithoutWww] = lpMakeWwwVariants($clientUrl);
$wwwOk   = lpTestUrl($urlWithWww);
$noWwwOk = lpTestUrl($urlWithoutWww);
$logs[]  = '[' . ($wwwOk   ? 'OK' : 'WARN') . "] With www:    " . ($wwwOk   ? 'OK' : 'Failed');
$logs[]  = '[' . ($noWwwOk ? 'OK' : 'WARN') . "] Without www: " . ($noWwwOk ? 'OK' : 'Failed');
if (!$wwwOk && !$noWwwOk) $logs[] = '[WARN] URL not reachable — checks will run on empty DOM.';

// ── Date cell ────────────────────────────────────────────────────────────────────────────
$dateCell = date('j F Y g:i A');
$logs[]   = "[OK] Date: $dateCell — writing to col A.";

// ── Step 1 : Always create a new row ──────────────────────────────────────────────
$rowIndex = null;
$isNew    = true;

$logs[]  = '[OK] Inserting new Landing Page row.';
$rowData = [$dateCell, $clientName, $clientUrl];
for ($i = 0; $i < 9; $i++) $rowData[] = false;

$appendResp = $sheets->appendRow($sheetName . '!A:L', $rowData);
if (!empty($appendResp['updates']['updatedRange'])) {
    preg_match('/!A(\\d+)/', $appendResp['updates']['updatedRange'], $m);
    $rowIndex = (int)($m[1] ?? 0);
    $logs[]   = "[OK] New Landing Page row created at row $rowIndex.";
} else {
    $logs[] = '[WARN] Append response unexpected: ' . json_encode($appendResp);
}

// ── Step 2 : Apply checkbox formatting D–L ───────────────────────────────────────────────
if ($rowIndex) {
    try {
        $sheetId = $sheets->getSheetId($sheetName);
        $fmtResp = $sheets->applyRowFormatting($sheetId, $rowIndex - 1, 3, 12, 12);
        if (isset($fmtResp['replies'])) {
            $logs[] = '[OK] Checkboxes (D–L) + Times New Roman + Center alignment applied.';
        } else {
            $logs[] = '[WARN] Formatting: ' . json_encode($fmtResp);
        }
    } catch (Exception $e) {
        $logs[] = '[WARN] Formatting failed: ' . $e->getMessage();
    }
}

// ── Step 3 : Fetch page HTML ──────────────────────────────────────────────────
$logs[]        = '[OK] Fetching page HTML...';
$html          = lpFetch($clientUrl);
[$dom, $xpath] = lpBuildDom($html);
if (!$html) $logs[] = '[WARN] Page HTML empty — auto checks will return false.';

// ── Step 4 : Run all checks ───────────────────────────────────────────────────
$checkResults = [];

foreach ($lpColumnMap as $key => $cfg) {
    if (!empty($cfg['manual'])) {
        $checkResults[$key] = ['pass' => false, 'detail' => 'Manual check — please tick when verified.', 'log' => '[INFO] ' . $cfg['label'] . ' — manual entry.'];
        continue;
    }

    try {
        $result = match ($key) {
            'gtm'            => lpCheckGTM($html),
            'forms'          => lpCheckForms($html, $xpath),
            'calls_whatsapp' => lpCheckCallsWhatsapp($html, $xpath),
            'testimonials'   => lpCheckTestimonialVideos($html, $xpath),
            'faqs'           => lpCheckFAQ($html, $xpath),
            'mobile_speed'   => lpCheckMobileSpeed($clientUrl, $pageSpeedKey),
            default          => ['pass' => false, 'detail' => 'Unknown check.', 'log' => '[WARN] Unknown key: ' . $key],
        };
        $checkResults[$key] = $result;
        $logs[]             = $result['log'];
    } catch (Throwable $e) {
        $checkResults[$key] = ['pass' => false, 'detail' => 'Error: ' . $e->getMessage(), 'log' => '[ERR] ' . $cfg['label'] . ': ' . $e->getMessage()];
        $logs[]             = '[ERR] ' . $cfg['label'] . ': ' . $e->getMessage();
    }
}

// ── Step 5 : Batch write to sheet ─────────────────────────────────────────────
if ($rowIndex) {
    $batchData = [];
    foreach ($lpColumnMap as $key => $cfg) {
        $value       = !empty($cfg['manual']) ? false : ($checkResults[$key]['pass'] ?? false);
        $batchData[] = ['range' => $sheetName . '!' . $cfg['col'] . $rowIndex, 'value' => $value];
    }
    $batchResp = $sheets->batchUpdateValues($batchData);
    $updated   = $batchResp['totalUpdatedCells'] ?? count($batchData);
    $logs[]    = "[OK] Wrote $updated cells to Landing Page row $rowIndex.";
}

// ── Build JSON response ───────────────────────────────────────────────────────
$checkedCols = [];
foreach ($lpColumnMap as $key => $cfg) {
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
    'sheet'        => 'Landing Page',
    'date_written' => $dateCell,
    'url_checks'   => ['with_www' => (bool) $wwwOk, 'without_www' => (bool) $noWwwOk],
    'checked_cols' => $checkedCols,
    'logs'         => $logs,
];

array_walk_recursive($response, static function (mixed &$v): void {
    if (is_string($v)) $v = mb_convert_encoding($v, 'UTF-8', 'UTF-8');
});

$json = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($json === false) {
    echo json_encode(['success' => false, 'error' => json_last_error_msg()]);
    exit;
}

echo $json;