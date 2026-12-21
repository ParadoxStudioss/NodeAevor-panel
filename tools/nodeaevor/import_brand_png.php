<?php
// Operator-only offline importer. No web route; never read uploads directly from HTTP.
if (PHP_SAPI !== 'cli' || $argc !== 2) { fwrite(STDERR, "Usage: php tools/nodeaevor/import_brand_png.php /local/trusted/image.png\n"); exit(2); }
if (!extension_loaded('gd')) { fwrite(STDERR, "GD extension required.\n"); exit(2); }
$source = $argv[1];
if (!is_file($source) || is_link($source) || filesize($source) > 2097152) throw new RuntimeException('Invalid local image');
$bytes = file_get_contents($source, false, null, 0, 2097153);
if ($bytes === false || strlen($bytes) > 2097152) throw new RuntimeException('Image too large');
$size = @getimagesizefromstring($bytes);
if (!$size || $size[2] !== IMAGETYPE_PNG || $size[0] < 16 || $size[1] < 16 || $size[0] > 1024 || $size[1] > 1024) throw new RuntimeException('Only 16–1024 px PNG files are accepted');
$image = @imagecreatefromstring($bytes);
if (!$image) throw new RuntimeException('PNG decode failed');
imagealphablending($image,false); imagesavealpha($image,true);
ob_start(); $ok = imagepng($image,null,9); $encoded = ob_get_clean();
imagedestroy($image);
if (!$ok || !is_string($encoded) || strlen($encoded) > 2097152) throw new RuntimeException('Re-encoded PNG exceeds cap');
$directory=__DIR__.'/../../public/nodeaevor/brand-assets';
if (!is_dir($directory) || is_link($directory)) throw new RuntimeException('Managed asset directory unavailable');
$name=hash('sha256',$encoded).'.png';
$target=$directory.'/'.$name;
if (is_link($target)) throw new RuntimeException('Unsafe target');
if (is_file($target)) { if(hash_file('sha256',$target)!==substr($name,0,64)) throw new RuntimeException('Existing target checksum mismatch'); echo $name.PHP_EOL; exit; }
// Temporary file has no image contents until complete; then atomically publish a PNG filename.
$temp=tempnam($directory,'.na-');
if ($temp===false) throw new RuntimeException('Unable to allocate asset file');
try {
    chmod($temp,0600);
    if(file_put_contents($temp,$encoded,LOCK_EX)!==strlen($encoded)) throw new RuntimeException('Asset write failed');
    if(!chmod($temp,0644) || !rename($temp,$target)) throw new RuntimeException('Asset publish failed');
} finally { if(is_file($temp)) unlink($temp); }
echo $name.PHP_EOL;
