<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage16;

final class ContentMetadata
{
    private array $sources=[],$cfProjects=[],$cfFiles=[];
    public function __construct(private \Closure $fetch){}
    private function json(string $url,?array $request=null):array{
        Metadata::url($url);$r=($this->fetch)($url,$request);$body=$r['body']??null;
        if(!is_string($body)||strlen($body)>4194304||!is_int($r['observed']??null))throw new \InvalidArgumentException('Invalid content response.');
        $key=$url."\n".json_encode($request,JSON_THROW_ON_ERROR);$this->sources[$key]=['url'=>$url,'observed'=>$r['observed'],'sha256'=>hash('sha256',$body)];if($request!==null)$this->sources[$key]['request']=$request;
        try{$d=json_decode($body,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \InvalidArgumentException('Invalid content schema.');}
        if(!is_array($d))throw new \InvalidArgumentException('Invalid content schema.');return $d;
    }
    /** Resolve manifest IDs using the official read-only batch endpoints; each exact request is retained as provenance. */
    public function primeCurseForge(array $pins):void{
        if(count($pins)>500)throw new \InvalidArgumentException('Too many CurseForge manifest pins.');$projects=[];$files=[];
        foreach($pins as [$project,$file]){if(!is_int($project)||!is_int($file)||$project<1||$file<1||$project>2147483647||$file>2147483647)throw new \InvalidArgumentException('Invalid CurseForge manifest ID.');if(!isset($this->cfProjects[$project]))$projects[]=$project;if(!isset($this->cfFiles[$file]))$files[]=$file;}
        foreach([['https://api.curseforge.com/v1/mods','modIds',$projects],['https://api.curseforge.com/v1/mods/files','fileIds',$files]] as [$url,$key,$ids]){
            $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);foreach(array_chunk($ids,50) as $chunk){$request=[$key=>$chunk];PublisherTransport::validateBatch($url,$request);$rows=self::list($this->json($url,$request)['data']??null);$seen=[];foreach($rows as $row){$id=$row['id']??null;if(!is_int($id)||!in_array($id,$chunk,true)||isset($seen[$id]))throw new \InvalidArgumentException('CurseForge batch identity mismatch.');$seen[$id]=true;if($key==='modIds')$this->cfProjects[$id]=$row;else $this->cfFiles[$id]=$row;}if(count($seen)!==count($chunk))throw new \InvalidArgumentException('CurseForge batch is missing a required manifest ID.');}
        }
    }
    public function sources():array{return array_values($this->sources);}
    public static function list(mixed $v):array{if(!is_array($v)||!array_is_list($v)||count($v)>500)throw new \InvalidArgumentException('Invalid content list.');return $v;}
    public static function filename(mixed $v):string{
        if(!is_string($v)||strlen($v)>180||!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._+() \-]*\.(jar|zip|mrpack)\z/iD',$v)||str_contains($v,'..'))throw new \InvalidArgumentException('Unsafe publisher filename.');return $v;
    }
    public static function compatible(array $loaders,string $family):bool{
        $supported=match($family){'paper'=>['paper','bukkit','spigot'],'purpur'=>['purpur','paper','bukkit','spigot'],'fabric'=>['fabric'],'forge'=>['forge'],'neoforge'=>['neoforge'],'quilt'=>['quilt'],'spigot'=>['spigot','bukkit'],default=>[]};
        return (bool)array_intersect($supported,$loaders);
    }
    /** Discovery is advisory; exact selections are re-fetched and validated when reviewed. */
    public function versions(string $provider,string $project,string $family,string $game,?string $installed=null):array{
        $project=Metadata::id($project);$game=Metadata::id($game);if($installed!==null)Metadata::id($installed);$rows=[];
        if($provider==='modrinth'){
            $d=self::list($this->json('https://api.modrinth.com/v2/project/'.rawurlencode($project).'/version'));
            foreach($d as $v){if(($v['project_id']??null)!==$project)throw new \InvalidArgumentException('Project identity mismatch.');if(!in_array($game,self::list($v['game_versions']??null),true)||!self::compatible(self::list($v['loaders']??null),$family))continue;$rows[]=['id'=>Metadata::id($v['id']??null),'label'=>substr((string)($v['version_number']??''),0,100),'stable'=>($v['version_type']??null)==='release','published'=>$v['date_published']??null];}
        }elseif($provider==='curseforge'){
            if(!ctype_digit($project))throw new \InvalidArgumentException('Numeric CurseForge project ID required.');$d=self::list($this->json('https://api.curseforge.com/v1/mods/'.$project.'/files')['data']??null);
            foreach($d as $v){if((string)($v['modId']??'')!==$project)throw new \InvalidArgumentException('Project identity mismatch.');$tags=array_map(fn($x)=>is_string($x)?strtolower($x):'',self::list($v['gameVersions']??null));if(!in_array(strtolower($game),$tags,true)||!self::compatible($tags,$family))continue;$rows[]=['id'=>Metadata::id((string)($v['id']??'')),'label'=>substr((string)($v['displayName']??''),0,100),'stable'=>($v['releaseType']??null)===1,'published'=>$v['fileDate']??null];}
        }elseif($provider==='hangar'){
            if(!in_array($family,['paper','purpur'],true))throw new \InvalidArgumentException('Hangar supports the Paper platform only here.');$d=self::list($this->json('https://hangar.papermc.io/api/v1/projects/'.rawurlencode($project).'/versions')['result']??null);
            foreach($d as $v){if(!in_array($game,self::list($v['platformDependencies']['PAPER']??[]),true))continue;$rows[]=['id'=>Metadata::id($v['name']??null),'label'=>substr((string)($v['name']??''),0,100),'stable'=>false,'published'=>$v['createdAt']??null];}
        }else throw new \InvalidArgumentException('Unsupported content provider.');
        foreach($rows as &$row){$date=is_string($row['published'])?strtotime($row['published']):false;$row['published']=$date!==false?$date:null;}unset($row);
        usort($rows,fn($a,$b)=>($b['published']??0)<=>($a['published']??0));$known=null;foreach($rows as $row)if($row['id']===$installed)$known=$row['published'];$candidate=null;if($known!==null)foreach($rows as $row)if($row['stable']&&$row['published']!==null&&$row['published']>$known){$candidate=$row['id'];break;}
        return ['versions'=>array_slice($rows,0,100),'newer_stable_candidate'=>$candidate,'installed_verified'=>false,'coverage'=>'bounded publisher listing; installed ID is caller supplied'];
    }
    public function resolve(string $provider,string $project,string $version,string $family,string $game):array{
        $project=Metadata::id($project);$version=Metadata::id($version);$game=Metadata::id($game);$deps=[];$checksum=null;$url=null;$license=null;$compatible=false;$kind=null;$restricted=false;$channel='unknown';$versionName=$version;
        if($provider==='modrinth'){
            $p=$this->json('https://api.modrinth.com/v2/project/'.rawurlencode($project));$v=$this->json('https://api.modrinth.com/v2/version/'.rawurlencode($version));
            if(($p['id']??null)!==$project||($v['project_id']??null)!==$project||($v['id']??null)!==$version)throw new \InvalidArgumentException('Project/version mismatch.');
            $kind=$p['project_type']??null;if(!in_array($kind,['mod','modpack','plugin'],true))throw new \InvalidArgumentException('Unsupported content type.');
            $files=array_values(array_filter(self::list($v['files']??null),fn($f)=>($f['primary']??false)===true));if(count($files)!==1)throw new \InvalidArgumentException('Exact primary artifact unavailable.');$f=$files[0];$name=self::filename($f['filename']??null);$url=Metadata::url($f['url']??null,['cdn.modrinth.com']);$checksum=Metadata::checksum($f['hashes']['sha512']??null,'sha512')??Metadata::checksum($f['hashes']['sha1']??null,'sha1');
            $loaders=self::list($v['loaders']??null);if($kind==='mod'&&in_array($family,['paper','purpur','spigot'],true)&&self::compatible($loaders,$family))$kind='plugin';$compatible=in_array($game,self::list($v['game_versions']??null),true)&&self::compatible($loaders,$family)&&in_array($p['server_side']??null,['required','optional'],true);
            $license=is_string($p['license']['id']??null)?substr($p['license']['id'],0,120):null;$channel=match($v['version_type']??null){'release'=>'stable','beta','alpha'=>'experimental',default=>'unknown'};
            foreach(self::list($v['dependencies']??[]) as $d){$type=$d['dependency_type']??null;if(!in_array($type,['required','optional','incompatible','embedded'],true))throw new \InvalidArgumentException('Unknown dependency type.');$deps[]=['type'=>$type,'project'=>isset($d['project_id'])?Metadata::id($d['project_id']):null,'version'=>isset($d['version_id'])?Metadata::id($d['version_id']):null];}
        }elseif($provider==='curseforge'){
            if(!ctype_digit($project)||!ctype_digit($version))throw new \InvalidArgumentException('CurseForge requires numeric IDs.');
            $p=$this->cfProjects[$project]??($this->json('https://api.curseforge.com/v1/mods/'.$project)['data']??[]);$v=$this->cfFiles[$version]??($this->json('https://api.curseforge.com/v1/mods/'.$project.'/files/'.$version)['data']??[]);
            if((string)($p['id']??'')!==$project||(string)($v['modId']??'')!==$project||(string)($v['id']??'')!==$version||($p['gameId']??null)!==432)throw new \InvalidArgumentException('CurseForge identity mismatch.');
            $kind=match($p['classId']??null){6=>'mod',4471=>'modpack',5=>'plugin',default=>null};if(!$kind)throw new \InvalidArgumentException('Unsupported CurseForge class.');$name=self::filename($v['fileName']??null);
            $restricted=($p['allowModDistribution']??false)!==true||empty($v['downloadUrl'])||($v['isAvailable']??false)!==true;
            if(!$restricted)$url=Metadata::url($v['downloadUrl'],['edge.forgecdn.net','media.forgecdn.net']);
            foreach(self::list($v['hashes']??[]) as $h){if(($h['algo']??null)===1)$checksum=Metadata::checksum($h['value']??null,'sha1');}
            $tags=array_map(fn($x)=>is_string($x)?strtolower($x):'',self::list($v['gameVersions']??null));$compatible=in_array(strtolower($game),$tags,true)&&self::compatible($tags,$family);$channel=match($v['releaseType']??null){1=>'stable',2,3=>'experimental',default=>'unknown'};
            foreach(self::list($v['dependencies']??[]) as $d){$type=match($d['relationType']??null){2=>'optional',3=>'required',5=>'incompatible',1,4,6=>'embedded',default=>null};if(!$type)throw new \InvalidArgumentException('Unknown dependency type.');$deps[]=['type'=>$type,'project'=>Metadata::id((string)($d['modId']??'')),'version'=>null];}
        }elseif($provider==='hangar'){
            $p=$this->json('https://hangar.papermc.io/api/v1/projects/'.rawurlencode($project));$v=$this->json('https://hangar.papermc.io/api/v1/projects/'.rawurlencode($project).'/versions/'.rawurlencode($version));
            if(($p['namespace']['slug']??null)!==$project||($v['name']??null)!==$version)throw new \InvalidArgumentException('Hangar identity mismatch.');
            $kind='plugin';$dl=$v['downloads']['PAPER']??[];$f=$dl['fileInfo']??[];$name=self::filename($f['name']??null);$restricted=empty($dl['downloadUrl'])||!empty($dl['externalUrl']);if(!$restricted)$url=Metadata::url($dl['downloadUrl'],['hangarcdn.papermc.io','hangar.papermc.io']);$checksum=Metadata::checksum($f['sha256Hash']??null,'sha256');
            $compatible=in_array($family,['paper','purpur'],true)&&in_array($game,self::list($v['platformDependencies']['PAPER']??[]),true);$channel='unknown';
            foreach(self::list($v['pluginDependencies']['PAPER']??[]) as $d){$deps[]=['type'=>($d['required']??true)?'required':'optional','project'=>isset($d['name'])?Metadata::id($d['name']):null,'version'=>null];}
            $license=is_string($p['settings']['license']['name']??null)?substr($p['settings']['license']['name'],0,120):null;
        }else throw new \InvalidArgumentException('Unsupported content provider.');
        if($kind==='mod'&&!in_array($family,['fabric','forge','neoforge','quilt'],true))$compatible=false;if($kind==='plugin'&&!in_array($family,['paper','purpur','spigot'],true))$compatible=false;
        return ['provider'=>$provider,'project'=>$project,'version'=>$versionName,'kind'=>$kind,'filename'=>$name,'url'=>$url,'checksum'=>$checksum,'license'=>$license,'restricted'=>$restricted,'compatible'=>$compatible,'channel'=>$channel,'dependencies'=>$deps];
    }
    public static function conflicts(array $artifacts):array{
        $issues=[];$projects=[];$names=[];foreach($artifacts as $a){$key=$a['provider'].':'.$a['project'];if(isset($projects[$key]))$issues[]='Multiple versions of '.$key;$projects[$key]=$a['version'];$name=strtolower($a['filename']);if(isset($names[$name]))$issues[]='Duplicate destination filename: '.$name;$names[$name]=true;}
        foreach($artifacts as $a){if(!$a['compatible'])$issues[]='Compatibility unconfirmed: '.$a['project'];if($a['restricted']||!$a['url'])$issues[]='Distribution restricted: '.$a['project'];if(!$a['checksum'])$issues[]='Publisher integrity missing: '.$a['project'];foreach($a['dependencies'] as $d){$key=$a['provider'].':'.$d['project'];$has=isset($projects[$key]);if($d['type']==='required'&&(!$has||!$d['version']||$projects[$key]!==$d['version']))$issues[]='Required dependency not pinned: '.$key;if($d['type']==='incompatible'&&$has&&(!$d['version']||$projects[$key]===$d['version']))$issues[]='Incompatible dependency: '.$key;}}
        $graph=[];foreach($artifacts as $a){$key=$a['provider'].':'.$a['project'];$graph[$key]=[];foreach($a['dependencies'] as $d)if($d['type']==='required'&&isset($projects[$a['provider'].':'.$d['project']]))$graph[$key][]=$a['provider'].':'.$d['project'];}
        $visiting=[];$done=[];$cycle=false;$visit=function($key)use(&$visit,&$visiting,&$done,&$cycle,$graph){if(isset($visiting[$key])){$cycle=true;return;}if(isset($done[$key]))return;$visiting[$key]=true;foreach($graph[$key]??[] as $next)$visit($next);unset($visiting[$key]);$done[$key]=true;};foreach(array_keys($graph) as $key)$visit($key);if($cycle)$issues[]='Required dependency cycle needs explicit review.';
        return array_values(array_unique($issues));
    }
}
