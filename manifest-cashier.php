<?php
header('Content-Type: application/manifest+json');
echo json_encode([
    'id'               => '/cashier',
    'name'             => 'ShelfSense POS – Cashier',
    'short_name'       => 'ShelfSense Cashier',
    'description'      => 'Fast mobile point of sale for ShelfSense POS staff',
    'start_url'        => 'cashier.html',
    'scope'            => 'cashier.html',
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
