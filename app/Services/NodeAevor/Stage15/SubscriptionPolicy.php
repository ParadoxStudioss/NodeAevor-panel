<?php
namespace Pterodactyl\Services\NodeAevor\Stage15;
final class SubscriptionPolicy {
 public const CONFIRM_TTL=86400, CONSENT_TTL=365*86400, LIMIT=5000;
 public static function email(mixed $v):?string {if(!is_string($v)||strlen($v)>254||preg_match('/[\x00-\x20\x7f]/',$v)||!filter_var($v,FILTER_VALIDATE_EMAIL))return null;return strtolower($v);}
 public static function token(mixed $v):?array {if(!is_string($v)||!preg_match('/\A([a-f0-9]{32})\.([a-f0-9]{64})\z/D',$v,$m))return null;return [$m[1],$m[2]];}
 public static function digest(string $value,string $key,string $purpose):string {if($key==='')throw new \RuntimeException('Subscription key unavailable.');return hash_hmac('sha256','nodeaevor-status-v1:'.$purpose.':'.$value,$key);}
 public static function eligible(object $r,int $now):bool {return $r->state==='confirmed'&&$r->confirmed_at!==null&&(int)$r->confirmed_at<= $now&&(int)$r->confirmed_at>$now-self::CONSENT_TTL;}
 public static function link(string $url):?string {if(!preg_match('~\Ahttps://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}(?:/[A-Za-z0-9_-]+)*/?\z~D',$url))return null;return rtrim($url,'/').'/status';}
}
