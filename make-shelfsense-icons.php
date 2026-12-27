<?php
$base = __DIR__;
$src = imagecreatefromjpeg($base . '/assets/shelfsense.jpeg');
if (!$src) { echo "Cannot load shelfsense.jpeg\n"; exit(1); }
$sw = imagesx($src); $sh = imagesy($src);

function make_icon($src, $sw, $sh, $size, $out) {
    $img = imagecreatetruecolor($size, $size);
    $bg  = imagecolorallocate($img, 15, 23, 42);
    imagefill($img, 0, 0, $bg);
    $margin = (int)round($size * 0.08);
    $inner  = $size - 2 * $margin;
    $ratio  = min($inner / $sw, $inner / $sh);
    $w = (int)round($sw * $ratio);
    $h = (int)round($sh * $ratio);
    $x = (int)round(($size - $w) / 2);
    $y = (int)round(($size - $h) / 2);
    imagecopyresampled($img, $src, $x, $y, 0, 0, $w, $h, $sw, $sh);
    imagepng($img, $out, 9);
    imagedestroy($img);
    echo "Written: $out\n";
}

make_icon($src, $sw, $sh, 192, $base . '/assets/icon-192.png');
make_icon($src, $sw, $sh, 512, $base . '/assets/icon-512.png');
make_icon($src, $sw, $sh, 180, $base . '/assets/apple-touch-icon.png');
make_icon($src, $sw, $sh, 256, $base . '/assets/shelfsense-256.png');
imagedestroy($src);
echo "Done\n";
