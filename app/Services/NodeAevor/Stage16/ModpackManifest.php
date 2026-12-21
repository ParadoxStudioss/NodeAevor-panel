<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage16;

/** Review-only expansion. All selected bytes are pinned; nested payloads are never executed or extracted here. */
final class ModpackManifest
{
    private array $sources=[],$archives=[],$files=[],$skipped=[],$active=[],$cfArtifacts=[],$mrPins=[],$mrPacks=[];
    private int $bytes=0,$expanded=0;
    private const LOADERS=['fabric'=>'fabric-loader','quilt'=>'quilt-loader','forge'=>'forge','neoforge'=>'neoforge'];
    public function __construct(private \Closure $fetch,private ContentMetadata $content){}
    public function sources():array{return array_values($this->sources);}
    private static function fail(string $why):never{throw new \InvalidArgumentException($why);}
    private static function list(mixed $v):array {if(!is_array($v)||!array_is_list($v)||count($v)>500)self::fail('Invalid or oversized modpack manifest list.');return $v;}
    private static function json(string $bytes):array{if(strlen($bytes)>1048576)self::fail('Modpack manifest exceeds review limit.');try{$data=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){self::fail('Invalid modpack manifest JSON.');}if(!is_array($data))self::fail('Invalid modpack manifest.');return $data;}
    private static function destination(string $path):string{
        PackZip::path($path);if(!preg_match('~^(?:mods/[^/]+\.jar|(?:config|defaultconfigs|datapacks|resourcepacks|kubejs)/.+)$~iD',$path)||preg_match('~(?:^|/)(?:server\.properties|ops\.json|whitelist\.json|banned-players\.json|banned-ips\.json|eula\.txt|[^/]+\.(?:sh|bat|cmd|ps1|exe|dll|so|php|py|jar))$~iD',$path)&&!preg_match('~^mods/[^/]+\.jar$~iD',$path))self::fail('Unsupported or protected modpack destination: '.$path);return $path;
    }
    private function add(array $row,bool $override=false):void{
        $path=self::destination($row['path']);$key=strtolower($path);foreach($this->files as $oldKey=>$old){if($oldKey===$key||str_starts_with($oldKey,$key.'/')||str_starts_with($key,$oldKey.'/')){
            if($override&&$oldKey===$key&&$old['path']===$path&&($old['archive_sha256']??null)===$row['archive_sha256']&&($old['layer']??null)==='overrides'&&$row['layer']==='server-overrides'){unset($this->files[$key]);break;}self::fail('Conflicting modpack destination: '.$path);}}
        $this->files[$key]=$row;if(count($this->files)>500)self::fail('Modpack exceeds 500 reviewed files.');
    }
    private function skip(string $path,string $reason):void{if(count($this->skipped)>=500)self::fail('Too many skipped pack files.');$this->skipped[]=['path'=>$path,'reason'=>$reason];}
    private function archive(array $artifact,string $family,string $game,string $loader,int $depth):void{
        if($depth>3||count($this->archives)>=8)self::fail('Nested modpack review limit exceeded.');
        $provider=$artifact['provider'];$url=Metadata::url($artifact['url']??null,$provider==='modrinth'?['cdn.modrinth.com']:['edge.forgecdn.net','media.forgecdn.net']);$hash=$artifact['checksum']??null;
        if(($artifact['restricted']??true)||!($artifact['compatible']??false)||!in_array($hash['algorithm']??null,['sha1','sha256','sha512'],true)||!Metadata::checksum($hash['value']??null,$hash['algorithm']))self::fail('Restricted, incompatible or unpinned modpack archive.');
        $r=($this->fetch)($url);$body=$r['body']??null;if(!is_string($body)||strlen($body)>PackZip::MAX_BYTES||!is_int($r['observed']??null)||$r['observed']<1||!hash_equals($hash['value'],hash($hash['algorithm'],$body))||(isset($artifact['expected_size'])&&strlen($body)!==$artifact['expected_size']))self::fail('Modpack archive integrity mismatch.');
        $this->bytes+=strlen($body);if($this->bytes>33554432)self::fail('Combined modpack archive budget exceeded.');$sha=hash('sha256',$body);if(isset($this->active[$sha])||isset($this->archives[$sha]))self::fail('Repeated or cyclic nested modpack.');$this->active[$sha]=true;
        $this->sources[$url]=['url'=>$url,'observed'=>$r['observed'],'sha256'=>$sha,'archive'=>true];$entries=PackZip::read($body);$this->expanded+=array_sum(array_map('strlen',$entries));if($this->expanded>33554432)self::fail('Combined modpack expansion budget exceeded.');$manifest=$provider==='modrinth'?'modrinth.index.json':'manifest.json';if(!isset($entries[$manifest]))self::fail('Required publisher modpack manifest missing.');$m=self::json($entries[$manifest]);
        if($provider==='modrinth'&&isset($artifact['project'],$artifact['version'])){$this->pin($artifact['project'],$artifact['version']);$this->mrPacks[]=$artifact;}
        $this->archives[$sha]=['provider'=>$provider,'project'=>$artifact['project']??null,'version'=>$artifact['version']??null,'url'=>$url,'checksum'=>$hash,'sha256'=>$sha,'manifest_sha256'=>hash('sha256',$entries[$manifest]),'depth'=>$depth];
        if($provider==='modrinth'){
            if(($m['formatVersion']??null)!==1||($m['game']??null)!=='minecraft'||!is_array($m['dependencies']??null))self::fail('Unsupported Modrinth manifest.');
            $deps=$m['dependencies'];foreach($deps as $value)if(!is_string($value))self::fail('Invalid loader dependency.');$expected=['minecraft'=>$game,self::LOADERS[$family]=>$loader];if(count($deps)!==2||array_diff_assoc($expected,$deps))self::fail('Modpack Minecraft or loader version does not match the pinned server.');
            foreach(self::list($m['files']??null) as $f){if(!is_array($f)||!is_string($f['path']??null))self::fail('Invalid Modrinth file entry.');$path=PackZip::path($f['path']);$env=$f['env']??['server'=>'required','client'=>'required'];if(!is_array($env)||!in_array($env['server']??null,['required','optional','unsupported'],true)||!in_array($env['client']??null,['required','optional','unsupported'],true))self::fail('Unknown Modrinth environment.');if($env['server']!=='required'){$this->skip($path,$env['server']==='unsupported'?'client-only':'optional server file excluded');continue;}
                $downloads=self::list($f['downloads']??null);$urls=[];foreach($downloads as $download){try{$urls[]=Metadata::url($download,['cdn.modrinth.com']);}catch(\InvalidArgumentException){}}if(!$urls)self::fail('No permitted Modrinth download URL.');$url=$urls[0];$h=Metadata::checksum($f['hashes']['sha512']??null,'sha512');$sha1=Metadata::checksum($f['hashes']['sha1']??null,'sha1');$size=$f['fileSize']??null;if(!$h||!$sha1||!is_int($size)||$size<1||$size>536870912)self::fail('Modrinth nested file integrity or size unavailable.');
                if(!preg_match('~^https://cdn\.modrinth\.com/data/([A-Za-z0-9]+)/versions/([A-Za-z0-9]+)/[^/]+$~D',$url,$ids))self::fail('Unrecognized Modrinth pinned file URL.');
                $this->pin($ids[1],$ids[2]);
                if(str_ends_with(strtolower($path),'.mrpack')){$nested=$this->content->resolve('modrinth',$ids[1],$ids[2],$family,$game);if($nested['kind']!=='modpack'||$nested['url']!==$url||$nested['checksum']!==$h)self::fail('Nested Modrinth publisher pin mismatch.');$nested['expected_size']=$size;$this->archive($nested,$family,$game,$loader,$depth+1);continue;}
                $this->add(['path'=>$path,'kind'=>'download','provider'=>'modrinth','url'=>$url,'checksum'=>$h,'size'=>$size,'project'=>$ids[1],'version'=>$ids[2]]);
            }
            $layers=['overrides','server-overrides'];
        }elseif($provider==='curseforge'){
            if(($m['manifestType']??null)!=='minecraftModpack'||($m['manifestVersion']??null)!==1||($m['minecraft']['version']??null)!==$game)self::fail('Unsupported CurseForge manifest or Minecraft version mismatch.');
            $loaders=self::list($m['minecraft']['modLoaders']??null);if(count($loaders)!==1||($loaders[0]['primary']??null)!==true||($loaders[0]['id']??null)!==$family.'-'.$loader)self::fail('CurseForge loader version does not match the pinned server.');
            $pins=[];foreach(self::list($m['files']??null) as $f){if(!is_array($f)||!is_int($f['projectID']??null)||!is_int($f['fileID']??null)||!is_bool($f['required']??null))self::fail('Invalid CurseForge manifest reference.');if($f['required'])$pins[]=[$f['projectID'],$f['fileID']];}$this->content->primeCurseForge($pins);
            foreach(self::list($m['files']??null) as $f){if(!is_array($f)||!is_int($f['projectID']??null)||$f['projectID']<1||!is_int($f['fileID']??null)||$f['fileID']<1||!is_bool($f['required']??null))self::fail('Invalid CurseForge manifest reference.');$project=(string)$f['projectID'];$version=(string)$f['fileID'];if(!$f['required']){$this->skip($project.':'.$version,'optional CurseForge file excluded');continue;}
                if(isset($this->cfArtifacts[$project]))self::fail('Repeated CurseForge project in pack.');$a=$this->content->resolve('curseforge',$project,$version,$family,$game);$this->cfArtifacts[$project]=$a;
                if($a['restricted']||!$a['compatible']||!$a['url']||!$a['checksum'])self::fail('Restricted, incompatible or unpinned CurseForge file: '.$project);
                if($a['kind']==='modpack'){$this->archive($a,$family,$game,$loader,$depth+1);continue;}if($a['kind']!=='mod'||!str_ends_with(strtolower($a['filename']),'.jar'))self::fail('Unsupported CurseForge pack file type.');
                $this->add(['path'=>'mods/'.$a['filename'],'kind'=>'download','provider'=>'curseforge','url'=>$a['url'],'checksum'=>$a['checksum'],'project'=>$project,'version'=>$version]);
            }
            if(($m['overrides']??null)!=='overrides')self::fail('Unsupported CurseForge overrides directory.');$layers=['overrides'];
        }else self::fail('Unsupported modpack provider.');
        foreach($layers as $layer)foreach($entries as $name=>$data)if(str_starts_with($name,$layer.'/')){$path=substr($name,strlen($layer)+1);$this->add(['path'=>$path,'kind'=>'override','archive_sha256'=>$sha,'entry'=>$name,'layer'=>$layer,'checksum'=>['algorithm'=>'sha256','value'=>hash('sha256',$data)],'size'=>strlen($data)],true);}
        foreach($entries as $name=>$data){if($name===$manifest)continue;if($provider==='modrinth'&&str_starts_with($name,'client-overrides/')){$this->skip($name,'client-only override');continue;}if(!array_filter($layers,fn($layer)=>str_starts_with($name,$layer.'/')))self::fail('Unrecognized archive entry: '.$name);}
        unset($this->active[$sha]);
    }
    private function pin(string $project,string $version):void{
        if(isset($this->mrPins[$project])&&$this->mrPins[$project]!==$version)self::fail('Conflicting Modrinth project versions.');$this->mrPins[$project]=$version;
    }
    public function resolve(array $artifact,string $family,string $game,?string $loader):array{
        if(!isset(self::LOADERS[$family])||!$loader||in_array(strtolower($loader),['latest','recommended','stable'],true))self::fail('Modpack review requires an exact current mod loader.');$loader=Metadata::id($loader);if($family==='forge'&&str_starts_with($loader,$game.'-'))$loader=Metadata::id(substr($loader,strlen($game)+1));
        if(($artifact['kind']??null)!=='modpack'||!in_array($artifact['provider']??null,['modrinth','curseforge'],true))self::fail('Select one supported pinned modpack.');if($artifact['provider']==='curseforge')$this->cfArtifacts[$artifact['project']]=$artifact;$this->archive($artifact,$family,$game,$loader,0);
        foreach($this->cfArtifacts as $a)foreach($a['dependencies'] as $d){$match=$this->cfArtifacts[$d['project']]??null;if($d['type']==='required'&&(!$match||($d['version']!==null&&$match['version']!==$d['version'])))self::fail('Required CurseForge dependency missing from exact manifest pins.');if($d['type']==='incompatible'&&$match&&($d['version']===null||$match['version']===$d['version']))self::fail('Incompatible CurseForge dependency in manifest.');}
        foreach($this->mrPacks as $a)foreach($a['dependencies']??[] as $d){$match=$d['project']!==null?($this->mrPins[$d['project']]??null):null;if($d['type']==='required'&&($d['project']===null?(!in_array($d['version'],$this->mrPins,true)):(!$match||($d['version']!==null&&$match!==$d['version']))))self::fail('Required Modrinth dependency missing from exact manifest pins.');if($d['type']==='incompatible'&&($d['project']===null?in_array($d['version'],$this->mrPins,true):($match&&($d['version']===null||$match===$d['version']))))self::fail('Incompatible Modrinth dependency in manifest.');}
        ksort($this->files);return ['format'=>1,'family'=>$family,'game'=>$game,'loader'=>$loader,'archives'=>array_values($this->archives),'files'=>array_values($this->files),'skipped'=>$this->skipped];
    }
}
