<?php
namespace Pterodactyl\Services\NodeAevor\Stage08;
final class WorkflowTriggerPolicy {
 public static function signedEvent(string $secret,string $body,string $timestamp,string $signature,int $now):array {
  if(strlen($body)>4096||!preg_match('/\A[0-9]{10}\z/D',$timestamp)||abs($now-(int)$timestamp)>300||!preg_match('/\A[a-f0-9]{64}\z/D',$signature)||!hash_equals(hash_hmac('sha256',$timestamp.'.'.$body,$secret),$signature)){throw new \InvalidArgumentException('Invalid event authentication.');}
  $event=json_decode($body,true,4,JSON_THROW_ON_ERROR);if(!is_array($event)||array_keys($event)!==['event_id','event']||!is_string($event['event_id'])||!preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/D',$event['event_id'])||!is_string($event['event'])||!preg_match('/\A[a-z][a-z0-9_.-]{0,63}\z/D',$event['event'])){throw new \InvalidArgumentException('Invalid event envelope.');}return $event;
 }
 public static function next(string $cron,string $timezone,\DateTimeImmutable $after):\DateTimeImmutable {
  if(strlen($cron)>120||count(preg_split('/\s+/',trim($cron)))!==5||!in_array($timezone,\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC),true)){throw new \InvalidArgumentException('Invalid cron or timezone.');}
  $zone=new \DateTimeZone($timezone);$expression=new \Cron\CronExpression($cron);$next=$expression->getNextRunDate($after->setTimezone($zone),0,false,$timezone);return \DateTimeImmutable::createFromInterface($next)->setTimezone(new \DateTimeZone('UTC'));
 }
}
