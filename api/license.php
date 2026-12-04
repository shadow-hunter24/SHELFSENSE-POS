<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/security_headers.php';
send_security_headers();
header('Content-Type: application/json');

require_once __DIR__ . '/../config.php';

global $LICENSE_CONFIG;
$clientId   = $LICENSE_CONFIG['client_id']   ?? 'dev';
$gistUrl    = $LICENSE_CONFIG['gist_url']    ?? '';
$cacheHours = (int)($LICENSE_CONFIG['cache_hours'] ?? 6);
$graceHours = (int)($LICENSE_CONFIG['grace_hours'] ?? 24);

// ── Dev mode — always active ──────────────────────────────────────────
if ($clientId === 'dev') {
    echo json_encode(['active' => true, 'client_id' => 'dev', 'mode' => 'development']);
    exit;
}

// ── Cache file ────────────────────────────────────────────────────────
$dataDir   = getenv('STOCKTRACKER_DATA_DIR') ?: (__DIR__ . '/../data');
$cacheFile = rtrim($dataDir, '/\\') . '/license_cache.json';

function read_cache(string $path): ?array {
    if (!file_exists($path)) return null;
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

function write_cache(string $path, array $data): void {
    file_put_contents($path, json_encode($data), LOCK_EX);
}

$now = time();

// ── Try to fetch fresh status from GitHub Gist ────────────────────────
$fetched   = false;
$active    = null;

if ($gistUrl !== '') {
    $ctx = stream_context_create([
        'http' => [
            'timeout'       => 6,
            'ignore_errors' => true,
            'header'        => "User-Agent: CFPOS-License/1.0\r\n",
        ]
    ]);
    $raw = @file_get_contents($gistUrl, false, $ctx);
    if ($raw !== false) {
        $json = json_decode($raw, true);
        if (is_array($json) && isset($json['clients'][$clientId])) {
            $entry  = $json['clients'][$clientId];
            $active = (bool)($entry['active'] ?? false);
            $reason = (string)($entry['reason'] ?? '');
            write_cache($cacheFile, [
                'active'    => $active,
                'reason'    => $reason,
                'client_id' => $clientId,
                'fetched_at'=> $now,
            ]);
            $fetched = true;
        } elseif (is_array($json) && !isset($json['clients'][$clientId])) {
            // Client ID not found in license file — treat as inactive
            $active = false;
            $reason = 'Client not registered';
            write_cache($cacheFile, [
                'active'    => false,
                'reason'    => $reason,
                'client_id' => $clientId,
                'fetched_at'=> $now,
            ]);
            $fetched = true;
        }
    }
}

// ── Fall back to cache ────────────────────────────────────────────────
if (!$fetched) {
    $cache = read_cache($cacheFile);
    if ($cache) {
        $ageHours = ($now - (int)($cache['fetched_at'] ?? 0)) / 3600;
        if ($ageHours <= $graceHours) {
            // Cache is within grace period — trust it
            $active = (bool)($cache['active'] ?? false);
            $reason = (string)($cache['reason'] ?? '');
        } else {
            // Cache too old and can't reach server — fail safe (allow)
            $active = true;
            $reason = 'License server unreachable — running in grace mode';
        }
    } else {
        // No cache and no server — allow (first run / no internet yet)
        $active = true;
        $reason = 'No license cache — allowing startup';
    }
}

echo json_encode([
    'active'    => $active,
    'client_id' => $clientId,
    'fetched'   => $fetched,
    'reason'    => $reason ?? '',
]);
