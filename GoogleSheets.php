<?php
/**
 * GoogleSheets.php
 * Lightweight Google Sheets API v4 wrapper using Service Account JWT.
 */

declare(strict_types=1);

require_once __DIR__ . '/env.php';

class GoogleSheets
{
    private string $spreadsheetId;
    private string $accessToken = '';
    private array  $credentials;

    /**
     * @param string      $spreadsheetId   Sheets document ID.
     * @param string|null $credentialsPath Path to service-account JSON.
     *                                     Defaults to the CREDENTIALS_FILE env value.
     */
    public function __construct(string $spreadsheetId, ?string $credentialsPath = null)
    {
        $this->spreadsheetId = $spreadsheetId;

        // Fall back to the .env value when no path is passed explicitly
        $credentialsPath ??= __DIR__ . '/' . env('CREDENTIALS_FILE', 'credentials.json');

        $raw = file_get_contents($credentialsPath);
        if (!$raw) {
            throw new RuntimeException("Cannot read credentials file: $credentialsPath");
        }

        $this->credentials = json_decode($raw, true);
        $this->accessToken = $this->getAccessToken();
    }

    /* ------------------------------------------------------------------ */
    /*  Public Methods                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Read a range from the sheet (returns 2-D array or []).
     */
    public function readRange(string $range): array
    {
        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s/values/%s',
            urlencode($this->spreadsheetId),
            urlencode($range)
        );
        return $this->httpGet($url)['values'] ?? [];
    }

    /**
     * Append a new row to the sheet.
     *
     * @param array $rowData  Flat array of cell values.
     */
    public function appendRow(string $range, array $rowData): array
    {
        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s/values/%s:append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS',
            urlencode($this->spreadsheetId),
            urlencode($range)
        );
        return $this->httpPost($url, ['values' => [$rowData]]);
    }

    /**
     * Update a single cell.
     */
    public function updateCell(string $cellRange, mixed $value): array
    {
        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s/values/%s?valueInputOption=USER_ENTERED',
            urlencode($this->spreadsheetId),
            urlencode($cellRange)
        );
        return $this->httpPut($url, ['values' => [[$value]]]);
    }

    /**
     * Batch update multiple cells in one request.
     *
     * @param array $data  [ ['range' => 'Website!D5', 'value' => true], … ]
     */
    public function batchUpdateValues(array $data): array
    {
        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s/values:batchUpdate',
            urlencode($this->spreadsheetId)
        );

        $valueRanges = array_map(static fn (array $item): array => [
            'range'  => $item['range'],
            'values' => [[$item['value']]],
        ], $data);

        return $this->httpPost($url, [
            'valueInputOption' => 'USER_ENTERED',
            'data'             => $valueRanges,
        ]);
    }

    /**
     * Get the numeric sheetId for a given sheet tab name.
     */
    public function getSheetId(string $sheetName): int
    {
        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s?fields=sheets.properties',
            urlencode($this->spreadsheetId)
        );
        $response = $this->httpGet($url);
        foreach ($response['sheets'] ?? [] as $sheet) {
            if ($sheet['properties']['title'] === $sheetName) {
                return (int) $sheet['properties']['sheetId'];
            }
        }
        return 0;
    }

    /**
     * Apply checkbox data validation + Times New Roman font + center alignment
     * to an entire row (0-indexed rowIndex).
     *
     * @param int $sheetId       Numeric sheet ID (from getSheetId())
     * @param int $rowIndex      0-based row index
     * @param int $checkStartCol 0-based column where checkboxes begin (default 3 = col D)
     * @param int $checkEndCol   0-based column END (exclusive, default 15 = col O inclusive)
     * @param int $totalCols     Total columns to apply font/align (default 15)
     */
    public function applyRowFormatting(
        int $sheetId,
        int $rowIndex,
        int $checkStartCol = 3,
        int $checkEndCol   = 15,
        int $totalCols     = 15
    ): array {
        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s:batchUpdate',
            urlencode($this->spreadsheetId)
        );

        $gridRange = [
            'sheetId'          => $sheetId,
            'startRowIndex'    => $rowIndex,
            'endRowIndex'      => $rowIndex + 1,
            'startColumnIndex' => $checkStartCol,
            'endColumnIndex'   => $checkEndCol,
        ];

        $fullRowRange = [
            'sheetId'          => $sheetId,
            'startRowIndex'    => $rowIndex,
            'endRowIndex'      => $rowIndex + 1,
            'startColumnIndex' => 0,
            'endColumnIndex'   => $totalCols,
        ];

        $requests = [
            // 1. Set BOOLEAN checkbox data-validation on cols D–O
            [
                'setDataValidation' => [
                    'range' => $gridRange,
                    'rule'  => [
                        'condition'    => ['type' => 'BOOLEAN'],
                        'showCustomUi' => true,
                        'strict'       => true,
                    ],
                ],
            ],
            // 2. Apply Times New Roman font + CENTER alignment to entire row
            [
                'repeatCell' => [
                    'range'  => $fullRowRange,
                    'cell'   => [
                        'userEnteredFormat' => [
                            'textFormat'          => ['fontFamily' => 'Times New Roman'],
                            'horizontalAlignment' => 'CENTER',
                            'verticalAlignment'   => 'MIDDLE',
                        ],
                    ],
                    'fields' => 'userEnteredFormat(textFormat,horizontalAlignment,verticalAlignment)',
                ],
            ],
        ];

        return $this->httpPost($url, ['requests' => $requests]);
    }

    /**
     * Write header values to a range only if the cells are currently empty.
     */
    public function appendHeadersIfEmpty(string $range, array $headers): array
    {
        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s/values/%s?valueInputOption=USER_ENTERED',
            urlencode($this->spreadsheetId),
            urlencode($range)
        );
        return $this->httpPut($url, ['values' => [$headers]]);
    }

    /* ------------------------------------------------------------------ */
    /*  Auth: Service Account JWT → Access Token                           */
    /* ------------------------------------------------------------------ */

    private function getAccessToken(): string
    {
        $scope    = 'https://www.googleapis.com/auth/spreadsheets';
        $email    = $this->credentials['client_email'];
        $key      = $this->credentials['private_key'];
        $tokenUri = $this->credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        $now     = time();
        $header  = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $payload = $this->base64UrlEncode(json_encode([
            'iss'   => $email,
            'scope' => $scope,
            'aud'   => $tokenUri,
            'exp'   => $now + 3600,
            'iat'   => $now,
        ]));

        $signInput = "$header.$payload";
        openssl_sign($signInput, $signature, $key, OPENSSL_ALGO_SHA256);
        $jwt = "$signInput." . $this->base64UrlEncode($signature);

        $postData = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]);

        $ch = curl_init($tokenUri);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postData,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $result = curl_exec($ch);
        curl_close($ch);

        $decoded = json_decode($result, true);
        if (empty($decoded['access_token'])) {
            throw new RuntimeException('Failed to obtain access token: ' . $result);
        }
        return $decoded['access_token'];
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /* ------------------------------------------------------------------ */
    /*  HTTP Helpers                                                        */
    /* ------------------------------------------------------------------ */

    private function httpGet(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$this->accessToken}"],
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return json_decode($body ?: '{}', true) ?? [];
    }

    private function httpPost(string $url, array $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => [
                "Authorization: Bearer {$this->accessToken}",
                'Content-Type: application/json',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $result = curl_exec($ch);
        curl_close($ch);
        return json_decode($result ?: '{}', true) ?? [];
    }

    private function httpPut(string $url, array $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => 'PUT',
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => [
                "Authorization: Bearer {$this->accessToken}",
                'Content-Type: application/json',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $result = curl_exec($ch);
        curl_close($ch);
        return json_decode($result ?: '{}', true) ?? [];
    }
}
