<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

/** Only code shipped with this revision can register executable hooks. */
final class ModuleRegistry
{
    public static function catalog(): array
    {
        return [
            'nodeaevor.admin-inventory' => ['version'=>'1.0.0','requires'=>[], 'implemented'=>true,'capabilities'=>['admin.inventory.widget.v1']],
            'nodeaevor.telemetry' => ['version'=>'0.1.0','requires'=>[], 'implemented'=>false,'capabilities'=>['node.metrics.v1']],
            'nodeaevor.notifications' => ['version'=>'0.1.0','requires'=>[], 'implemented'=>false,'capabilities'=>[]],
            'nodeaevor.incidents' => ['version'=>'0.1.0','requires'=>['nodeaevor.telemetry','nodeaevor.notifications'],'implemented'=>false,'capabilities'=>[]],
        ];
    }
    /** Locally shipped release identities; signed catalog metadata alone is not executable authority. */
    public static function release(string $id,string $version): ?array
    {
        $entry=self::catalog()[$id]??null;
        if($entry && $entry['version']===$version && $entry['implemented'])return $entry;
        if($id==='nodeaevor.admin-inventory' && $version==='1.1.0') {
            $path=__DIR__.'/InventoryModuleV11.php';
            $expected='54e8b7f6e61212245e3725e85844009aca69c2ff56bb78f509e20af6da2bac64';
            if(!is_file($path)||!hash_equals($expected,(string)hash_file('sha256',$path)))return null;
            return ['version'=>'1.1.0','requires'=>[],'implemented'=>true,'capabilities'=>['admin.inventory.widget.v1','admin.inventory.report.v1','admin.inventory.event.v1'],'artifact_sha256'=>$expected];
        }
        return null;
    }
    public static function change(array $state,string $id,bool $enable,?array $catalog=null): array
    {
        $catalog??=self::catalog();
        if (!isset($catalog[$id]) || !$catalog[$id]['implemented']) throw new \InvalidArgumentException('Module is not bundled or implemented.');
        $enabled=$state['enabled']??[];
        if (!is_array($enabled) || !array_is_list($enabled) || count($enabled)>count($catalog)) throw new \InvalidArgumentException('Invalid module state.');
        foreach($enabled as $item) if(!is_string($item)||!isset($catalog[$item])||!$catalog[$item]['implemented']) throw new \InvalidArgumentException('Invalid enabled module.');
        $enabled=array_values(array_unique($enabled));
        if ($enable) { if (!in_array($id,$enabled,true)) $enabled[]=$id; }
        else $enabled=array_values(array_diff($enabled,[$id]));
        $visiting=[];$visited=[];
        $check=function(string $key)use(&$check,&$visiting,&$visited,$catalog,$enabled){
            if(isset($visiting[$key]))throw new \InvalidArgumentException('Module dependency cycle.');
            if(isset($visited[$key]))return;
            if(!isset($catalog[$key])||!$catalog[$key]['implemented']||!in_array($key,$enabled,true))throw new \InvalidArgumentException('Required module not enabled.');
            $visiting[$key]=true;
            foreach($catalog[$key]['requires'] as $dependency)$check($dependency);
            unset($visiting[$key]);$visited[$key]=true;
        };
        foreach($enabled as $key)$check($key);
        sort($enabled,SORT_STRING);
        return ['enabled'=>$enabled];
    }
    public static function active(array $state,string $id,bool $safeMode): bool
    {
        if($safeMode || !(self::catalog()[$id]['implemented']??false))return false;
        try{return in_array($id,self::change($state,$id,true)['enabled'],true)&&in_array($id,$state['enabled']??[],true);}catch(\InvalidArgumentException){return false;}
    }
    /** Detached Ed25519 signature verification; no installation or code loading. */
    public static function verifyCatalog(string $bytes,string $signature,string $publicKey): bool
    {
        if(!function_exists('sodium_crypto_sign_verify_detached')||strlen($bytes)>1048576||strlen($signature)!==64||strlen($publicKey)!==32)return false;
        return sodium_crypto_sign_verify_detached($signature,$bytes,$publicKey);
    }
}
