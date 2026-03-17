<?php
/**
 * update_checkbox.php
 * Two modes:
 *
 * MODE A — Checkbox update only (no comment):
 *   POST: row_index, column, value, sheet_name
 *
 * MODE B — Write comment block + approval only (write_meta_only=1):
 *   POST: row_index, sheet_name, comment_block, approval, write_meta_only=1
 *   Appends the pre-formatted textarea text to the sheet's comment column,
 *   writes approval to the sheet's assigned-to column.
 *   Does NOT touch any checkbox cell.
 *
 * Per-sheet meta columns:
 *   Website      → Comments: W  | Assigned To: Y
 *   Blog         → Comments: M  | Assigned To: P
 *   Landing Page → Comments: M  | Assigned To: O
 */

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(0);
ob_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/GoogleSheets.php';

// ── Config (all from .env) ────────────────────────────────────────────────────
$spreadsheetId   = (string) env('SPREADSHEET_ID', '');
$credentialsFile = __DIR__ . '/' . env('CREDENTIALS_FILE', 'credentials.json');

// Valid sheet names pulled from .env (fall back to defaults)
$validSheets = [
    (string) env('SHEET_NAME_WEBSITE', 'Website'),
    (string) env('SHEET_NAME_BLOG',    'Blog'),
    (string) env('SHEET_NAME_LP',      'Landing Page'),
];

if (!$spreadsheetId) {
    ob_clean();
    echo json_encode(['success' => false, 'error' => 'SPREADSHEET_ID is not set in .env']);
    exit;
}

// ── Per-sheet comment / approval column map ───────────────────────────────────
// Keyed by sheet name as it appears in .env / Google Sheets
$metaCols = [
    (string) env('SHEET_NAME_WEBSITE', 'Website')      => ['comment' => 'W', 'approval' => 'Y'],
    (string) env('SHEET_NAME_BLOG',    'Blog')          => ['comment' => 'M', 'approval' => 'P'],
    (string) env('SHEET_NAME_LP',      'Landing Page')  => ['comment' => 'M', 'approval' => 'O'],
];

$response = ['success' => false];

try {
    $rowIndex      = (int) ($_POST['row_index']      ?? 0);
    $sheetName     =        $_POST['sheet_name']     ?? $validSheets[0];
    $writeMetaOnly = !empty($_POST['write_meta_only']);

    // Whitelist valid sheet names
    if (!in_array($sheetName, $validSheets, true)) {
        throw new Exception('Invalid sheet_name.');
    }

    if (!$rowIndex) {
        throw new Exception('Missing row_index.');
    }

    $commentCol  = $metaCols[$sheetName]['comment'];
    $approvalCol = $metaCols[$sheetName]['approval'];

    $sheets = new GoogleSheets($spreadsheetId, $credentialsFile);

    // ═════════════════════════════════════════════════════════════════════
    // MODE B — write comment_block + approval only, skip checkbox
    // ═════════════════════════════════════════════════════════════════════
    if ($writeMetaOnly) {
        $commentBlock = trim($_POST['comment_block'] ?? '');
        $approval     = trim($_POST['approval']      ?? '');

        $batchData = [];

        if ($commentBlock !== '') {
            $existing = $sheets->readRange($sheetName . '!' . $commentCol . $rowIndex);
            $existing = trim($existing[0][0] ?? '');
            $existing = trim(preg_replace('/^(FALSE|TRUE)\s*/i', '', $existing));

            $final       = $existing !== '' ? $existing . "\n" . $commentBlock : $commentBlock;
            $batchData[] = ['range' => $sheetName . '!' . $commentCol . $rowIndex, 'value' => $final];
        }

        if ($approval !== '') {
            $batchData[] = ['range' => $sheetName . '!' . $approvalCol . $rowIndex, 'value' => $approval];
        }

        if (!empty($batchData)) {
            $sheets->batchUpdateValues($batchData);
        }

        $response['success'] = true;
        $response['message'] = "[$sheetName] Meta written"
            . ($commentBlock !== '' ? " | {$commentCol}{$rowIndex}: comment appended" : '')
            . ($approval     !== '' ? " | {$approvalCol}{$rowIndex}: approval saved"  : '');

        ob_clean();
        echo json_encode($response);
        exit;
    }

    // ═════════════════════════════════════════════════════════════════════
    // MODE A — checkbox update only
    // ═════════════════════════════════════════════════════════════════════
    $column = $_POST['column'] ?? '';
    $value  = filter_var($_POST['value'] ?? false, FILTER_VALIDATE_BOOLEAN);

    if (!$column) {
        throw new Exception('Missing column for checkbox update.');
    }

    $sheets->batchUpdateValues([
        ['range' => $sheetName . '!' . $column . $rowIndex, 'value' => $value],
    ]);

    $response['success'] = true;
    $response['message'] = "[$sheetName] Col {$column}{$rowIndex} → " . ($value ? 'TRUE' : 'FALSE');

} catch (Exception $e) {
    $response['error'] = $e->getMessage();
}

ob_clean();
echo json_encode($response);
