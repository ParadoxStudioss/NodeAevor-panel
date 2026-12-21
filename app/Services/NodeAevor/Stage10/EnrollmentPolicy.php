<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
final class EnrollmentPolicy
{
 public static function digest(string $token):?string {return preg_match('/\Anae1_[a-f0-9]{64}\z/',$token)?hash('sha256',$token):null;}
 public static function revision(string $id,string $ciphertext):string {return hash('sha256',$id."\0".$ciphertext);}
 public static function valid(object $row,int $node,string $revision,int $now):bool {return (int)$row->node_id===$node&&$row->consumed_at===null&&$row->revoked_at===null&&(int)$row->expires_at>$now&&hash_equals($row->credential_revision,$revision);}
}
