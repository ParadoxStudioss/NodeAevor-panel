<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage18;

/** Dependency-free bounded JSON-RPC / MCP handshake-era protocol adapter. No dynamic tool registration. */
final class McpProtocol
{
    public const VERSIONS=['2025-11-25','2025-06-18'];
    public const MAX_BODY=32768;

    public static function uuid(mixed $value):bool {
        return is_string($value)&&preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D',$value)===1;
    }
    public static function origin(?string $origin,string $appUrl):bool {
        if($origin===null)return true;
        $u=parse_url($appUrl);
        if(!is_array($u)||($u['scheme']??'')!=='https'||!isset($u['host'])||isset($u['user'])||isset($u['pass']))return false;
        $expected='https://'.$u['host'].(isset($u['port'])&&$u['port']!==443?':'.$u['port']:'');
        return hash_equals($expected,$origin);
    }

    public static function error(mixed $id,int $code,string $message):array {
        return ['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>$code,'message'=>$message]];
    }
    private static function result(mixed $id,array $value):array {return ['jsonrpc'=>'2.0','id'=>$id,'result'=>$value];}
    private static function object(mixed $value):bool {return $value instanceof \stdClass;}
    public static function tools(array $caps):array {
        $empty=['type'=>'object','properties'=>(object)[],'additionalProperties'=>false];
        $id=['type'=>'string','format'=>'uuid','description'=>'Unique operation ID, reused only for the same request.'];
        $op=['type'=>'object','properties'=>['operation'=>$id],'required'=>['operation'],'additionalProperties'=>false];
        $request=['type'=>'object','properties'=>['operation'=>$id,'action'=>['type'=>'string','enum'=>['start','stop','restart']]],'required'=>['operation','action'],'additionalProperties'=>false];
        $tools=[
            ['name'=>'server_inspect','description'=>'Read metadata for the one server bound to this credential. No secrets or credentials.', 'inputSchema'=>$empty,'annotations'=>['readOnlyHint'=>true]],
        ];
        if($caps['metrics']??false)$tools[]=['name'=>'server_resources','description'=>'Read daemon state and resource metrics. observed_at is request time. sample_status describes process readings at Wings. Legacy freshness is unknown. Disk is cached separately.', 'inputSchema'=>$empty,'annotations'=>['readOnlyHint'=>true]];
        if($caps['power']??false){
            $tools[]=['name'=>'request_power_approval','description'=>'Record a pending start, stop, or restart request for designated Owner approval in the Panel. Does not power the server.', 'inputSchema'=>$request,'annotations'=>['readOnlyHint'=>false,'destructiveHint'=>false,'idempotentHint'=>true]];
            $tools[]=['name'=>'power_status','description'=>'Read approval or dispatch receipt state for this credential.', 'inputSchema'=>$op,'annotations'=>['readOnlyHint'=>true]];
            $tools[]=['name'=>'execute_approved_power','description'=>'Dispatch only the exact independently approved operation. Acknowledgment is not proof of final state. Do not retry an uncertain effect.', 'inputSchema'=>$op,'annotations'=>['readOnlyHint'=>false,'destructiveHint'=>true,'idempotentHint'=>true]];
        }
        return $tools;
    }

    public static function validArguments(string $name,\stdClass $args):bool {
        $keys=array_keys(get_object_vars($args));sort($keys);
        return match($name){
            'server_inspect','server_resources'=>$keys===[],
            'request_power_approval'=>$keys===['action','operation']&&self::uuid($args->operation)&&is_string($args->action)&&in_array($args->action,['start','stop','restart'],true),
            'power_status','execute_approved_power'=>$keys===['operation']&&self::uuid($args->operation),
            default=>false,
        };
    }

    /** Returns status and optional JSON-RPC body. Each call has already been authenticated. */
    public static function handle(string $body,?string $version,array $caps,callable $call):array {
        if(strlen($body)>self::MAX_BODY)return [413,self::error(null,-32600,'Request too large')];
        try{$m=json_decode($body,false,12,JSON_THROW_ON_ERROR);}catch(\JsonException){return [400,self::error(null,-32700,'Parse error')];}
        if(!self::object($m)||($m->jsonrpc??null)!=='2.0'||!is_string($m->method??null))return [400,self::error(null,-32600,'Invalid request')];
        $hasId=property_exists($m,'id');$id=$m->id??null;
        if($hasId&&(!is_int($id)&&(!is_string($id)||strlen($id)>128)))return [400,self::error(null,-32600,'Invalid request ID')];
        $params=$m->params??(object)[];
        if(!self::object($params))return [400,self::error($id,-32602,'Invalid params')];
        if($version!==null&&!in_array($version,self::VERSIONS,true))return [400,self::error($id,-32600,'Unsupported protocol version')];
        if(!$hasId) {
            // Notifications never execute tools or return result bodies.
            return in_array($m->method,['notifications/initialized','notifications/cancelled'],true)?[202,null]:[400,self::error(null,-32600,'Unsupported notification')];
        }
        if($m->method==='initialize'){
            if(!is_string($params->protocolVersion??null)||!self::object($params->capabilities??null)||!self::object($params->clientInfo??null)
                ||!is_string($params->clientInfo->name??null)||!is_string($params->clientInfo->version??null))return [200,self::error($id,-32602,'Invalid initialization')];
            $chosen=in_array($params->protocolVersion,self::VERSIONS,true)?$params->protocolVersion:self::VERSIONS[0];
            return [200,self::result($id,['protocolVersion'=>$chosen,'capabilities'=>['tools'=>['listChanged'=>false]],'serverInfo'=>['name'=>'NodeAevor','version'=>'0.1.0'],'instructions'=>'Server-scoped tools only. Power requires designated Owner approval. Never repeat uncertain operations.'])];
        }
        if($m->method==='ping')return [200,['jsonrpc'=>'2.0','id'=>$id,'result'=>(object)[]]];
        if($m->method==='tools/list')return [200,self::result($id,['tools'=>self::tools($caps)])];
        if($m->method!=='tools/call')return [200,self::error($id,-32601,'Method not found')];
        $name=$params->name??null;$args=$params->arguments??(object)[];
        if(!is_string($name)||!in_array($name,array_column(self::tools($caps),'name'),true)||!self::object($args)||!self::validArguments($name,$args))
            return [200,self::error($id,-32602,'Tool or arguments not allowed')];
        try{
            $result=$call($name,$args);$isError=isset($result['error']);
            return [200,self::result($id,['content'=>[['type'=>'text','text'=>json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE)]],'isError'=>$isError])];
        }catch(\Throwable){return [200,self::result($id,['content'=>[['type'=>'text','text'=>'Tool failed or authorization changed. Verify status before retrying.']],'isError'=>true])];}
    }
}
