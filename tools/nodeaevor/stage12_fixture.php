<?php
/** Disposable fixture only: renders the exact view source through a tiny, deliberately limited Blade-like syntax adapter. Not a substitute for Laravel Blade. */
require __DIR__.'/../../app/Services/NodeAevor/Stage12/Workspace.php';
require __DIR__.'/../../app/Services/NodeAevor/Stage11/Projection.php';
use Pterodactyl\Services\NodeAevor\Stage12\Workspace as W;
if(PHP_SAPI!=='cli')exit(1);
function route(string $name,mixed $params=[]):string{$paths=['nodeaevor.staff.monitoring'=>'/staff/monitoring','nodeaevor.staff.monitoring.detail'=>'/staff/monitoring/{id}','nodeaevor.staff.monitoring.hour'=>'/staff/monitoring/{id}/hour','nodeaevor.staff.infrastructure'=>'/staff/infrastructure'];$path=$paths[$name]??'/fixture/owner';$params=is_array($params)?$params:['id'=>$params];if(str_contains($path,'{id}')){$path=str_replace('{id}',(string)($params['id']??1),$path);unset($params['id']);}return $path.($params?'?'.http_build_query($params):'');}
function auth(){return new class{function user(){return (object)['root_admin'=>true];}};}
final class Rows {public function __construct(private array $data){}public function get($id){return $this->data[$id]??null;}public function links(){return 'Fixture page 1';}}
function esc($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function expression(string $s,int &$i):string {while(ctype_space($s[$i]??''))$i++;if(($s[$i]??'')!=='(')throw new RuntimeException('Expected expression');$start=++$i;$depth=1;$q=null;for(;$i<strlen($s);$i++){$c=$s[$i];if($q!==null){if($c==='\\'){$i++;continue;}if($c===$q)$q=null;continue;}if($c==='"'||$c==="'"){$q=$c;continue;}if($c==='(')$depth++;if($c===')'&&--$depth===0){$x=substr($s,$start,$i-$start);$i++;return $x;}if($c!==')'&&$c!=='('){/* no depth change */}}throw new RuntimeException('Unclosed expression');}
function compileFixture(string $s):string {
 $out='';$i=0;$stack=[];$counter=0;
 while($i<strlen($s)){
  if(substr($s,$i,2)==='{{'){$end=strpos($s,'}}',$i+2);if($end===false)throw new RuntimeException('Unclosed echo');$out.='<?php echo esc('.trim(substr($s,$i+2,$end-$i-2)).'); ?>';$i=$end+2;continue;}
  if($s[$i]==='@'&&preg_match('/\G@([a-zA-Z]+)/A',$s,$m,0,$i)){$d=$m[1];$i+=strlen($m[0]);
   if(in_array($d,['php','foreach','forelse','if','selected','checked'],true)){$x=expression($s,$i);$out.=match($d){'php'=>"<?php $x; ?>",'foreach'=>"<?php foreach($x): ?>",'if'=>"<?php if($x): ?>",'selected'=>"<?php if($x)echo ' selected'; ?>",'checked'=>"<?php if($x)echo ' checked'; ?>",'forelse'=>(function()use(&$stack,&$counter,$x){$k='__empty'.(++$counter);$stack[]=$k;return '<?php $'.$k.'=true; foreach('.$x.'): $'.$k.'=false; ?>';})()};continue;}
   $out.=match($d){'else'=>'<?php else: ?>','endif','endforelse'=>'<?php endif; ?>','endforeach'=>'<?php endforeach; ?>','empty'=>'<?php endforeach; if($'.array_pop($stack).'): ?>',default=>throw new RuntimeException('Unsupported fixture directive '.$d)};continue;
  }$out.=$s[$i++];
 }return $out;
}
function renderFixture(string $view, array $vars, string $path): void
{
    extract($vars, EXTR_SKIP);
    $template = file_get_contents(__DIR__ . '/../../resources/views/admin/nodeaevor/' . $view . '.blade.php');
    // These fragments now inherit the standalone shell. Keep the fixture
    // scoped to the workspace rather than interpreting layout directives.
    $parts = explode("@section('workspace')", $template);
    if (count($parts) !== 2 || !str_starts_with($parts[0], "@extends('layouts.standalone')")
        || !str_ends_with(rtrim($parts[1]), '@endsection')) {
        throw new RuntimeException('Unexpected monitoring template layout.');
    }
    $workspace = substr(rtrim($parts[1]), 0, -strlen('@endsection'));
    ob_start();
    try {
        eval('?>' . compileFixture($workspace));
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    file_put_contents($path, $html);
}
$fixture=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);$out=$argv[2];if(!is_dir($out))mkdir($out,0700,true);$observed=time();$stale=300;$items=$fixture['nodes'];$locations=[1=>'West',2=>'Central',3=>'East'];foreach($items as &$i){$i+=['mode'=>$i['fresh']?'fork':'stock','observed_at'=>$observed-30,'heartbeat'=>$observed-60,'sampled_at'=>$observed-60,'memory_overallocate'=>0,'disk_overallocate'=>0];if($i['id']===3)$i['mode']='fork';}unset($i);$fleet=W::fleet($items);$v=['sort'=>'name','direction'=>'asc'];$fleetReturn=$v;$owner=true;$compare=[$items[0],$items[1]];$nodes=new Rows([]);$assigned=(object)['servers'=>3,'memory'=>4096,'disk'=>2000,'unbounded'=>0];$inbound=(object)['servers'=>1,'memory'=>1024,'disk'=>1000,'unbounded'=>0];$reserved=new Rows([1=>$assigned,2=>$assigned]);$incoming=new Rows([1=>$inbound]);
$vars=compact('items','locations','fleet','v','fleetReturn','owner','compare','nodes','reserved','incoming','observed','stale');renderFixture('monitoring',$vars,$out.'/fleet.html');$vars['items']=array_values(array_filter($items,fn($i)=>$i['id']!==1));$vars['fleet']=W::fleet($vars['items']);$vars['compare']=[$items[1]];renderFixture('monitoring',$vars,$out.'/fleet-revoked.html');
$item=$items[0];$item+=['created_at'=>'Fixture','inventory'=>['version'=>'Fixture 1','logical_cpus'=>4,'containers_running'=>3],'kernel'=>'Synthetic','cpu_model'=>'Fixture CPU','memory'=>['total_bytes'=>8000,'available_bytes'=>4000],'swap'=>null,'filesystem'=>['total_bytes'=>10000,'available_bytes'=>9000],'root_filesystem'=>null];$item['metrics']+=['cpu'=>['cpu'=>30,'cpu0'=>20,'cpu1'=>40],'disk_io'=>['sda'=>['read_bytes_per_second'=>1000,'write_bytes_per_second'=>500]],'network'=>['eth0'=>['receive_bytes_per_second'=>1000,'transmit_bytes_per_second'=>500,'speed_bps'=>1000000]],'uptime_seconds'=>4000,'load'=>[0.2,0.3,0.4],'temperatures_c'=>[43],'score'=>['score'=>91,'coverage'=>1,'factors'=>['cpu'=>100]]];$history=[];$trend=null;$hours=6;$events=[(object)['observed_at'=>$observed,'kind'=>'health','state'=>'reachable']];$raw=[];$charts=['cpu'=>$fixture['chart'],'memory'=>$fixture['chart'],'filesystem'=>$fixture['chart'],'latency'=>$fixture['chart']];$liveChart=$fixture['minute'];$options=[];$series=null;$ports=(object)['free'=>9,'total'=>12];$servers=[(object)['id'=>10,'name'=>'Fixture game server','status'=>null,'memory'=>1024,'disk'=>1000]];$location='West';
$detail=compact('item','history','trend','hours','events','raw','charts','liveChart','options','series','assigned','inbound','ports','servers','owner','location','observed','stale','fleetReturn');renderFixture('monitor-detail',$detail,$out.'/detail.html');$detail['item']['fresh']=false;$detail['item']['health']='unreachable';$detail['item']['outcome']='network';$detail['item']['probe_fresh']=true;renderFixture('monitor-detail',$detail,$out.'/detail-down.html');echo "Rendered real templates with synthetic fixture data (standalone syntax adapter, not Laravel).\n";
