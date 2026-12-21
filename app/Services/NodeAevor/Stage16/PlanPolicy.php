<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage16;
final class PlanPolicy
{
    public const TTL=600;
    public const ACTIONS=['version','content-install','content-update','content-remove','modpack-switch','world-import','java-change','properties-update','world-export'];
    public static function digest(array $data):string{return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));}
    public static function registry(mixed $row):array {
        if(!is_array($row)||($row['enabled']??false)!==true||!in_array($row['family']??null,Metadata::FAMILIES,true))throw new \InvalidArgumentException('Minecraft capability unavailable.');
        if(!is_string($row['egg_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$row['egg_digest']))throw new \InvalidArgumentException('Egg review required.');
        foreach(['version_variable','loader_variable','build_variable'] as $k){if(isset($row[$k])&&(!is_string($row[$k])||!preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D',$row[$k])))throw new \InvalidArgumentException('Invalid reviewed variable.');}
        if(isset($row['target_eggs'])&&(!is_array($row['target_eggs'])||!array_is_list($row['target_eggs'])||count($row['target_eggs'])>9))throw new \InvalidArgumentException('Invalid reviewed target list.');
        if(!isset($row['version_variable']))throw new \InvalidArgumentException('Version variable required.');
        if(!is_array($row['java_images']??null)||!is_array($row['java_requirements']??null))throw new \InvalidArgumentException('Java policy required.');
        return $row;
    }
    public static function java(array $registry,array $target):array {
        if($target['family']==='bedrock'){if(!is_string($registry['native_image']??null)||$registry['native_image']==='')throw new \InvalidArgumentException('Reviewed native image missing.');return ['major'=>null,'image'=>$registry['native_image']];}
        $game=$target['game'];$minimum=$target['java'];$required=$registry['family']==='vanilla'?$minimum:($registry['java_requirements'][$game]??null);
        if(!is_int($minimum)||!is_int($required)||$required<$minimum||$required>99)throw new \InvalidArgumentException('No reviewed Java runtime for this target.');
        $image=$registry['java_images'][$required]??null;if(!is_string($image)||$image===''||strlen($image)>255)throw new \InvalidArgumentException('Approved Java image missing.');return ['major'=>$required,'image'=>$image];
    }
    public static function artifactIssues(array $a):array {
        $h=$a['checksum']??null;$issues=[];if(!$h||!in_array($h['algorithm']??null,['sha256','sha512','sha1'],true))$issues[]='Required publisher integrity unavailable; installer handoff blocked.';
        if(($h['algorithm']??null)==='sha1')$issues[]='Publisher uses legacy SHA-1 integrity; verify exact trusted metadata and artifact before execution.';
        if(($a['channel']??null)!=='stable')$issues[]='Non-stable or unclassified publisher channel; explicit review required.';return $issues;
    }
    public static function path(string $path,string $action):string{
        if(strlen($path)>240||!preg_match('~\A[A-Za-z0-9._+() -]+(?:/[A-Za-z0-9._+() -]+)*\z~D',$path))throw new \InvalidArgumentException('Unsafe relative path.');foreach(explode('/',$path) as $p)if($p==='.'||$p==='..'||str_starts_with($p,'.'))throw new \InvalidArgumentException('Unsafe path.');
        if($action==='content-remove'&&!preg_match('~^(mods|plugins)/[^/]+\.jar$~iD',$path))throw new \InvalidArgumentException('Only a reviewed mod/plugin file may be removed.');
        if($action==='world-import'&&!preg_match('~^imports/[^/]+\.zip$~iD',$path))throw new \InvalidArgumentException('World archive must be in imports.');return $path;
    }
    public static function currentToken(array $state):?string{try{return Metadata::id($state['game']??null);}catch(\InvalidArgumentException){return null;}}
    public static function risk(array $current,array $target):array{
        $warnings=['Stop the server, create a verified locked backup, preserve the world and configuration, and schedule maintenance before applying.','Mods, plugins, datapacks and worlds may be incompatible. No compatibility guarantee is inferred from metadata.'];$old=self::currentToken($current);
        if(!$old||in_array(strtolower($old),['latest','recommended','stable'],true))$warnings[]='Current version is not pinned; downgrade direction is unknown.';
        elseif(preg_match('/^\d+(?:\.\d+)+$/D',$old)&&preg_match('/^\d+(?:\.\d+)+$/D',$target['game'])){if(version_compare($target['game'],$old,'<'))$warnings[]='Downgrade: world formats may be irreversible; restore a matching backup rather than opening a newer world.';elseif(version_compare($target['game'],$old,'>'))$warnings[]='Upgrade: world conversion may be irreversible.';}
        if(($current['family']??null)!==$target['family'])$warnings[]='Distribution switch: existing mods/plugins may not load.';return $warnings;
    }
    public static function check(array $plan,string $digest,int $actor,int $server,string $revision,int $now):void{
        if(!hash_equals(self::digest($plan),$digest)||($plan['actor']??null)!==$actor||($plan['server']??null)!==$server||($plan['revision']??null)!==$revision||($plan['expires']??0)<=$now||($plan['created']??PHP_INT_MAX)>$now)throw new \InvalidArgumentException('Plan expired, changed, or not authorized. Create a fresh review.');
        foreach($plan['sources']??[] as $source)if(($source['observed']??0)<$now-900||($source['observed']??0)>$now)throw new \InvalidArgumentException('Publisher metadata expired.');
    }
    /** Stage 17 can consume only an approved exact document, never user-supplied executable arguments. */
    public static function contract(array $plan):array{
        if(($plan['action']??null)==='modpack-switch'){
            $pack=$plan['target']['pack_manifest']??null;$root=$plan['content'][0]??null;
            if(!is_array($pack)||($pack['format']??null)!==1||($pack['family']??null)!==($plan['target']['family']??null)||($pack['game']??null)!==($plan['target']['game']??null)||count($plan['content']??[])!==1||($root['kind']??null)!=='modpack'||empty($pack['archives'])||!is_array($pack['files']??null))throw new \InvalidArgumentException('Verified modpack manifest required.');
            $first=$pack['archives'][0];foreach(['url','checksum','provider','project','version'] as $key)if(($first[$key]??null)!==($root[$key]??null))throw new \InvalidArgumentException('Root modpack pin mismatch.');
            $proof=[];foreach($plan['sources']??[] as $source)if(($source['archive']??false)===true)$proof[$source['url']]=$source['sha256'];$known=[];
            foreach($pack['archives'] as $archive){$sha=$archive['sha256']??null;if(!is_string($sha)||!Metadata::checksum($sha,'sha256')||($proof[$archive['url']]??null)!==$sha||isset($known[$sha]))throw new \InvalidArgumentException('Modpack archive provenance mismatch.');$known[$sha]=true;}
            foreach($pack['files'] as $file)if(($file['kind']??null)==='override'&&!isset($known[$file['archive_sha256']??'']))throw new \InvalidArgumentException('Modpack override provenance mismatch.');
        }
        if(!empty($plan['blockers']))throw new \InvalidArgumentException('Plan is not eligible for installer handoff.');
        return ['schema'=>1,'action'=>$plan['action'],'server'=>$plan['server'],'actor'=>$plan['actor'],'revision'=>$plan['revision'],'expires'=>$plan['expires'],'current'=>$plan['current']??null,'target'=>$plan['target'],'runtime'=>$plan['runtime'],'paths'=>$plan['paths'],'content'=>$plan['content'],'source_digests'=>array_map(fn($s)=>array_intersect_key($s,array_flip(['url','sha256','request','archive'])),$plan['sources']),'requires'=>['stopped','verified_backup','maintenance','permission_recheck','exact_artifact_verification','reviewed_eula','verified_installed_inventory'],'preserve'=>['worlds','server.properties','ops.json','whitelist.json','banned-players.json','banned-ips.json','plugins','mods','config'],'plan_digest'=>self::digest($plan)];
    }
}
