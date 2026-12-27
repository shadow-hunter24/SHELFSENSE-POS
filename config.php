<?php
// Local development defaults; do not commit real production secrets.
// Desktop (Electron) overrides via environment:
//   STOCKTRACKER_DB_PATH   — SQLite file (userData in packaged app)
//   STOCKTRACKER_DATA_DIR  — writable folder for rate limits, etc.
//   DESKTOP_APP=1          — enables longer POS session timeout
$DB_CONFIG = [
    // Switch driver to 'sqlite' for a standalone desktop app
    'driver' => 'sqlite',
    // Allow Electron to override DB path via environment for writable userData dir
    'sqlite_path' => getenv('STOCKTRACKER_DB_PATH') ?: (__DIR__ . '/data/stocktracker.sqlite'),

    // MySQL settings kept for backward compatibility (unused when driver=sqlite)
    'host' => '127.0.0.1',
    'name' => 'stocktracker',
    'user' => 'root',
    'pass' => '',
    'charset' => 'utf8mb4',
];

// ── License configuration ─────────────────────────────────────────────
// CLIENT_ID: unique identifier for this installation.
//   Set this before building for a new client using reset-for-client.php
//   e.g. 'shop-kofi-accra', 'cf-trading-ent-dev', etc.
//   Use 'dev' to bypass license check during development.
$LICENSE_CONFIG = [
    'client_id'   => 'c-f trading ent',
    'gist_url'    => 'https://gist.githubusercontent.com/shadow-hunter24/1fd75b1595996b2413cf3ff21552be43/raw/license.json',
    'cache_hours' => 0,     // always fetch live from gist on every request
    'grace_hours' => 72,    // keep working for 3 days if server unreachable
];
