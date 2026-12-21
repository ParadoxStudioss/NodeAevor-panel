<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage16;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class PublisherTransport
{
    public static function validateBatch(string $url,array $request):void{
        $key=match($url){'https://api.curseforge.com/v1/mods'=>'modIds','https://api.curseforge.com/v1/mods/files'=>'fileIds',default=>null};
        if(!$key||array_keys($request)!==[$key]||!is_array($request[$key])||!array_is_list($request[$key])||count($request[$key])<1||count($request[$key])>50)throw new \InvalidArgumentException('Invalid publisher batch request.');
        $last=0;foreach($request[$key] as $id){if(!is_int($id)||$id<=$last||$id>2147483647)throw new \InvalidArgumentException('Invalid publisher batch ID.');$last=$id;}
    }
    private ?float $started=null;
    private int $requests=0;
    public function fetch(string $url,?array $request=null,bool $archive=false): array {
        if($request!==null)self::validateBatch($url,$request);
        $limit=$archive?PackZip::MAX_BYTES:4194304;
        if($archive&&($request!==null||!in_array(parse_url($url,PHP_URL_HOST),['cdn.modrinth.com','edge.forgecdn.net','media.forgecdn.net'],true)))throw new PublisherUnavailable();
        $this->started??=microtime(true);if(microtime(true)-$this->started>20||++$this->requests>40)throw new PublisherUnavailable();
        Metadata::url($url);$host=parse_url($url,PHP_URL_HOST);$agent=config('nodeaevor.stage16.user_agent');
        if(!is_string($agent)||strlen($agent)<10||strlen($agent)>200||preg_match('/[\r\n]/',$agent))throw new PublisherUnavailable();
        $headers=['User-Agent'=>$agent,'Accept'=>'application/json, application/xml, text/plain'];
        if(in_array($host,['cdn.modrinth.com','edge.forgecdn.net','media.forgecdn.net'],true))$headers['Accept']='application/octet-stream, application/zip, */*';
        if($host==='api.curseforge.com'){
            $key=config('nodeaevor.stage16.curseforge_key');if(!is_string($key)||$key==='')throw new PublisherUnavailable();$headers['x-api-key']=$key;
        }
        $cacheKey='nodeaevor:stage16:'.hash('sha256',$request===null?$url:$url."\n".json_encode($request,JSON_THROW_ON_ERROR));
        if(!$archive&&is_array($cached=Cache::get($cacheKey))&&($cached['observed']??0)>=time()-300)return $cached;
        try{
            $client=Http::withHeaders($headers)->withOptions(['allow_redirects'=>false,'verify'=>true,'stream'=>true,'read_timeout'=>4,'proxy'=>'','decode_content'=>true])->connectTimeout(3)->timeout(8);
            $response=$request===null?$client->get($url):$client->post($url,$request);
            if($response->status()!==200)throw new PublisherUnavailable($response->status());
            $stream=$response->toPsrResponse()->getBody();$body='';$start=microtime(true);
            try{while(!$stream->eof()){if(microtime(true)-$start>8||strlen($body)>$limit)throw new PublisherUnavailable();$chunk=$stream->read(65536);if($chunk===''&&!$stream->eof())throw new PublisherUnavailable();$body.=$chunk;}}finally{$stream->close();}
            if(strlen($body)>$limit)throw new PublisherUnavailable();
        }catch(PublisherUnavailable $e){throw $e;}catch(\Throwable){throw new PublisherUnavailable();}
        $result=['body'=>$body,'observed'=>time()];if(!$archive)Cache::put($cacheKey,$result,300);return $result;
    }
}
