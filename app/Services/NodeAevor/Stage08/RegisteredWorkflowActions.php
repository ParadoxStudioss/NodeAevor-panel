<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage08;

/** Operator-registered fixed effects. Definitions may reference IDs, never URLs, headers or message bodies. */
final class RegisteredWorkflowActions
{
    public static function lookup(array $registry,string $server,array $node): array
    {
        $c=$node['config'];$kind=$node['kind'];
        $key=match($kind){'http'=>$c['endpoint'].':'.$c['template'],'notification'=>$c['destination'].':'.$c['template'],'maintenance','update_request'=>$c['policy'],default=>throw new \InvalidArgumentException('Unsupported registered effect.')};
        $item=$registry[$server][$kind][$key]??null;
        if(!is_array($item)){throw new \InvalidArgumentException('Workflow action is not registered for this server.');}
        if($kind==='http'){return self::httpPolicy($item);}
        if(array_keys($item)!==['message']||!is_string($item['message'])||trim($item['message'])===''||strlen($item['message'])>512||!preg_match('//u',$item['message'])||preg_match('/[\p{Cc}\p{Cf}]/u',$item['message'])){throw new \InvalidArgumentException('Invalid registered workflow template.');}
        return $item;
    }
    public static function httpPolicy(array $item):array
    {
        if(array_diff(array_keys($item),['url','ip','method','body'])||!isset($item['url'],$item['ip'],$item['method'])||!is_string($item['url'])||strlen($item['url'])>1024||preg_match('/[\x00-\x20\x7f\\\\]/',$item['url'])){throw new \InvalidArgumentException('Invalid HTTP registration.');}
        $url=parse_url($item['url']);
        if(!is_array($url)||($url['scheme']??null)!=='https'||($url['port']??443)!==443||!isset($url['host'])||array_intersect(['user','pass','fragment','query'],array_keys($url))||!preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/iD',$url['host'])){throw new \InvalidArgumentException('HTTPS named host required.');}
        // Explicit public IPv4 pin. Reject private, reserved, shared address space, multicast and link-local.
        if(!is_string($item['ip'])||!filter_var($item['ip'],FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)||!self::publicAddress($item['ip'])){throw new \InvalidArgumentException('Public IPv4 pin required.');}
        if(!in_array($item['method'],['GET','POST'],true)||isset($item['body'])&&(!is_string($item['body'])||strlen($item['body'])>8192||($item['method']!=='POST'&&$item['body']!==''))){throw new \InvalidArgumentException('Invalid registered HTTP method or body.');}
        return $item+['body'=>'','host'=>strtolower($url['host'])];
    }
    private static function publicAddress(string $ip):bool
    {
        [$a,$b,$c]=array_map('intval',explode('.',$ip));
        return $a>0&&$a<224&&$a!==10&&$a!==127&&!(($a===100&&$b>=64&&$b<=127)||($a===169&&$b===254)||($a===172&&$b>=16&&$b<=31)||($a===192&&in_array($b,[0,168],true))||($a===198&&in_array($b,[18,19],true))||($a===198&&$b===51&&$c===100)||($a===203&&$b===0&&$c===113));
    }
    /** Fixed-IP HTTPS, no proxies, redirects, cookies, credentials or response body retention. */
    public static function send(array $item,int $seconds):string
    {
        if(!function_exists('curl_init')){return 'no_effect';}
        // Validate normalized input again; host is derived, never trusted as input.
        unset($item['host']);$item=self::httpPolicy($item);$ch=curl_init($item['url']);$received=0;
        if(!$ch){return 'no_effect';}
        try{
            $options=[CURLOPT_CUSTOMREQUEST=>$item['method'],CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_RESOLVE=>[$item['host'].':443:'.$item['ip']],CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>min(3,$seconds),CURLOPT_TIMEOUT=>min(15,$seconds),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],CURLOPT_WRITEFUNCTION=>static function($ch,string $data)use(&$received):int{$received+=strlen($data);return $received<=65536?strlen($data):0;}];
            if($item['method']==='POST'){$options[CURLOPT_POSTFIELDS]=$item['body'];}
            if(!curl_setopt_array($ch,$options)){return 'no_effect';}
            $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            // HTTP response proves acknowledgement, not absence of downstream effects. No automatic retry on transport failure.
            if($ok===false){return 'unknown';}
            return $status>=200&&$status<300?'success':'failure';
        }finally{curl_close($ch);}
    }
}
