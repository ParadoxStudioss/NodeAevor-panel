<?php
require __DIR__.'/../../app/Services/NodeAevor/ClientAssets.php';
use Pterodactyl\Services\NodeAevor\ClientAssets;
$dir = sys_get_temp_dir().'/na-client-assets-'.bin2hex(random_bytes(6));
mkdir($dir);
function expect(bool $actual, bool $expected, string $label): void {
    if ($actual !== $expected) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
try {
    expect(ClientAssets::ready($dir), false, 'missing manifest');
    file_put_contents($dir.'/manifest.json', '{');
    expect(ClientAssets::ready($dir), false, 'malformed manifest');
    file_put_contents($dir.'/manifest.json', json_encode(['main.js'=>['src'=>'/assets/bundle.test.js']]));
    expect(ClientAssets::ready($dir), false, 'missing main bundle');
    touch($dir.'/bundle.test.js');
    expect(ClientAssets::ready($dir), false, 'empty main bundle');
    file_put_contents($dir.'/bundle.test.js', 'void 0;');
    expect(ClientAssets::ready($dir), true, 'valid main bundle');
    $manifest=['main.js'=>['src'=>'/assets/bundle.test.js','integrity'=>'sha384-'.base64_encode(hash_file('sha384',$dir.'/bundle.test.js',true))]];
    file_put_contents($dir.'/manifest.json',json_encode($manifest));
    expect(ClientAssets::verify($dir),true,'valid integrity manifest');
    file_put_contents($dir.'/bundle.test.js','tampered');
    expect(ClientAssets::verify($dir),false,'modified bundle refused');
    file_put_contents($dir.'/bundle.test.js','void 0;');
    $manifest['chunk.js']=['src'=>'/assets/chunk.js','integrity'=>'sha384-missing'];
    file_put_contents($dir.'/manifest.json',json_encode($manifest));
    expect(ClientAssets::verify($dir),false,'missing lazy chunk refused');

    file_put_contents($dir.'/manifest.json', json_encode(['main.js'=>['src'=>'https://example.invalid/bundle.test.js']]));
    expect(ClientAssets::ready($dir), false, 'external URL refused');
    file_put_contents($dir.'/manifest.json', json_encode(['main.js'=>['src'=>'/assets/../bundle.test.js']]));
    expect(ClientAssets::ready($dir), false, 'path traversal refused');
} finally {
    foreach (glob($dir.'/*') as $file) unlink($file);
    rmdir($dir);
}
