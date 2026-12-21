<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Stage10\DnsPolicy;
use Pterodactyl\Services\NodeAevor\Stage10\DnsOperations;
final class ManageDns extends Command
{
 protected $signature='nodeaevor:dns {actor} {action : list, create, update, sync-srv, rollback, delete, reconcile} {--record=} {--server=} {--allocation=} {--type=} {--name=} {--value=} {--port=0} {--ttl=300} {--revision=}';
 protected $description='Owner-reviewed Cloudflare address/SRV records with durable receipts and read-back; never adopts unrelated records';
 public function handle(RoleStore $roles,DnsOperations $dns):int {
  if(!config('nodeaevor.stage10.dns'))return self::FAILURE;$actor=(int)$this->argument('actor');$roles->assertOwner($actor);$action=(string)$this->argument('action');$id=(string)$this->option('record');
  try {
   if($action==='list'){foreach(DB::table('nodeaevor_dns_records')->orderByDesc('created_at')->limit(100)->get() as $r){$this->line(json_encode(['id'=>$r->id,'server'=>$r->server_id,'state'=>$r->state,'record'=>json_decode($r->desired,true),'revision'=>DnsPolicy::fingerprint(json_decode($r->desired,true))],JSON_THROW_ON_ERROR));}return self::SUCCESS;}
   if(!in_array($action,['create','update','sync-srv','rollback','delete','reconcile'],true))return self::FAILURE;
   if($action!=='create'&&!preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/',$id))return self::FAILURE;
   $new=null;if(in_array($action,['create','update'],true)){$new=DnsPolicy::record((string)config('nodeaevor.stage10.dns_domain'),(string)$this->option('type'),(string)$this->option('name'),(string)$this->option('value'),(int)$this->option('port'),(int)$this->option('ttl'));$this->line(json_encode($new,JSON_THROW_ON_ERROR));}
   $allocation=$this->option('allocation')!==null?(int)$this->option('allocation'):null;
   if($action==='sync-srv'){$row=DB::table('nodeaevor_dns_records')->where('id',$id)->where('type','SRV')->where('state','active')->first();if(!$row)return self::FAILURE;$old=json_decode($row->desired,true,16,JSON_THROW_ON_ERROR);$s=\Pterodactyl\Models\Server::query()->findOrFail($row->server_id);$a=\Pterodactyl\Models\Allocation::query()->findOrFail($s->allocation_id);$allocation=$a->id;$new=DnsPolicy::record((string)config('nodeaevor.stage10.dns_domain'),'SRV',$old['name'],$old['data']['target'],$a->port,$old['ttl']);$this->line(json_encode($new,JSON_THROW_ON_ERROR));$action='update';}
   if(!$this->input->isInteractive()||!$this->confirm('Authorize this exact DNS operation for the configured zone? No automatic mutation retry is performed.'))return self::FAILURE;
   if($action==='create')$this->line($dns->create($actor,(int)$this->option('server'),(int)$this->option('allocation'),$new));elseif($action==='reconcile')$dns->reconcile($actor,$id);else $dns->change($actor,$id,(string)$this->option('revision'),$action,$new,$allocation);
   $this->info('Operation acknowledged by read-back.');return self::SUCCESS;
  }catch(\Throwable){$this->error('DNS operation not confirmed. Inspect local record receipts before further changes.');return self::FAILURE;}
 }
}
