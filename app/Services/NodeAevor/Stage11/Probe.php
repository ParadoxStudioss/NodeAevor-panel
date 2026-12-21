<?php
namespace Pterodactyl\Services\NodeAevor\Stage11;
use Pterodactyl\Models\Node;
use GuzzleHttp\Client;

final class Probe implements NodeProbe
{
    public function read(Node $node):array {
        if($node->scheme!=='https')return ['outcome'=>'configuration','latency'=>null];
        try{$client=new Client(['base_uri'=>$node->getConnectionAddress(),'verify'=>true,'allow_redirects'=>false,'http_errors'=>false,'connect_timeout'=>2,'timeout'=>5,'headers'=>['Authorization'=>'Bearer '.$node->getDecryptedKey(),'Accept'=>'application/json','Accept-Encoding'=>'identity']]);}catch(\Throwable){return ['outcome'=>'configuration','latency'=>null];}
        $start=microtime(true);$request=function(string $path)use($client){$deadline=microtime(true)+5;$r=$client->get($path,['stream'=>true,'read_timeout'=>2]);$code=$r->getStatusCode();$body=$r->getBody();try{if($code!==200)return [$code,null];$raw='';while(!$body->eof()){if(microtime(true)>$deadline||strlen($raw)>262144)throw new \RuntimeException('oversized');$chunk=$body->read(8192);if($chunk==='')throw new \RuntimeException('incomplete');$raw.=$chunk;}if(microtime(true)>$deadline||strlen($raw)>262144)throw new \RuntimeException('oversized');try{return [$code,json_decode($raw,true,32,JSON_THROW_ON_ERROR)];}catch(\JsonException){return [$code,null];}}finally{$body->close();}};
        try{return ProbePolicy::negotiate($request,time())+['latency'=>round((microtime(true)-$start)*1000,1)];}
        catch(\GuzzleHttp\Exception\ConnectException $e){$errno=$e->getHandlerContext()['errno']??null;return ['outcome'=>ProbePolicy::transportError(is_int($errno)?$errno:null,$e->getMessage()),'latency'=>null];}catch(\Throwable){return ['outcome'=>'error','latency'=>null];}
    }
}
