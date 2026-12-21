<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Stage10\SplitPolicy;
final class SplitResources extends Command
{
 protected $signature='nodeaevor:split-resources {actor} {source} {destination} {--memory=0} {--disk=0} {--cpu=0} {--digest=} {--confirmed-offline}';
 protected $description='Preview or atomically move bounded resources between two offline same-owner servers; never starts either server';
 public function handle(RoleStore $roles):int {
  if(!config('nodeaevor.stage10.offline_migration'))return self::FAILURE;
  $ids=[];foreach(['actor','source','destination'] as $k){$v=(string)$this->argument($k);if(!preg_match('/\A[1-9][0-9]{0,9}\z/',$v))return self::FAILURE;$ids[$k]=(int)$v;}
  $shift=[];foreach(['memory','disk','cpu'] as $k){$v=(string)$this->option($k);if(!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/',$v))return self::FAILURE;$shift[$k]=(int)$v;}
  $roles->assertOwner($ids['actor']);$a=Server::query()->findOrFail($ids['source']);$b=Server::query()->findOrFail($ids['destination']);$p=SplitPolicy::plan($a,$b,$shift);$this->line(json_encode($p,JSON_THROW_ON_ERROR));
  if(!$this->option('digest'))return self::SUCCESS;
  if(!$this->option('confirmed-offline')||!$this->input->isInteractive()||!hash_equals($p['digest'],(string)$this->option('digest'))||!$this->confirm('Have you stopped both servers, Wings and all writers, verified actual disk usage against both new limits, and reviewed the exact plan?'))return self::FAILURE;
  DB::transaction(function()use($ids,$shift,$p,$roles){$roles->assertOwner($ids['actor']);$rows=Server::query()->whereIn('id',[$ids['source'],$ids['destination']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');$a=$rows->get($ids['source']);$b=$rows->get($ids['destination']);if(!$a||!$b)throw new \RuntimeException('Server inventory changed.');$current=SplitPolicy::plan($a,$b,$shift);if(!hash_equals($p['digest'],$current['digest']))throw new \RuntimeException('Resource plan changed.');Node::query()->whereKey($a->node_id)->lockForUpdate()->firstOrFail();\Pterodactyl\Services\NodeAevor\Stage09\UserQuota::lock([$a->owner_id]);foreach([$a,$b] as $s){if($s->transfer()->exists()||\Pterodactyl\Services\NodeAevor\Stage09\InstallAttempts::unresolved($s)|| (config('nodeaevor.stage08.workflow_runtime')&&DB::table('nodeaevor_workflow_reservations')->where('server_id',$s->id)->exists())||(\Pterodactyl\Services\NodeAevor\Stage10\FleetExecution::enabled()&&DB::table('nodeaevor_fleet_entries')->where('server_id',$s->id)->whereIn('state',['queued','claimed','reserved','uncertain'])->exists()))throw new \RuntimeException('Server has an unresolved operation.');}
   foreach(['memory','disk','cpu'] as $k){$a->$k=$p['after'][$k][0];$b->$k=$p['after'][$k][1];}$a->saveOrFail();$b->saveOrFail();DB::table('nodeaevor_resource_splits')->insert(['actor_id'=>$ids['actor'],'source_id'=>$a->id,'destination_id'=>$b->id,'node_id'=>$a->node_id,'digest'=>$p['digest'],'plan'=>json_encode($p,JSON_THROW_ON_ERROR),'created_at'=>now()]);
  },5);$this->info('Limits changed atomically in Panel; verify offline files before restarting Wings. No server was started.');return self::SUCCESS;
 }
}
