<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;

final class TransferPolicy
{
    public static function attempt(?string $expected, mixed $actual): bool
    {
        if($expected===null)return $actual===null;
        return is_string($actual)&&preg_match('/\A[a-f0-9]{32}\z/',$actual)&&hash_equals($expected,$actual);
    }
    public static function callback(object $row,int $node,mixed $attempt,bool $success,int $binding): string
    {
        if(!self::attempt($row->nodeaevor_attempt??null,$attempt))return 'reject';
        if($node!==(int)$row->new_node && ($success||$node!==(int)$row->old_node))return 'reject';
        if($row->successful!==null)return (bool)$row->successful===$success && $node===(int)$row->new_node && $binding===($success?(int)$row->new_node:(int)$row->old_node)?'duplicate':'reject';
        if($binding!==(int)$row->old_node)return 'reject';
        // A source-side transport error cannot prove that the target never committed.
        if(!$success && $node===(int)$row->old_node && ($row->nodeaevor_attempt??null)!==null)return 'uncertain';
        return $success?'commit':'fail';
    }
    public static function owned(array $ids, iterable $rows,int $node,int $server): bool
    {
        $ids=array_values(array_unique(array_map('intval',$ids)));$seen=[];
        foreach($rows as $r){$id=(int)$r->id;if(!in_array($id,$ids,true)||isset($seen[$id])||(int)$r->node_id!==$node||(int)$r->server_id!==$server)return false;$seen[$id]=true;}
        return count($seen)===count($ids);
    }
    public static function capacity(int $total,int $over,int $used,int $requested): bool
    {
        return $total>0&&$over>=-1&&$used>=0&&$requested>0&&($over===-1||$used+$requested<=$total*(1+$over/100));
    }
}
