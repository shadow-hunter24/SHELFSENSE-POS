<?php
// Simple ICO writer from a PNG source
// Creates a 256x256 ICO file (single image) suitable for Electron
$base = __DIR__;
$pngFile = $base . '/assets/shelfsense-256.png';
$icoFile = $base . '/assets/shelfsense.ico';

$img = imagecreatefrompng($pngFile);
if (!$img) { echo "Cannot load PNG\n"; exit(1); }

// Get image data as 32-bit BGRA BMP (ICO format)
ob_start();
imagepng($img, null, 9);
$pngData = ob_get_clean();
imagedestroy($img);

$pngSize   = strlen($pngData);
$headerSize = 6;   // ICONDIR
$entrySize  = 16;  // ICONDIRENTRY
$dataOffset = $headerSize + $entrySize;

// ICONDIR header: reserved=0, type=1 (icon), count=1
$header = pack('vvv', 0, 1, 1);

// ICONDIRENTRY: width=0 (256), height=0 (256), colorCount=0,
// reserved=0, planes=1, bitCount=32, bytesInRes, imageOffset
$entry = pack('CCCCvvVV', 0, 0, 0, 0, 1, 32, $pngSize, $dataOffset);

file_put_contents($icoFile, $header . $entry . $pngData);
echo "Written: $icoFile (" . filesize($icoFile) . " bytes)\n";

// Also copy to desktop folder
copy($icoFile, $base . '/desktop/shelfsense.ico');
echo "Copied to desktop/shelfsense.ico\n";
