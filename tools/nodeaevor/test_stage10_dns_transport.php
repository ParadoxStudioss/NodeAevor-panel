<?php
namespace Illuminate\Support\Facades {
 class Http {
  public static array $calls=[],$responses=[];private array $meta=[];
  public static function withToken($t){$o=new self;$o->meta['token']=$t;return $o;}
  public function acceptJson(){return $this;}public function asJson(){return $this;}public function withOptions($v){$this->meta['options']=$v;return $this;}public function connectTimeout($v){return $this;}public function timeout($v){return $this;}
  public function send($method,$url,$args){self::$calls[]=[$method,$url,$args,$this->meta];$r=array_shift(self::$responses);if($r instanceof \Throwable)throw $r;return new class($r){public function __construct(private $r){}public function successful(){return $this->r['http']??true;}public function json($k=null){return $k===null?$this->r:($this->r[$k]??null);}};}
 }
}
namespace {
 function config($k){return ['nodeaevor.stage10.dns'=>true,'nodeaevor.stage10.dns_zone'=>str_repeat('a',32),'nodeaevor.stage10.dns_token'=>str_repeat('b',40)][$k]??null;}
 require __DIR__.'/../../app/Services/NodeAevor/Stage10/CloudflareDns.php';
 use Illuminate\Support\Facades\Http;
 use Pterodactyl\Services\NodeAevor\Stage10\CloudflareDns;
 $n=0;function check($ok,$label){global $n;if(!$ok)throw new \RuntimeException($label);$n++;echo "PASS $label\n";}function refuse($f){try{$f();return false;}catch(\RuntimeException|\InvalidArgumentException){return true;}}
 $p=new CloudflareDns;$record=['type'=>'A','name'=>'play.example.net','content'=>'8.8.8.8','ttl'=>300,'proxied'=>false];$marker='nodeaevor:fixture';$id=str_repeat('c',32);
 Http::$responses[]=['success'=>true,'result'=>[],'result_info'=>['total_pages'=>1]];check($p->find($record['name'],'A')===[],'empty exact DNS lookup');$call=Http::$calls[0];check($call[0]==='GET'&&$call[1]==='https://api.cloudflare.com/client/v4/zones/'.str_repeat('a',32).'/dns_records','fixed API destination');check($call[3]['options']['allow_redirects']===false,'redirects refused');
 Http::$responses[]=['success'=>true,'result'=>['id'=>$id]];$p->create($record,$marker);check(Http::$calls[1][0]==='POST'&&Http::$calls[1][2]['json']['comment']===$marker,'create includes ownership marker');
 Http::$responses[]=['success'=>true,'result'=>['id'=>$id]];$p->update($id,$record,$marker);check(Http::$calls[2][0]==='PATCH'&&str_ends_with(Http::$calls[2][1],'/'.$id),'update exact provider ID');
 Http::$responses[]=['success'=>true,'result'=>['id'=>$id]];$p->delete($id);check(Http::$calls[3][0]==='DELETE','delete exact provider ID');check(refuse(fn()=>$p->delete('../unrelated')),'invalid record id rejected');
 Http::$responses[]=['success'=>true,'result'=>[],'result_info'=>['total_pages'=>2]];check(refuse(fn()=>$p->find($record['name'],'A')),'incomplete pages refused');
 Http::$responses[]=['success'=>true,'result'=>[['name'=>'other.example.net','type'=>'A']],'result_info'=>['total_pages'=>1]];check(refuse(fn()=>$p->find($record['name'],'A')),'out-of-scope provider result refused');
 Http::$responses[]=new \RuntimeException('sensitive token');$before=count(Http::$calls);try{$p->create($record,$marker);$ok=false;}catch(\RuntimeException $e){$ok=!str_contains($e->getMessage(),'sensitive token');}check($ok&&count(Http::$calls)===$before+1,'ambiguous mutation not retried and error redacted');
 echo "Stage 10 DNS transport: $n checks passed.\n";
}
