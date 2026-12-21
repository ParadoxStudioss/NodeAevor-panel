<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;

final class FleetPlan
{
    /** Pure deterministic dry run. No allocation, daemon operation or ownership change is performed. */
    public static function evacuation(int $source,int $target,iterable $servers,iterable $available,array $budget):array
    {
        if($source<1||$target<1||$source===$target)throw new \InvalidArgumentException('Choose distinct nodes.');
        $ports=[];$entries=[];
        foreach($available as $row){if((int)$row->node_id!==$target||$row->server_id!==null||isset($ports[$row->id]))throw new \InvalidArgumentException('Invalid free allocation snapshot.');$ports[(int)$row->id]=(int)$row->id;if(count($ports)>10000)throw new \InvalidArgumentException('Allocation snapshot too large.');}
        sort($ports,SORT_NUMERIC);$seen=[];$mem=(int)$budget['memory_used'];$disk=(int)$budget['disk_used'];
        foreach($servers as $row){
            $id=(int)$row->id;if($id<1||isset($seen[$id])||(int)$row->node_id!==$source||count($entries)>=50)throw new \InvalidArgumentException('Invalid or oversized fleet snapshot.');$seen[$id]=true;
            $reason=null;$need=(int)$row->ports;
            if($row->status!==null||$row->pending)$reason='server_unavailable';
            elseif($budget['maintenance']||$budget['unbounded'])$reason='target_unavailable';
            elseif($need<1||$need>1025||count($ports)<$need)$reason='insufficient_ports';
            elseif(!TransferPolicy::capacity((int)$budget['memory'],(int)$budget['memory_overallocate'],$mem,(int)$row->memory)||!TransferPolicy::capacity((int)$budget['disk'],(int)$budget['disk_overallocate'],$disk,(int)$row->disk))$reason='insufficient_capacity';
            $ids=[];if($reason===null){$ids=array_splice($ports,0,$need);$mem+=(int)$row->memory;$disk+=(int)$row->disk;}
            $entries[]=['server_id'=>$id,'memory'=>(int)$row->memory,'disk'=>(int)$row->disk,'allocation_ids'=>$ids,'state'=>$reason??'candidate'];
        }
        $plan=['source'=>$source,'target'=>$target,'entries'=>$entries,'remaining_ports_in_snapshot'=>count($ports),'projected_memory'=>$mem,'projected_disk'=>$disk];
        return $plan+['digest'=>hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR))];
    }
}
