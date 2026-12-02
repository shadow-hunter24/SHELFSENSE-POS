<?php
header('Content-Type: application/manifest+json');
// All URLs are RELATIVE — they resolve against whatever host/scheme the
// manifest was fetched from (Tailscale HTTPS, LAN IP, or localhost), so
// icons and start_url always load correctly without guessing the scheme.
echo json_encode([
    'name'             => 'C F Trading POS — Owner',
    'short_name'       => 'Owner',
    'description'      => 'Owner dashboard for C F Trading ENT — sales, alerts, staff and prices',
    'start_url'        => 'owner.html',
    'scope'            => './',
    'display'          => 'standalone',
    'orientation'      => 'portrait',
    'background_color' => '#0f172a',
    'theme_color'      => '#1e3c72',
    'icons'            => [
        ['src' => 'assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
]);
