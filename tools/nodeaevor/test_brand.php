<?php
require __DIR__ . '/../../app/Support/Branding/Brand.php';
use Pterodactyl\Support\Branding\Brand;
$checks = 0;
function check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
    echo "PASS $label\n";
}
$default = Brand::resolve([], 'Pterodactyl');
check($default['name'] === 'NodeAevor', 'default brand');
check(Brand::resolve([], 'Example Hosting')['name'] === 'Example Hosting', 'preserve existing custom app name');
$published = ['version'=>1,'name'=>'Acme & Partners','title'=>'Acme console','support_url'=>'https://example.com/help','accent'=>'#2459B9','footer'=>'Acme Ltd'];
$resolved = Brand::resolve($published, 'Old name');
check($resolved['name'] === 'Acme & Partners' && $resolved['title'] === 'Acme console', 'published name and title');
check($resolved['supportUrl'] === 'https://example.com/help', 'HTTPS support URL');
check(!array_key_exists('password', Brand::resolve($published + ['password'=>'secret'], null)), 'projection excludes secrets');
check(Brand::resolve(['version'=>2,'name'=>'Future'], null)['name'] === 'NodeAevor', 'unsupported schema fails safe');
check(Brand::preview($published,['name'=>'Draft'])['name'] === 'Draft' && Brand::resolve($published)['name'] === 'Acme & Partners', 'draft isolated');
foreach (['javascript:alert(1)', '//evil.test/', 'http://example.test', 'https://user:password@example.test', 'https://example.test\\@evil.test', "https://example.test/\n"] as $url) {
    check(Brand::resolve(['version'=>1,'support_url'=>$url])['supportUrl'] === null, 'reject unsafe URL ' . json_encode($url));
}
foreach (['<script>alert(1)</script>', "foo\nbar", str_repeat('x', 101), ['bad']] as $value) {
    check(Brand::resolve(['version'=>1,'name'=>$value])['name'] === 'NodeAevor', 'reject malformed name');
}
check(Brand::resolve(['version'=>1,'accent'=>'red;display:none','canvas'=>'#FFFFFF'])['accent'] === $default['accent'], 'reject CSS injection');
check(Brand::resolve(['version'=>1,'canvas'=>'#FFFFFF'])['canvas'] === $default['canvas'], 'reject unreadable canvas');
foreach (['#5484EA','#FFFFFF','#000000','#888888','#FF0000'] as $color) {
    $brand=Brand::resolve(['version'=>1,'accent'=>$color]);
    check(Brand::contrast($brand['accent'],$brand['onAccent']) >= 4.5, 'accent contrast ' . $color);
}
$dir=sys_get_temp_dir().'/na-brand-test-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
try {
    $png = file_get_contents(__DIR__.'/../../public/nodeaevor/branding/mark-32.png');
    $name = hash('sha256',$png).'.png';
    file_put_contents($dir.'/'.$name,$png);
    check(Brand::resolve(['version'=>1,'favicon'=>$name],null,$dir)['favicon'] === '/nodeaevor/brand-assets/'.$name,'verified local PNG');
    file_put_contents($dir.'/'.$name,'tampered');
    check(Brand::resolve(['version'=>1,'favicon'=>$name],null,$dir)['favicon'] === $default['favicon'],'reject tampered asset');
    unlink($dir.'/'.$name);
    symlink(__DIR__.'/../../public/nodeaevor/branding/mark-32.png',$dir.'/'.$name);
    check(Brand::resolve(['version'=>1,'favicon'=>$name],null,$dir)['favicon'] === $default['favicon'],'reject asset symlink');
    unlink($dir.'/'.$name);
    $svg='<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
    $bad=hash('sha256',$svg).'.png'; file_put_contents($dir.'/'.$bad,$svg);
    check(Brand::resolve(['version'=>1,'favicon'=>$bad],null,$dir)['favicon'] === $default['favicon'],'reject active content disguised as PNG');
    unlink($dir.'/'.$bad);
    foreach (['../../foo.png','https://evil.test/icon.png','mark.svg','data:image/png;base64,abc'] as $asset) {
        check(Brand::resolve(['version'=>1,'favicon'=>$asset],null,$dir)['favicon'] === $default['favicon'],'reject arbitrary asset path');
    }
} finally { foreach (glob($dir.'/*') as $f) unlink($f); rmdir($dir); }
echo "$checks brand checks passed\n";
