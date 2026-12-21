<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;
final class AdminOperationPolicy
{
    public static function ids(mixed $value): array
    {
        if(!is_array($value)||!array_is_list($value)||!$value||count($value)>25)throw new \InvalidArgumentException('Select 1–25 targets.');
        foreach($value as &$id){if(!is_int($id)&&(!is_string($id)||!preg_match('/\A[1-9][0-9]{0,9}\z/',$id)))throw new \InvalidArgumentException('Invalid target.');$id=(int)$id;if($id<1||$id>4294967295)throw new \InvalidArgumentException('Invalid target.');}unset($id);
        if(count(array_unique($value))!==count($value))throw new \InvalidArgumentException('Duplicate targets.');sort($value,SORT_NUMERIC);return $value;
    }
    public static function expiry(string $value,int $now): int
    {
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value,new \DateTimeZone('UTC'));
        if(!$date||$date->format('Y-m-d\TH:i')!==$value||$date->getTimestamp()<=$now||$date->getTimestamp()>$now+366*86400)throw new \InvalidArgumentException('Choose a UTC expiration within the next year.');
        return $date->getTimestamp();
    }
    public static function eligible(object $row,object $server,int $now): bool
    {
        return $row->state==='scheduled' && (int)$row->due_at<=$now && (int)$row->server_id===(int)$server->id && (int)$row->owner_id===(int)$server->owner_id && (int)$row->node_id===(int)$server->node_id && $server->status===null;
    }
}
