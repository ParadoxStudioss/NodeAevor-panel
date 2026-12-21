<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
final class DnsPolicy
{
 public static function hostname(string $name):string {
  $name=strtolower(rtrim($name,'.'));if(strlen($name)>253||!preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/',$name))throw new \InvalidArgumentException('Invalid DNS hostname.');return $name;
 }
 public static function within(string $name,string $domain):bool{return $name!==$domain&&str_ends_with($name,'.'.$domain);}
 public static function record(string $domain,string $type,string $name,string $value,int $port,int $ttl):array {
  $domain=self::hostname($domain);$type=strtoupper($type);if($ttl<60||$ttl>86400)throw new \InvalidArgumentException('TTL must be 60–86400 seconds.');
  if(in_array($type,['A','AAAA'],true)){
   $name=self::hostname($name);$flag=$type==='A'?FILTER_FLAG_IPV4:FILTER_FLAG_IPV6;
   if(!self::within($name,$domain)||!filter_var($value,FILTER_VALIDATE_IP,$flag|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)||$port!==0)throw new \InvalidArgumentException('Use an explicit public address and subdomain inside the configured zone.');
   $ip=inet_ntop(inet_pton($value));return ['type'=>$type,'name'=>$name,'content'=>$ip,'ttl'=>$ttl,'proxied'=>false];
  }
  if($type!=='SRV'||!str_starts_with(strtolower($name),'_minecraft._tcp.'))throw new \InvalidArgumentException('Only A, AAAA and Minecraft TCP SRV records are supported.');
  $base=self::hostname(substr($name,16));$target=self::hostname($value);
  if(!self::within($base,$domain)||!self::within($target,$domain)||$port<1025||$port>65535)throw new \InvalidArgumentException('Invalid Minecraft service name, target or allocated port.');
  return ['type'=>'SRV','name'=>'_minecraft._tcp.'.$base,'data'=>['priority'=>0,'weight'=>0,'port'=>$port,'target'=>$target],'ttl'=>$ttl];
 }
 public static function fingerprint(array $record):string {return hash('sha256',json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));}
 public static function remoteMatches(array $record,array $observed,string $marker):bool {
  if(($observed['comment']??null)!==$marker||($observed['type']??null)!==$record['type']||strtolower(rtrim((string)($observed['name']??''),'.'))!==$record['name']||(int)($observed['ttl']??0)!==$record['ttl'])return false;
  if($record['type']==='SRV'){$d=$observed['data']??[];return (int)($d['priority']??-1)===0&&(int)($d['weight']??-1)===0&&(int)($d['port']??0)===$record['data']['port']&&strtolower(rtrim((string)($d['target']??''),'.'))===$record['data']['target'];}
  $ip=@inet_pton((string)($observed['content']??''));return $ip!==false&&inet_ntop($ip)===$record['content']&&($observed['proxied']??null)===false;
 }
}
