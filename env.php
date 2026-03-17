<?php
/**
 * env.php
 * ─────────────────────────────────────────────────────────────────────────────
 * Lightweight .env loader — no third-party libraries required.
 *
 * Usage (at the top of every PHP file, before anything else):
 *   require_once __DIR__ . '/env.php';
 *
 * Then read values anywhere with:
 *   env('SPREADSHEET_ID')          // returns string value
 *   env('PAGESPEED_KEY', '')        // returns fallback if key missing
 * ─────────────────────────────────────────────────────────────────────────────
 */

declare(strict_types=1);

/**
 * Load a .env file into $_ENV / putenv().
 * Call once — subsequent calls are no-ops.
 *
 * @param string $path  Absolute path to the .env file.
 */
function loadEnv(string $path): void
{
    static $loaded = false;
    if ($loaded) return;

    if (!is_file($path) || !is_readable($path)) {
        error_log("[env.php] Cannot read .env file at: $path");
        $loaded = true;
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        $line = trim($line);

        // Skip comments and blank lines
        if ($line === '' || $line[0] === '#') continue;

        // Split on the FIRST `=` only (values may contain `=`)
        $eqPos = strpos($line, '=');
        if ($eqPos === false) continue;

        $key   = trim(substr($line, 0, $eqPos));
        $value = trim(substr($line, $eqPos + 1));

        // Strip optional surrounding quotes  ("value" or 'value')
        if (strlen($value) >= 2) {
            $first = $value[0];
            $last  = $value[strlen($value) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }

        // Expand inline ${VAR} references from already-loaded keys
        $value = preg_replace_callback('/\$\{([A-Z0-9_]+)\}/', static function (array $m): string {
            return $_ENV[$m[1]] ?? getenv($m[1]) ?: '';
        }, $value);

        if (!isset($_ENV[$key])) {          // don't override real env vars
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }

    $loaded = true;
}

/**
 * Retrieve a value from the environment.
 *
 * @param string $key      The .env key name.
 * @param mixed  $default  Returned when the key is absent or empty.
 * @return mixed
 */
function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);

    if ($value === false || $value === '') return $default;

    // Cast "true" / "false" / "null" strings
    return match (strtolower((string) $value)) {
        'true'  => true,
        'false' => false,
        'null'  => null,
        default => $value,
    };
}

// ── Auto-load .env from the same directory as this file ──────────────────────
loadEnv(__DIR__ . '/.env');
