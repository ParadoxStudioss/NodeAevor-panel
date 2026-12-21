<?php
namespace Pterodactyl\Services\NodeAevor\Stage13;
/** Durable claim decisions; the caller must hold the outbox row lock. */
final class DeliveryState {
 public static function claimable(?object $row,int $now):bool {return $row&&$row->state==='queued'&&(int)$row->due<=$now&&(int)$row->attempts<5;}
 public static function stale(?object $row,int $now):bool {return $row&&$row->state==='sending'&&$row->lease!==null&&(int)$row->lease<$now;}
 public static function finalizable(?object $row,string $token):bool {return $row&&$row->state==='sending'&&is_string($row->attempt_id)&&hash_equals($row->attempt_id,$token);}
 public static function retryable(?object $row):bool {return $row&&in_array($row->state,['failed','uncertain'],true)&&(int)$row->attempts<5;}
}
