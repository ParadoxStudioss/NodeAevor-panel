<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
final class FleetState
{
 public static function retryDelay(int $attempts,bool $knownRollback):?int {return $knownRollback&&$attempts>=1&&$attempts<3?60*$attempts:null;}
 public static function outcome(object $entry,?object $transfer,?object $server):?string {
  if(!$transfer||!$server||(int)$transfer->id!==(int)$entry->transfer_id||(int)$transfer->server_id!==(int)$entry->server_id||(int)$server->id!==(int)$entry->server_id||(int)$transfer->old_node!==(int)$entry->source_node||(int)$transfer->new_node!==(int)$entry->target_node||!is_string($transfer->nodeaevor_attempt)||!preg_match('/\A[a-f0-9]{32}\z/',$transfer->nodeaevor_attempt))return 'uncertain';
  if($transfer->successful===null)return null;
  if($transfer->successful===true&&(int)$server->node_id===(int)$entry->target_node&&(int)$server->allocation_id===(int)$transfer->new_allocation)return 'completed';
  if($transfer->successful===false&&(int)$server->node_id===(int)$entry->source_node&&(int)$server->allocation_id===(int)$transfer->old_allocation)return 'failed';
  return 'uncertain';
 }
}
