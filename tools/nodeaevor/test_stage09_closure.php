<?php
foreach(['TemplateManifest','StaffAccountPolicy','DataClonePlan','ModuleRegistry','ModuleLifecycle','InventoryModuleV11','SignedModuleCatalog'] as $name) require __DIR__.'/../../app/Services/NodeAevor/Stage09/'.$name.'.php';
use Pterodactyl\Services\NodeAevor\Stage09\StaffAccountPolicy as S;
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
$members=[(object)['role_id'=>3,'revision'=>7,'expires_at'=>null],(object)['role_id'=>2,'revision'=>4,'expires_at'=>1234]];
$d=S::review(5,false,true,$members);
check($d===S::review(5,false,true,array_reverse($members)),'stable sorted role review');
check(S::eligible(1,5,false,$d,$d),'eligible non-root offboard');
check(!S::eligible(5,5,false,$d,$d),'self offboard refused');check(!S::eligible(1,5,true,$d,$d),'root offboard refused');
check(!S::eligible(1,5,false,'bad',$d),'malformed digest refused');
check($d!==S::review(5,false,false,$members),'MFA drift invalidates review');check($d!==S::review(6,false,true,$members),'account substitution invalidates review');
$changed=clone $members[0];$changed->revision++;check($d!==S::review(5,false,true,[$changed,$members[1]]),'role revision drift invalidates review');
$changed=clone $members[1];$changed->expires_at++;check($d!==S::review(5,false,true,[$members[0],$changed]),'expiry drift invalidates review');
check($d!==S::review(5,false,true,[$members[0]]),'role removal invalidates review');
$controller=file_get_contents(__DIR__.'/../../app/Http/Controllers/Api/Remote/Servers/ServerDetailsController.php');check(str_contains($controller,"config('nodeaevor.stage09.correlated_install')")&&str_contains($controller,"table('nodeaevor_install_attempts')->where('state', 'reserved')"),'legacy reset excludes correlated attempts');
$base=(object)['id'=>1,'owner_id'=>2,'node_id'=>3,'status'=>null,'uuid'=>'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa','disk'=>10];$target=clone $base;$target->id=2;$target->uuid='bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';
$entry=['path'=>'region/data.bin','size'=>5,'sha256'=>hash('sha256','hello')];$clone=\Pterodactyl\Services\NodeAevor\Stage09\DataClonePlan::class;
$plan=$clone::build($base,$target,'world',[$entry]);check($plan['bytes']===5&&$plan['destination_disk_bytes']===10485760,'reviewed data plan and disk budget');
foreach(['../x','config.yml','password.txt','/etc/passwd','region//x','foo.js'] as $path)check(!$clone::path($path),'reject path '.$path);
foreach(['owner_id','node_id','status','id','uuid'] as $field){$bad=clone $target;$bad->$field=$field==='status'?'installing':($field==='uuid'?$base->uuid:($field==='id'?1:99));try{$clone::build($base,$bad,'world',[$entry]);$ok=false;}catch(InvalidArgumentException){$ok=true;}check($ok,'reject scope change '.$field);}
$m=\Pterodactyl\Services\NodeAevor\Stage09\ModuleLifecycle::class;$r=\Pterodactyl\Services\NodeAevor\Stage09\ModuleRegistry::class;$id=$m::INVENTORY;$release=$r::release($id,'1.1.0');check($release!==null,'bundled artifact digest');
$catalog=['modules'=>[$id=>$release+['matches_bundled'=>true]]];$old=$m::transition([],$id,'enable');$new=$m::transition($old,$id,'update',null,$catalog);check($new['installed'][$id]['settings']['schema']===2,'version migration');check($m::widget($new,false,true,['Installing'=>2])['count']===2,'new executable widget');check($m::widget($new,true,true,[])===null,'safe mode disables new executable');check($m::rollback($old)['installed'][$id]['version']==='1.0.0','version rollback');check($r::release($id,'9.0.0')===null,'unbundled executable refused');
$catalog['modules'][$id]['artifact_sha256']=str_repeat('0',64);try{$m::transition($old,$id,'update',null,$catalog);$ok=false;}catch(InvalidArgumentException){$ok=true;}check($ok,'artifact substitution refused');
$event=\Pterodactyl\Services\NodeAevor\Stage09\InventoryModuleV11::event(['server_id'=>1,'event'=>'callback_failure','created_at'=>'now','password'=>'secret']);check(!array_key_exists('password',$event),'event projection excludes credentials');
echo "Stage 09 closure: $n checks passed.\n";
