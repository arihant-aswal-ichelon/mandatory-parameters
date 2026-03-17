<?php

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(0);
ob_start();
ob_clean();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/env.php';

// ── Config (all values loaded from .env) ─────────────────────────────────────
$openAiKey   = (string) env('OPENAI_API_KEY', '');
$openAiModel = (string) env('OPENAI_MODEL', 'gpt-4o');

if (!$openAiKey) {
    echo json_encode(['success' => false, 'error' => 'OPENAI_API_KEY is not set in .env']);
    exit;
}

// ── AI Check Prompts (per sheet → per key) ────────────────────────────────────
$aiPrompts = [
    'Landing Page' => [
        'faqs' => [
            'label'  => 'FAQs',
            'prompt' => 'Visit the URL provided and examine the full live webpage. Does it have a FAQ (Frequently Asked Questions) section? This could be an accordion, a list of Q&A pairs, or any section labeled FAQ or Frequently Asked Questions. Respond ONLY with this exact JSON and nothing else: {"pass": true, "detail": "one brief sentence"} or {"pass": false, "detail": "one brief sentence"}',
        ],
        'testimonials' => [
            'label'  => 'Testimonial / Videos',
            'prompt' => 'Visit the URL provided and examine the full live webpage. Does it have a testimonials, patient reviews, or video testimonials section? Look for review cards, star ratings, video embeds, or sections labeled Testimonials / Reviews / What Patients Say. Respond ONLY with this exact JSON and nothing else: {"pass": true, "detail": "one brief sentence"} or {"pass": false, "detail": "one brief sentence"}',
        ],
    ],
    'Blog' => [
        'blog_pagination' => [
            'label'  => 'Blog HomePage – Pagination is Must',
            'prompt' => 'Visit the URL provided and examine the full live blog listing page. Does it have pagination — numbered page links, Next/Previous page buttons, or a Load More button? Respond ONLY with this exact JSON and nothing else: {"pass": true, "detail": "one brief sentence"} or {"pass": false, "detail": "one brief sentence"}',
        ],
    ],
    'Website' => [
        'footer_quicklinks' => [
            'label'  => 'Footer Quicklinks',
            'prompt' => 'Visit the URL provided and examine the full live webpage, focusing on the footer. Does the footer contain a Quick Links or Useful Links — a clearly grouped set of navigation links presented? Respond ONLY with this exact JSON and nothing else: {"pass": true, "detail": "one brief sentence"} or {"pass": false, "detail": "one brief sentence"}',
        ],
        'testimonials' => [
            'label'  => 'Testimonials on Home Page',
            'prompt' => 'Visit the URL provided and examine the full live homepage. Does it have a testimonials section showing patient or customer reviews/feedback — review cards, star ratings, quotes, or a section labeled Testimonials / Reviews? Respond ONLY with this exact JSON and nothing else: {"pass": true, "detail": "one brief sentence"} or {"pass": false, "detail": "one brief sentence"}',
        ],
        'blog_section' => [
            'label'  => 'Blog Section on Home',
            'prompt' => 'Visit the URL provided and examine the full live homepage. Does it have a blog or recent articles section — blog post previews, article cards, or a section labeled Blog / Latest Posts / Recent Articles / News? Respond ONLY with this exact JSON and nothing else: {"pass": true, "detail": "one brief sentence"} or {"pass": false, "detail": "one brief sentence"}',
        ],
    ],
];

// ── Input ─────────────────────────────────────────────────────────────────────
$url       = trim($_POST['url']        ?? '');
$sheetName = trim($_POST['sheet_name'] ?? '');

if (!$url || !$sheetName) {
    echo json_encode(['success' => false, 'error' => 'Missing url or sheet_name.']);
    exit;
}

if (!isset($aiPrompts[$sheetName])) {
    echo json_encode(['success' => false, 'error' => "No AI prompts defined for sheet: $sheetName"]);
    exit;
}

// ── Run AI Checks via OpenAI Responses API (web_search_preview) ───────────────
$results = [];
$prompts = $aiPrompts[$sheetName];

foreach ($prompts as $key => $cfg) {
    $fullPrompt = $cfg['prompt'] . "\n\nPage URL to visit: " . $url;

    $payload = [
        'model' => $openAiModel,
        'tools' => [
            ['type' => 'web_search_preview'],
        ],
        'input' => $fullPrompt,
    ];

    $ch = curl_init('https://api.openai.com/v1/responses');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $openAiKey,
        ],
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $resp     = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr) {
        $results[$key] = ['pass' => false, 'detail' => "Network error: $curlErr", 'ai' => true];
        continue;
    }

    $decoded = json_decode($resp, true);

    if ($httpCode !== 200 || empty($decoded)) {
        $errMsg        = $decoded['error']['message'] ?? "HTTP $httpCode — unexpected response";
        $results[$key] = ['pass' => false, 'detail' => "OpenAI error: $errMsg", 'ai' => true];
        continue;
    }

    // ── Extract text from Responses API output ────────────────────────────────
    $content = '';
    foreach ($decoded['output'] ?? [] as $item) {
        if (($item['type'] ?? '') === 'message') {
            foreach ($item['content'] ?? [] as $c) {
                if (($c['type'] ?? '') === 'output_text') {
                    $content .= $c['text'];
                }
            }
        }
    }

    if (!$content) {
        $results[$key] = ['pass' => false, 'detail' => 'No output received from AI.', 'ai' => true];
        continue;
    }

    // ── Parse JSON from AI response ────────────────────────────────────────────
    $clean  = preg_replace('/^```json\s*|^```\s*|\s*```$/m', '', trim($content));
    $parsed = json_decode(trim($clean), true);

    if (isset($parsed['pass'])) {
        $results[$key] = [
            'pass'   => (bool) $parsed['pass'],
            'detail' => trim($parsed['detail'] ?? ''),
            'ai'     => true,
        ];
    } else {
        $lower = strtolower($content);
        $pass  = str_contains($lower, '"pass":true') || str_contains($lower, '"pass": true');
        $results[$key] = [
            'pass'   => $pass,
            'detail' => 'AI: ' . mb_substr(strip_tags($content), 0, 180),
            'ai'     => true,
        ];
    }
}

// ── Return ────────────────────────────────────────────────────────────────────
echo json_encode([
    'success' => true,
    'sheet'   => $sheetName,
    'results' => $results,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
