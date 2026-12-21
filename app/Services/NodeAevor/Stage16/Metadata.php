<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage16;

/** Publisher-only discovery. No user-supplied network endpoints or installer commands. */
final class Metadata
{
    public const FAMILIES = ['vanilla','paper','purpur','fabric','forge','neoforge','quilt','bedrock','spigot'];
    public const HOSTS = ['piston-meta.mojang.com','launchermeta.mojang.com','piston-data.mojang.com','launcher.mojang.com','fill.papermc.io','fill-data.papermc.io','api.purpurmc.org','meta.fabricmc.net','maven.fabricmc.net','meta.quiltmc.org','maven.quiltmc.org','maven.minecraftforge.net','maven.neoforged.net','api.modrinth.com','cdn.modrinth.com','api.curseforge.com','edge.forgecdn.net','media.forgecdn.net','hangar.papermc.io','hangarcdn.papermc.io','net-secondary.web.minecraft-services.net','www.minecraft.net','hub.spigotmc.org'];
    public const MOJANG = 'https://piston-meta.mojang.com/mc/game/version_manifest_v2.json';
    private array $sources=[];
    /** @param \Closure(string):array{body:string,observed:int} $fetch */
    public function __construct(private \Closure $fetch) {}
    public static function id(mixed $id): string {
        if (!is_string($id)||!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._+\-]{0,119}\z/D',$id)||str_contains($id,'..')) throw new \InvalidArgumentException('Invalid publisher identifier.');
        return $id;
    }
    public static function url(mixed $url,array $hosts=self::HOSTS): string {
        if(!is_string($url)||strlen($url)>1800||preg_match('/[\x00-\x20\x7f\\\\]/',$url)) throw new \InvalidArgumentException('Invalid publisher URL.');
        $p=parse_url($url);
        if(!$p||($p['scheme']??null)!=='https'||!in_array($p['host']??null,$hosts,true)||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['fragment'])||isset($p['query'])||!str_starts_with($p['path']??'','/')||preg_match('/%(?:2f|5c|00|2e)/i',$p['path'])||preg_match('~(?:^|/)\.\.?(/|$)~',$p['path'])) throw new \InvalidArgumentException('Publisher URL not allowlisted.');
        return $url;
    }
    public static function checksum(mixed $hash,string $algorithm): ?array {
        if($hash===null||$hash==='') return null;
        $len=['sha1'=>40,'sha256'=>64,'sha512'=>128,'md5'=>32][$algorithm]??0;
        if(!is_string($hash)||!$len||strlen($hash)!==$len||!ctype_xdigit($hash)) throw new \InvalidArgumentException('Invalid publisher checksum.');
        return ['algorithm'=>$algorithm,'value'=>strtolower($hash)];
    }
    private function raw(string $url): string {
        self::url($url);$response=($this->fetch)($url);$body=$response['body']??null;$observed=$response['observed']??null;
        if(!is_string($body)||strlen($body)>4194304||!is_int($observed)||$observed<1)throw new \InvalidArgumentException('Invalid publisher response.');
        $this->sources[$url]=['url'=>$url,'observed'=>$observed,'sha256'=>hash('sha256',$body)];return $body;
    }
    private function json(string $url): array {
        try{$value=json_decode($this->raw($url),true,64,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \InvalidArgumentException('Publisher schema not recognized.');}
        if(!is_array($value))throw new \InvalidArgumentException('Publisher schema not recognized.');return $value;
    }
    public function sources(): array {return array_values($this->sources);}
    private static function list(mixed $v): array {if(!is_array($v)||!array_is_list($v)||count($v)>30000)throw new \InvalidArgumentException('Publisher list not recognized.');return $v;}
    private static function pick(array $rows,\Closure $match): array {
        $found=array_values(array_filter($rows,$match));if(count($found)!==1||!is_array($found[0]))throw new \InvalidArgumentException('Exact publisher entry unavailable or ambiguous.');return $found[0];
    }
    private function bedrock():array {
        $d=$this->json('https://net-secondary.web.minecraft-services.net/api/v1.0/download/links');$out=[];
        foreach(self::list($d['result']['links']??null) as $entry){$type=$entry['downloadType']??null;if(!in_array($type,['serverBedrockLinux','serverBedrockPreviewLinux'],true))continue;$url=self::url($entry['downloadUrl']??null,['www.minecraft.net']);$preview=$type==='serverBedrockPreviewLinux';
            $prefix=$preview?'bin-linux-preview':'bin-linux';if(!preg_match('~^/bedrockdedicatedserver/'.$prefix.'/bedrock-server-(\d+(?:\.\d+){2,4})\.zip$~D',parse_url($url,PHP_URL_PATH),$m))throw new \InvalidArgumentException('Bedrock artifact identity unrecognized.');
            $out[]=['family'=>'bedrock','game'=>$m[1],'build'=>$m[1],'loader'=>null,'installer'=>null,'channel'=>$preview?'experimental':'stable','java'=>null,'url'=>$url,'checksum'=>null,'kind'=>'native-archive'];
        }return $out;
    }
    public function games(string $family='vanilla'): array {
        if($family==='bedrock')return array_map(fn($a)=>['id'=>$a['game'],'channel'=>$a['channel']],$this->bedrock());
        $m=$this->json(self::MOJANG);$out=[];
        foreach(self::list($m['versions']??null) as $v){if(!is_array($v)||!in_array($v['type']??null,['release','snapshot'],true))continue;$id=self::id($v['id']??null);$out[]=['id'=>$id,'channel'=>$v['type']==='release'?'stable':'snapshot'];}
        return $out;
    }
    public function game(string $id): array {
        self::id($id);
        $m=$this->json(self::MOJANG);$entry=self::pick(self::list($m['versions']??null),fn($r)=>is_array($r)&&($r['id']??null)===$id);
        if(!in_array($entry['type']??null,['release','snapshot'],true))throw new \InvalidArgumentException('Legacy game version is unsupported.');
        $url=self::url($entry['url']??null,['piston-meta.mojang.com','launchermeta.mojang.com']);$body=$this->raw($url);$manifestHash=self::checksum($entry['sha1']??null,'sha1');
        if(!$manifestHash||!hash_equals($manifestHash['value'],sha1($body)))throw new \InvalidArgumentException('Game metadata integrity mismatch.');
        try{$g=json_decode($body,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \InvalidArgumentException('Invalid game metadata.');}
        if(!is_array($g)||($g['id']??null)!==$id||!is_int($g['javaVersion']['majorVersion']??null))throw new \InvalidArgumentException('Game identity or Java requirement unavailable.');
        return ['id'=>$id,'channel'=>$entry['type']==='release'?'stable':'snapshot','java'=>$g['javaVersion']['majorVersion'],'server'=>$g['downloads']['server']??null];
    }
    /** Read literal Maven version entries only; never resolve XML entities or remote DTDs. */
    private function maven(string $base): array {
        $xml=$this->raw($base.'/maven-metadata.xml');if(preg_match('/<!\s*(DOCTYPE|ENTITY)/i',$xml)||!preg_match('~<versions>\s*(.*?)\s*</versions>~s',$xml,$m))throw new \InvalidArgumentException('Maven metadata schema not recognized.');
        if(!preg_match_all('~<version>([A-Za-z0-9._+\-]+)</version>~',$m[1],$v))throw new \InvalidArgumentException('No Maven versions.');
        return array_values(array_unique(array_map([self::class,'id'],$v[1])));
    }
    private static function neoMatches(string $game,string $build): bool {
        // Official NeoForge calendar versioning retains the complete game version plus a build component.
        if(preg_match('/^(2[6-9]|[3-9][0-9])\.(\d+)(?:\.(\d+))?$/D',$game,$cal)){return (bool)preg_match('/^'.preg_quote($cal[1].'.'.$cal[2].'.'.($cal[3]??'0').'.','/').'\d+(?:-beta)?$/D',$build);}
        if(!preg_match('/^1\.(\d+)\.(\d+)$/D',$game,$m)&&!preg_match('/^1\.(\d+)$/D',$game,$m))return false;
        $minor=(int)$m[1];$patch=(int)($m[2]??0);if($minor<20||($minor===20&&$patch<2))return false;
        return (bool)preg_match('/^'.preg_quote($minor.'.'.$patch.'.','/').'\d+(?:-beta)?$/D',$build);
    }
    public function builds(string $family,string $game): array {
        self::id($game);if(!in_array($family,self::FAMILIES,true))throw new \InvalidArgumentException('Unknown family.');
        if($family==='bedrock'){$rows=array_values(array_filter($this->bedrock(),fn($a)=>$a['game']===$game));if(!$rows)throw new \InvalidArgumentException('Only currently advertised Bedrock Linux builds are available.');return $rows;}
        $g=$this->game($game);$rows=[];
        $add=function($build,$channel,$url,$hash=null,$kind='server',$loader=null,$installer=null)use(&$rows,$g,$family){
            $rows[]=['family'=>$family,'game'=>$g['id'],'build'=>self::id((string)$build),'loader'=>$loader===null?null:self::id($loader),'installer'=>$installer===null?null:self::id($installer),'channel'=>$g['channel']==='snapshot'?'snapshot':$channel,'java'=>$g['java'],'url'=>self::url($url),'checksum'=>$hash,'kind'=>$kind];
        };
        if($family==='spigot'){
            if($g['channel']!=='stable')throw new \InvalidArgumentException('Spigot BuildTools review requires a published release.');
            $descriptor=$this->json('https://hub.spigotmc.org/versions/'.rawurlencode($game).'.json');
            if(!is_array($descriptor['refs']??null)||empty($descriptor['refs']['Spigot'])||empty($descriptor['refs']['BuildData']))throw new \InvalidArgumentException('BuildTools revision descriptor unavailable.');
            $job='https://hub.spigotmc.org/jenkins/job/BuildTools';$d=$this->json($job.'/lastSuccessfulBuild/api/json');$id=$d['number']??null;
            if(!is_int($id)||$id<1||($d['result']??null)!=='SUCCESS')throw new \InvalidArgumentException('BuildTools build not confirmed.');
            $artifact=self::pick(self::list($d['artifacts']??null),fn($a)=>($a['fileName']??null)==='BuildTools.jar');if(($artifact['relativePath']??null)!=='target/BuildTools.jar')throw new \InvalidArgumentException('BuildTools artifact path unrecognized.');
            $add((string)$id,'unknown',$job.'/'.$id.'/artifact/target/BuildTools.jar',null,'buildtools',null,(string)$id);
        }
        if($family==='vanilla'){$s=$g['server'];$add($game,'stable',self::url($s['url']??null,['piston-data.mojang.com','launcher.mojang.com']),self::checksum($s['sha1']??null,'sha1'));}
        if($family==='paper'){
            $d=$this->json('https://fill.papermc.io/v3/projects/paper/versions/'.rawurlencode($game).'/builds');
            foreach(self::list($d) as $b){$a=$b['downloads']['server:default']??null;if(!is_array($a))continue;$add($b['id'],($b['channel']??null)==='STABLE'?'stable':'experimental',self::url($a['url']??null,['fill-data.papermc.io']),self::checksum($a['checksums']['sha256']??null,'sha256'));}
        }
        if($family==='purpur'){
            $base='https://api.purpurmc.org/v2/purpur/'.rawurlencode($game);$d=$this->json($base);if(($d['version']??null)!==$game)throw new \InvalidArgumentException('Purpur version mismatch.');
            foreach(self::list($d['builds']['all']??null) as $b){$b=self::id((string)$b);if(!ctype_digit($b))throw new \InvalidArgumentException('Invalid Purpur build.');$add($b,'unknown',$base.'/'.$b.'/download');}
        }
        if(in_array($family,['fabric','quilt'],true)){
            $base=$family==='fabric'?'https://meta.fabricmc.net/v2':'https://meta.quiltmc.org/v3';$d=$this->json($base.'/versions/loader/'.rawurlencode($game));$installers=self::list($this->json($base.'/versions/installer'));
            // Explicitly choose a stable installer, not an unpinned latest download.
            $installer=null;foreach($installers as $i){if(($i['stable']??false)===true||($family==='quilt'&&preg_match('/^\d+(?:\.\d+)+$/D',(string)($i['version']??'')))){$installer=$i;break;}}
            if(!$installer)throw new \InvalidArgumentException('Stable installer unavailable.');$iv=self::id($installer['version']??null);
            foreach(self::list($d) as $row){$l=$row['loader']??[];$lv=self::id($l['version']??null);$channel=isset($l['stable'])?($l['stable']===true?'stable':'experimental'):(preg_match('/(?:beta|alpha|rc)/i',$lv)?'experimental':'unknown');
                $url=self::url($installer['url']??null,[$family==='fabric'?'maven.fabricmc.net':'maven.quiltmc.org']);
                $hash=self::checksum($installer['hashes']['sha256']??null,'sha256')??self::checksum($installer['hashes']['sha1']??null,'sha1');
                $add($lv,$channel,$url,$hash,'installer',$lv,$iv);
            }
        }
        if(in_array($family,['forge','neoforge'],true)){
            $base=$family==='forge'?'https://maven.minecraftforge.net/net/minecraftforge/forge':'https://maven.neoforged.net/releases/net/neoforged/neoforge';
            $artifact=$family==='forge'?'forge':'neoforge';foreach($this->maven($base) as $v){if($family==='forge'?!str_starts_with($v,$game.'-'):!self::neoMatches($game,$v))continue;
                $add($v,str_contains($v,'beta')?'experimental':'unknown',$base.'/'.rawurlencode($v).'/'.$artifact.'-'.rawurlencode($v).'-installer.jar',null,'installer',$v,null);}
        }
        if(!$rows)throw new \InvalidArgumentException('No compatible publisher builds found.');
        if(count($rows)>3000)throw new \InvalidArgumentException('Publisher build list exceeds limit.');
        return $rows;
    }
    public function resolve(string $family,string $game,string $build): array {
        self::id($build);$a=self::pick($this->builds($family,$game),fn($r)=>$r['build']===$build);
        if($family==='purpur'){$d=$this->json('https://api.purpurmc.org/v2/purpur/'.rawurlencode($game).'/'.$build);if((string)($d['build']??'')!==$build||($d['version']??null)!==$game)throw new \InvalidArgumentException('Purpur build mismatch.');$a['checksum']=self::checksum($d['md5']??null,'md5');$a['channel']=($d['result']??null)==='SUCCESS'?'unknown':'experimental';}
        // Maven sidecars are optional. Missing/weak integrity is explicitly blocked by the plan policy.
        if(in_array($family,['forge','neoforge','fabric','quilt','spigot'],true)&&!$a['checksum']){
            try{$a['checksum']=self::checksum(trim($this->raw($a['url'].'.sha256')),'sha256');}catch(PublisherUnavailable $e){if($e->status!==404)throw $e;}
            if(!$a['checksum'])try{$a['checksum']=self::checksum(trim($this->raw($a['url'].'.sha1')),'sha1');}catch(PublisherUnavailable $e){if($e->status!==404)throw $e;}
        }
        return $a;
    }
}
