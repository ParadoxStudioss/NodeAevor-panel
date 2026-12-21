<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
final class DnsOperations
{
 public function __construct(private CloudflareDns $provider,private RoleStore $roles){}
 private function marker(object $row):string {return 'nodeaevor:'.$row->id;}
 private function decode(string $s):array {return json_decode($s,true,16,JSON_THROW_ON_ERROR);}
 private function event(object $row,int $actor,string $event):void {DB::table('nodeaevor_dns_events')->insert(['record_id'=>$row->id,'actor_id'=>$actor,'event'=>$event,'digest'=>DnsPolicy::fingerprint($this->decode($row->desired)),'created_at'=>now()]);}
 private function binding(int $server,int $allocation,array $record):void {
  $s=Server::query()->whereKey($server)->lockForUpdate()->firstOrFail();$a=Allocation::query()->whereKey($allocation)->lockForUpdate()->firstOrFail();
  if($s->transfer()->exists()||$a->server_id!==$s->id||$a->node_id!==$s->node_id||($record['type']==='SRV'&&(int)$a->port!==$record['data']['port']))throw new \RuntimeException('Allocation or server binding changed.');
  if($record['type']==='SRV'&&!DB::table('nodeaevor_dns_records as d')->join('allocations as a','a.id','=','d.allocation_id')->where('d.server_id',$server)->where('d.zone',$this->provider->zone())->where('d.name',$record['data']['target'])->whereIn('d.type',['A','AAAA'])->where('d.state','active')->where('a.server_id',$server)->where('a.node_id',$s->node_id)->exists())throw new \RuntimeException('SRV target requires an active managed address record for this server.');
 }
 public function create(int $actor,int $server,int $allocation,array $record):string {
  $zone=$this->provider->zone();$id=(string)Str::uuid();
  if($this->provider->find($record['name'],$record['type']))throw new \RuntimeException('Existing provider record; no adoption or overwrite.');
  $row=DB::transaction(function()use($actor,$server,$allocation,$record,$zone,$id){$this->roles->assertOwner($actor);$this->binding($server,$allocation,$record);DB::table('nodeaevor_dns_records')->insert(['id'=>$id,'server_id'=>$server,'allocation_id'=>$allocation,'actor_id'=>$actor,'zone'=>$zone,'name'=>$record['name'],'type'=>$record['type'],'state'=>'pending_create','desired'=>json_encode($record,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);$row=DB::table('nodeaevor_dns_records')->where('id',$id)->first();$this->event($row,$actor,'reserved');return $row;},5);
  // A lost response leaves the pending receipt; never resend an external mutation.
  $this->provider->create($record,$this->marker($row));$this->reconcile($actor,$id);return $id;
 }
 public function change(int $actor,string $id,string $expected,string $action,?array $new=null,?int $allocation=null):void {
  $row=DB::table('nodeaevor_dns_records')->where('id',$id)->first();if(!$row||$row->zone!==$this->provider->zone()||$row->state!=='active')throw new \RuntimeException('Record is unavailable or has an unresolved effect.');
  $current=$this->decode($row->desired);if(!hash_equals(DnsPolicy::fingerprint($current),$expected))throw new \RuntimeException('Record revision changed.');
  $observed=$this->provider->find($row->name,$row->type);if(count($observed)!==1||($observed[0]['id']??null)!==$row->remote_id||!DnsPolicy::remoteMatches($current,$observed[0],$this->marker($row)))throw new \RuntimeException('Provider record drift; no overwrite.');
  if($action==='rollback')$new=$row->previous?$this->decode($row->previous):null;
  if($action!=='delete'&&(!$new||$new['name']!==$row->name||$new['type']!==$row->type))throw new \RuntimeException('Update must preserve record name and type.');
  $new=$action==='delete'?$current:$new;$allocation=$allocation??(int)$row->allocation_id;
  DB::transaction(function()use($row,$actor,$id,$expected,$action,$new,$allocation){$this->roles->assertOwner($actor);if($action!=='delete')$this->binding((int)$row->server_id,$allocation,$new);$fresh=DB::table('nodeaevor_dns_records')->where('id',$id)->lockForUpdate()->first();if(!$fresh||$fresh->state!=='active'||!hash_equals($expected,DnsPolicy::fingerprint($this->decode($fresh->desired))))throw new \RuntimeException('Record revision changed.');
   if($action==='delete'&&$row->type!=='SRV'&&DB::table('nodeaevor_dns_records')->where('server_id',$row->server_id)->where('type','SRV')->where('state','!=','deleted')->exists())throw new \RuntimeException('Remove managed SRV records before their address records.');
   DB::table('nodeaevor_dns_records')->where('id',$id)->update(['state'=>$action==='delete'?'pending_delete':'pending_update','desired'=>json_encode($new,JSON_THROW_ON_ERROR),'previous'=>$fresh->desired,'allocation_id'=>$allocation,'updated_at'=>now()]);$this->event($fresh,$actor,$action.'_reserved');
  },5);
  if($action==='delete')$this->provider->delete($row->remote_id);else $this->provider->update($row->remote_id,$new,$this->marker($row));$this->reconcile($actor,$id);
 }
 public function reconcile(int $actor,string $id):void {
  $this->roles->assertOwner($actor);$row=DB::table('nodeaevor_dns_records')->where('id',$id)->first();if(!$row||$row->zone!==$this->provider->zone()||!in_array($row->state,['pending_create','pending_update','pending_delete'],true))throw new \RuntimeException('No pending record.');
  $observed=$this->provider->find($row->name,$row->type);$record=$this->decode($row->desired);$state=null;$remote=null;
  if($row->state==='pending_delete'&&!$observed)$state='deleted';
  elseif($row->state!=='pending_delete'&&count($observed)===1&&DnsPolicy::remoteMatches($record,$observed[0],$this->marker($row))&&preg_match('/\A[a-f0-9]{32}\z/',(string)($observed[0]['id']??''))&&($row->remote_id===null||$row->remote_id===$observed[0]['id'])){$state='active';$remote=$observed[0]['id'];}
  if(!$state)throw new \RuntimeException('Provider state does not confirm the intended effect. Pending receipt retained.');
  DB::transaction(function()use($actor,$row,$state,$remote){$this->roles->assertOwner($actor);$f=DB::table('nodeaevor_dns_records')->where('id',$row->id)->lockForUpdate()->first();if(!$f||$f->state!==$row->state||$f->desired!==$row->desired)throw new \RuntimeException('Record changed during read-back.');DB::table('nodeaevor_dns_records')->where('id',$row->id)->update(['state'=>$state,'remote_id'=>$remote??$row->remote_id,'updated_at'=>now()]);$this->event($f,$actor,$state);},5);
 }
}
