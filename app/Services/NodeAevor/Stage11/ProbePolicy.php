<?php
namespace Pterodactyl\Services\NodeAevor\Stage11;

final class ProbePolicy {
    /** Only explicit capability absence permits stock fallback. Auth failures, malformed data and outages never do. */
    public static function negotiate(callable $request,int $now):array {
        [$code,$data]=$request('/api/nodeaevor/telemetry');$mode='fork';
        if(in_array($code,[404,405,501],true)){[$code,$data]=$request('/api/system?v=2');$mode='stock';}
        if(in_array($code,[401,403],true))return ['outcome'=>'auth'];
        if($code!==200||!is_array($data))return ['outcome'=>'probe_error'];
        if($mode==='fork'&&($data['capability']??null)!=='nodeaevor.telemetry.v1')return ['outcome'=>'ok','mode'=>'unsupported','inventory'=>[],'sample'=>null];
        $sample=$mode==='fork'&&is_array($data['sample']??null)?TelemetryPolicy::sample($data['sample'],$now):null;
        $inv=$mode==='fork'?($data['inventory']??[]):$data;
        if($mode==='stock'&&!is_array($inv['system']??null)){
            // Legacy /api/system shape; preserve only explicitly supported fields.
            if(!is_string($inv['version']??null))return ['outcome'=>'probe_error'];
            $inventory=TelemetryPolicy::inventory(['version'=>$inv['version'],'system'=>['architecture'=>$inv['architecture']??null,'cpu_threads'=>$inv['cpu_count']??null,'kernel_version'=>$inv['kernel_version']??null,'os'=>$inv['os']??null]],true);
        }else $inventory=TelemetryPolicy::inventory(is_array($inv)?$inv:[],$mode==='stock');
        return ['outcome'=>'ok','mode'=>$mode,'inventory'=>$inventory,'sample'=>$sample,'crash_signals'=>$mode==='fork'?($data['crash_signals']??null):null];
    }
    public static function transportError(?int $errno,string $detail=''):string{return in_array($errno,[51,58,60,77,83,90,91],true)||preg_match('/certificate verify failed|certificate verification failed|certificate has expired|SSL certificate problem|peer certificate/i',$detail)?'configuration':'error';}
}
