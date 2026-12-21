<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage16;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\{Egg,Server,User};
use Pterodactyl\Services\NodeAevor\Stage08\ResourceScope;
use Pterodactyl\Services\NodeAevor\Stage09\{ReviewedTemplate,EggApproval,InstallAttempts};
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class VersionPlans
{
    public const TABLE='nodeaevor_minecraft_plans';
    public static function enabled():bool{return (bool)config('nodeaevor.stage16.enabled',false);}
    public static function permitted(User $actor,Server $server):bool{
        return self::enabled()&&$actor->can('minecraft.version',$server)&&$actor->can('control.stop',$server)&&$actor->can('settings.reinstall',$server)&&ResourceScope::forActor($actor,$server)===[];
    }
    public static function registry(Egg $egg):array{
        $row=PlanPolicy::registry(config('nodeaevor.stage16.eggs.'.$egg->id));
        if(!hash_equals($row['egg_digest'],ReviewedTemplate::digest($egg)))throw new \InvalidArgumentException('Egg configuration changed; owner review required.');
        if(EggApproval::enabled()&&!EggApproval::matches(EggApproval::latest($egg),$row['egg_digest']))throw new \InvalidArgumentException('Egg approval revoked.');
        $vars=$egg->variables()->get()->keyBy('env_variable');foreach(['version_variable','loader_variable','build_variable'] as $k){if(!isset($row[$k]))continue;$var=$vars->get($row[$k]);if(!$var||!$var->user_viewable||!$var->user_editable)throw new \InvalidArgumentException('Reviewed version variable unavailable.');}
        foreach($row['java_images'] as $major=>$image){if(!ctype_digit((string)$major)||!is_string($image)||!in_array($image,array_values($egg->docker_images??[]),true))throw new \InvalidArgumentException('Reviewed Java image is no longer available.');}
        if($row['family']==='bedrock'&&!in_array($row['native_image']??null,array_values($egg->docker_images??[]),true))throw new \InvalidArgumentException('Reviewed Bedrock image unavailable.');
        return $row;
    }
    public static function targets(Server $server):array{
        $base=self::registry($server->egg);$ids=array_merge([$server->egg_id],$base['target_eggs']??[]);if(count($ids)>10)throw new \InvalidArgumentException('Too many reviewed target eggs.');$out=[];
        foreach(array_unique($ids) as $id){if(!is_int($id)||$id<1)throw new \InvalidArgumentException('Invalid reviewed egg ID.');$egg=Egg::query()->find($id);if(!$egg)continue;
            try{$r=self::registry($egg);}catch(\InvalidArgumentException $e){if($id===$server->egg_id)throw $e;continue;}if(isset($out[$r['family']]))throw new \InvalidArgumentException('Ambiguous reviewed family.');$out[$r['family']]=['egg'=>$egg,'registry'=>$r];
        }return $out;
    }
    public static function current(Server $server,array $registry):array{
        $vars=$server->variables()->get()->keyBy('env_variable');$read=static function($key)use($vars,$registry){$v=isset($registry[$key])?$vars->get($registry[$key]):null;if(!$v||!$v->user_viewable)return null;try{return Metadata::id($v->server_value??$v->default_value);}catch(\InvalidArgumentException){return null;}};
        return ['family'=>$registry['family'],'game'=>$read('version_variable'),'loader'=>$read('loader_variable'),'build'=>$read('build_variable'),'image'=>$server->image];
    }
    public static function revision(Server $server,array $targets):string{
        // Secret values remain inside the hash, never in the plan or response.
        $vars=DB::table('server_variables')->where('server_id',$server->id)->orderBy('variable_id')->get(['variable_id','variable_value'])->toArray();
        $latest=DB::table('server_transfers')->where('server_id',$server->id)->orderByDesc('id')->first(['id','updated_at','successful']);
        $install=InstallAttempts::enabled()?DB::table('nodeaevor_install_attempts')->where('server_id',$server->id)->orderByDesc('created_at')->orderByDesc('attempt')->first(['attempt','state','updated_at']):null;
        return hash_hmac('sha256',PlanPolicy::digest(['server'=>$server->getRawOriginal(),'variables'=>$vars,'targets'=>array_map(fn($t)=>[$t['egg']->id,$t['registry']],$targets),'last_transfer'=>$latest,'last_install'=>$install]),(string)config('app.key'));
    }
    public static function guard(User $actor,Server $server):array{
        abort_unless(self::permitted($actor,$server),403);$server->validateCurrentState();if(InstallAttempts::unresolved($server)||$server->transfer()->exists())throw new ConflictHttpException('Server has an unresolved installation or transfer.');return self::targets($server);
    }
    public function __construct(private PublisherTransport $transport){}
    public function metadata():Metadata{return new Metadata(fn($url)=>$this->transport->fetch($url));}
    public function content():ContentMetadata{return new ContentMetadata(fn($url,$request=null)=>$this->transport->fetch($url,$request));}
    public function capability(User $actor,Server $server):array{
        if(!self::permitted($actor,$server))return ['eligible'=>false];try{$targets=self::guard($actor,$server);}catch(\InvalidArgumentException){return ['eligible'=>false];}
        $base=self::registry($server->egg);return ['eligible'=>true,'current'=>self::current($server,$base),'families'=>array_map(fn($key)=>['id'=>$key,'version_supported'=>true],array_keys($targets)),'providers'=>['modrinth','curseforge','hangar'],'review_only'=>true,'properties'=>empty($server->egg->inherit_file_denylist)&&(bool)config('nodeaevor.stage17.properties')&&(int)$actor->id===(int)$server->owner_id&&$actor->can('file.read-content',$server)&&$actor->can('file.update',$server),'player_status'=>(bool)config('nodeaevor.stage17.player_status')&&(int)$actor->id===(int)$server->owner_id&&$actor->can('control.console',$server),'player_commands'=>(bool)config('nodeaevor.stage17.player_commands')&&(int)$actor->id===(int)$server->owner_id&&$actor->can('control.console',$server)];
    }
    private static function authorizeAction(User $actor,Server $server,string $action):void {
        $needed=match($action){'content-install'=>['file.create','file.read'],'content-update'=>['file.read-content','file.create','file.update','file.delete'],'content-remove'=>['file.read-content','file.delete'],'modpack-switch'=>['file.create','file.update','file.archive','file.delete'],'world-import'=>['file.create','file.read-content','file.archive'],'properties-update'=>['file.read','file.read-content','file.update'],'world-export'=>['file.read','file.read-content','file.archive','file.create'],'java-change'=>['startup.docker-image'],default=>[]};
        if(in_array($action,['properties-update','world-export'],true))abort_unless(empty($server->egg->inherit_file_denylist)&&config('nodeaevor.stage17.properties')&&(int)$actor->id===(int)$server->owner_id,403);
        foreach($needed as $permission)abort_unless($actor->can($permission,$server),403);
    }
    public function build(User $actor,Server $server,array $input):array{
        $targets=self::guard($actor,$server);$initial=self::revision($server,$targets);$base=self::registry($server->egg);$current=self::current($server,$base);$family=$input['family'];$action=$input['action'];
        if(!isset($targets[$family])||!in_array($action,PlanPolicy::ACTIONS,true))throw new \InvalidArgumentException('Unsupported review target.');self::authorizeAction($actor,$server,$action);
        if($action!=='version'&&$family!==$current['family'])throw new \InvalidArgumentException('Review the family switch separately.');
        $r=$targets[$family]['registry'];$game=Metadata::id($input['game']);$build=Metadata::id($input['build']);$metadata=$this->metadata();$content=$this->content();$blockers=[];$artifacts=[];$paths=[];$pack=null;$packSources=[];
        if($action==='version'||$action==='java-change'){
            $target=$metadata->resolve($family,$game,$build);$runtime=PlanPolicy::java($r,$target);$warnings=PlanPolicy::risk($current,$target);$artifactIssues=PlanPolicy::artifactIssues($target);foreach($artifactIssues as $issue){if(str_contains($issue,'blocked'))$blockers[]=$issue;else $warnings[]=$issue;}
            if($action==='java-change'){if($family==='bedrock'||$game!==$current['game']||$family!==$current['family']||($family!=='vanilla'&&$build!==($current['build']??$current['loader'])))throw new \InvalidArgumentException('Java-only review requires the exact pinned current Java game and build.');}
            // Reinstall/installer side effects are not simulated as a single JAR replacement.
            $paths=match($target['kind']){'installer'=>['installer staging directory','reviewed loader libraries and launch arguments'],'native-archive'=>['native server staging directory'],'buildtools'=>['isolated BuildTools build directory','reviewed locally built server JAR'],default=>['reviewed server JAR']};
            if($target['kind']==='buildtools'){$warnings[]='Spigot requires an isolated lawful local BuildTools compilation; never download or redistribute third-party prebuilt Spigot JARs.';$blockers[]='BuildTools source/toolchain and revision lock require installer qualification.';}
            if($action==='java-change'){$paths=[];$warnings[]='Runtime image review only; never reinstall or replace server files for this action.';}
        }else{
            if($game!==$current['game']||in_array(strtolower($game),['latest','recommended','stable'],true))throw new \InvalidArgumentException('Content review requires an exact current game version.');
            $target=['family'=>$family,'game'=>$game,'build'=>$current['build']??$current['loader'],'loader'=>$current['loader'],'channel'=>'unknown','kind'=>'content','url'=>null,'checksum'=>null];$runtime=['image'=>$server->image,'major'=>null];$warnings=PlanPolicy::risk($current,$target);
            if(in_array($action,['content-install','content-update','modpack-switch'],true)){
                if($family!=='bedrock'){try{$runtime=PlanPolicy::java($r,['family'=>$family,'game'=>$game,'java'=>$metadata->game($game)['java']]);if($runtime['image']!==$server->image)$blockers[]='Current image does not match the reviewed Java policy; review Java separately.';}catch(\InvalidArgumentException){$blockers[]='Current Java policy is not established.';}}
                if(empty($input['content']))throw new \InvalidArgumentException('Select exact publisher project and version IDs.');
                foreach($input['content'] as $selection){$a=$content->resolve($selection['provider'],$selection['project'],$selection['version'],$family,$game);$artifacts[]=$a;}
                if($action==='modpack-switch'){
                    if(count($artifacts)!==1||$artifacts[0]['kind']!=='modpack')throw new \InvalidArgumentException('Select exactly one modpack version.');
                    $resolver=new ModpackManifest(fn($url)=>$this->transport->fetch($url,null,true),$content);
                    try{$pack=$resolver->resolve($artifacts[0],$family,$game,$current['loader']??$current['build']);$packSources=$resolver->sources();}
                    catch(\InvalidArgumentException $e){$blockers[]=$e->getMessage();$packSources=$resolver->sources();}
                    $warnings[]='The pack manifest pins required server files. Optional and client-only files are excluded; Stage 17 must verify actual downloads, bundled overrides, installed inventory, license and server-side compatibility before any mutation.';
                }else $blockers=array_merge($blockers,ContentMetadata::conflicts($artifacts));
                foreach($artifacts as $a){$kind=$a['kind'];if(($action==='modpack-switch')!==($kind==='modpack'))$blockers[]='Modpacks require a separate modpack switch review.';$paths[]=$kind==='mod'?'mods/'.$a['filename']:($kind==='plugin'?'plugins/'.$a['filename']:'reviewed modpack staging directory');}
                $warnings[]='Direct publisher downloads only; never redistribute content without license permission.';$warnings[]='Content metadata does not establish Java or dependency compatibility with installed files; the installer must inspect the manifest and existing inventory.';
                if($action==='content-update')$warnings[]='Installed version has not been independently observed. Compare a verified inventory before replacing content.';
                if($action==='modpack-switch'&&$pack===null)$blockers[]='No complete verified modpack manifest is available.';
            }elseif($action==='world-export'){
                $name=$input['path']??null;if(!\Pterodactyl\Services\NodeAevor\Stage17\PropertiesPolicy::valid('level-name',$name)||!in_array($family,['vanilla','paper','purpur','fabric','quilt','forge','neoforge'],true))throw new \InvalidArgumentException('Supported Java world name required.');
                $paths=[$name];$target['world']=$name;$warnings[]='Create a bounded ZIP in exports from the verified stopped-server snapshot. The existing world remains untouched; download through the authorized Files workspace after cutover.';
            }elseif($action==='properties-update'){
                if(!config('nodeaevor.stage17.properties')||(int)$actor->id!==(int)$server->owner_id||!in_array($family,['vanilla','paper','purpur','fabric','quilt','forge','neoforge'],true))throw new \InvalidArgumentException('Reviewed Java properties capability required.');
                $paths=['server.properties'];$checksum=Metadata::checksum($input['expected_sha256']??null,'sha256');if(!$checksum)throw new \InvalidArgumentException('Observed properties SHA-256 required.');
                $target['expected_file_checksum']=$checksum;$target['properties_edits']=\Pterodactyl\Services\NodeAevor\Stage17\PropertiesPolicy::edits($input['properties']??null);$warnings[]='Changes require stopped-server backup and reviewed cutover; world switching requires an existing verified level.dat.';
            }else{
                $paths[] = PlanPolicy::path((string)($input['path']??''),$action);$checksum=Metadata::checksum($input['expected_sha256']??null,'sha256');if(!$checksum)throw new \InvalidArgumentException('Expected SHA-256 required.');
                $target['expected_file_checksum']=$checksum;$warnings[]='The file hash is an operator-supplied expectation, not an observed file. Stage 17 must verify it and enforce archive/path safety.';
                if($action==='world-import')$warnings[]='Review world format, archive expansion and destination separately; never overwrite a live world.';
            }
        }
        $target['egg_id']=$targets[$family]['egg']->id;$target['egg_digest']=$r['egg_digest'];$target['version_variable']=$r['version_variable'];$target['loader_variable']=$r['loader_variable']??null;$target['build_variable']=$r['build_variable']??null;$target['launch_contract']=match($target['kind']){'installer'=>'family-specific pinned installer, fixed arguments owned by Stage 17','native-archive'=>'reviewed Linux native executable','buildtools'=>'local BuildTools compilation with exact revision',default=>'reviewed egg startup; no caller-provided executable arguments'};
        if($pack!==null)$target['pack_manifest']=$pack;
        $unique=[];foreach(array_merge($metadata->sources(),$content->sources(),$packSources) as $source)$unique[$source['url']."\n".json_encode($source['request']??null,JSON_THROW_ON_ERROR)]=$source;$sources=array_values($unique);if(count($sources)>40)throw new \InvalidArgumentException('Publisher review source limit exceeded.');$now=time();$plan=['schema'=>1,'action'=>$action,'actor'=>$actor->id,'server'=>$server->id,'revision'=>$initial,'created'=>$now,'expires'=>$now+PlanPolicy::TTL,'current'=>$current,'target'=>$target,'runtime'=>$runtime,'paths'=>$paths,'content'=>$artifacts,'sources'=>$sources,'warnings'=>$warnings,'blockers'=>array_values(array_unique($blockers)),'eula_required'=>true,'backup_required'=>true,'review_only'=>true];
        return DB::transaction(function()use($actor,$server,$plan,$initial){
            $locked=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();$freshActor=User::query()->findOrFail($actor->id);$targets=self::guard($freshActor,$locked);self::authorizeAction($freshActor,$locked,$plan['action']);if(!hash_equals($initial,self::revision($locked,$targets)))throw new ConflictHttpException('Server changed during metadata review.');
            $intent=$plan;unset($intent['created'],$intent['expires']);foreach($intent['sources'] as &$s)unset($s['observed']);unset($s);$intentDigest=PlanPolicy::digest($intent);
            $existing=DB::table(self::TABLE)->where('actor_id',$actor->id)->where('server_id',$server->id)->where('intent',$intentDigest)->where('state','draft')->where('expires_at','>',time())->first();if($existing)return self::projection($existing);
            if(DB::table(self::TABLE)->where('actor_id',$actor->id)->where('server_id',$server->id)->where('expires_at','>',time())->count()>=20)throw new ConflictHttpException('Too many recent reviews. Wait for old reviews to expire.');
            $id=bin2hex(random_bytes(16));$digest=PlanPolicy::digest($plan);DB::table(self::TABLE)->insert(['id'=>$id,'actor_id'=>$actor->id,'server_id'=>$server->id,'intent'=>$intentDigest,'digest'=>$digest,'payload'=>json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),'state'=>'draft','created_at'=>$plan['created'],'expires_at'=>$plan['expires']]);return ['id'=>$id,'digest'=>$digest,'state'=>'draft','plan'=>$plan];
        });
    }
    private static function projection(object $row):array{return ['id'=>$row->id,'digest'=>$row->digest,'state'=>$row->state,'plan'=>json_decode($row->payload,true,64,JSON_THROW_ON_ERROR)];}
    private static function row(User $actor,Server $server,string $id):object{return DB::table(self::TABLE)->where('id',$id)->where('server_id',$server->id)->where('actor_id',$actor->id)->first()??abort(404);}
    public function show(User $actor,Server $server,string $id):array{self::guard($actor,$server);$result=self::projection(self::row($actor,$server,$id));self::authorizeAction($actor,$server,$result['plan']['action']);return $result;}
    public function approve(User $actor,Server $server,string $id,string $digest):array{
        $targets=self::guard($actor,$server);$row=self::row($actor,$server,$id);$plan=self::projection($row)['plan'];self::authorizeAction($actor,$server,$plan['action']);if(!hash_equals($row->digest,$digest))throw new ConflictHttpException('Plan digest mismatch.');PlanPolicy::check($plan,$digest,$actor->id,$server->id,self::revision($server,$targets),time());PlanPolicy::contract($plan);
        // Fresh cache reads must still match each exact publisher response. No network request while holding a DB lock.
        foreach($plan['sources'] as $source){$current=$this->transport->fetch($source['url'],$source['request']??null,$source['archive']??false);if(!hash_equals($source['sha256'],hash('sha256',$current['body'])))throw new ConflictHttpException('Publisher metadata changed. Create a fresh plan.');}
        return DB::transaction(function()use($actor,$server,$id,$digest){$locked=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();$freshActor=User::query()->findOrFail($actor->id);$targets=self::guard($freshActor,$locked);$row=DB::table(self::TABLE)->where('id',$id)->where('server_id',$locked->id)->where('actor_id',$freshActor->id)->lockForUpdate()->firstOrFail();$plan=self::projection($row)['plan'];self::authorizeAction($freshActor,$locked,$plan['action']);PlanPolicy::check($plan,$digest,$freshActor->id,$locked->id,self::revision($locked,$targets),time());$contract=PlanPolicy::contract($plan);
            if($row->state==='draft')DB::table(self::TABLE)->where('id',$id)->where('state','draft')->update(['state'=>'reviewed','reviewed_at'=>time()]);elseif($row->state!=='reviewed')throw new ConflictHttpException('Plan is not reviewable.');return ['id'=>$id,'state'=>'reviewed','digest'=>$digest,'contract'=>$contract,'confirmations'=>['eula'=>true,'risks'=>true,'backup_requirement'=>true],'dispatched'=>false];});
    }
    /** Offline candidate export: revalidate exact approved row and publisher evidence, never dispatch. */
    public function offlineContract(User $actor, Server $server, string $id): array
    {
        $row=self::row($actor,$server,$id);
        if($row->state!=='reviewed'||!$row->reviewed_at)throw new ConflictHttpException('An approved plan is required.');
        $plan=self::projection($row)['plan'];
        self::guard($actor,$server);self::authorizeAction($actor,$server,$plan['action']);
        foreach($plan['sources'] as $source){$current=$this->transport->fetch($source['url'],$source['request']??null,$source['archive']??false);if(!hash_equals($source['sha256'],hash('sha256',$current['body'])))throw new ConflictHttpException('Publisher metadata changed.');}
        return DB::transaction(function()use($actor,$server,$id,$row){
            $initialDigest=$row->digest;
            $locked=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();$fresh=User::query()->findOrFail($actor->id);
            $targets=self::guard($fresh,$locked);$row=DB::table(self::TABLE)->where('id',$id)->where('server_id',$locked->id)->where('actor_id',$fresh->id)->lockForUpdate()->firstOrFail();
            if($row->state!=='reviewed'||!$row->reviewed_at||!hash_equals($initialDigest,$row->digest))throw new ConflictHttpException('Approval no longer available.');
            $plan=self::projection($row)['plan'];self::authorizeAction($fresh,$locked,$plan['action']);PlanPolicy::check($plan,$row->digest,$fresh->id,$locked->id,self::revision($locked,$targets),time());
            return ['uuid'=>$locked->uuid,'contract'=>PlanPolicy::contract($plan)];
        });
    }

}
