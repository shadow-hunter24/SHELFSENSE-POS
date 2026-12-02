<?php
header('Content-Type: application/manifest+json');
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$base = $scheme . '://' . $host;
echo json_encode([
    'name'             => 'C F Trading POS — Cashier',
    'short_name'       => 'Cashier',
    'description'      => 'Fast mobile point of sale for C F Trading ENT staff',
    'start_url'        => $base . '/cashier.html',
    'scope'            => $base . '/',
    'display'          => 'standalone',
    'orientation'      => 'portrait',
    'background_color' => '#0f172a',
    'theme_color'      => '#1e3c72',
    'icons'            => [
        ['src' => $base . '/assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $base . '/assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $base . '/assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
]);
