<?php
header('Content-Type: application/manifest+json');
echo json_encode([
    'name'             => 'C F Trading POS — Owner',
    'short_name'       => 'Owner',
    'description'      => 'Owner dashboard for C F Trading ENT — sales, alerts, staff and prices',
    'start_url'        => './',
    'scope'            => './',
    'display'          => 'standalone',
    'orientation'      => 'portrait',
    'background_color' => '#0f172a',
    'theme_color'      => '#1e3c72',
    'icons'            => [
        ['src' => '../assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '../assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '../assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
]);
