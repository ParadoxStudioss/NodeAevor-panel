<?php
namespace Pterodactyl\Services\NodeAevor\Stage13;

final class CommunicationPolicy
{
    public const CATEGORIES=['announcement','node','resource','maintenance','security','server','backup','audit','update','automation'];
    public const SEVERITIES=['info','warning','critical'];
    public static function text(string $value,int $max):string {
        $value=trim($value); if($value===''||strlen($value)>$max||!preg_match('//u',$value)||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value))throw new \InvalidArgumentException('Invalid text.');
        return $value;
    }
    public static function date(string $value):int {
        if(!preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})\z/',$value))throw new \InvalidArgumentException('Use ISO 8601 with explicit UTC offset.');
        if(preg_match('/([+-])(\d{2}):(\d{2})$/',$value,$m)&&((int)$m[2]>14||(int)$m[3]>59||((int)$m[2]===14&&(int)$m[3]!==0)))throw new \InvalidArgumentException('Invalid UTC offset.');
        try{$d=new \DateTimeImmutable($value);}catch(\Exception){throw new \InvalidArgumentException('Invalid calendar date.');}$errors=\DateTimeImmutable::getLastErrors();if($errors&&($errors['warning_count']||$errors['error_count']))throw new \InvalidArgumentException('Invalid calendar date.');return $d->getTimestamp();
    }
    public static function document(array $v,int $now):array {
        $scope=$v['scope']??'';if(!in_array($scope,['global','user','role','server','node','location'],true))throw new \InvalidArgumentException('Invalid audience.');
        $id=filter_var($v['target']??null,FILTER_VALIDATE_INT);if($scope!=='global'&&(!$id||$id<1))throw new \InvalidArgumentException('Select an audience ID.');
        $start=self::date($v['starts']);$end=self::date($v['expires']);if($end<=max($now,$start)||$end-$start>90*86400||$start>$now+90*86400)throw new \InvalidArgumentException('Invalid publication window.');
        if(!in_array($v['severity']??'',self::SEVERITIES,true))throw new \InvalidArgumentException('Invalid severity.');
        $topic=$v['topic']??'general';if(!in_array($topic,['general','maintenance','release','policy'],true))throw new \InvalidArgumentException('Invalid topic.');
        $link=$v['link']??null;
        // No arbitrary links or HTML rendering. Text is escaped by the client and Blade.
        if($link!==null&&$link!==''&&!in_array($link,['/','/account'],true))throw new \InvalidArgumentException('Invalid link.');
        return ['topic'=>$topic,'title'=>self::text(str_replace(["\r","\n"],' ',$v['title']),160),'body'=>self::text($v['body'],6000),'scope'=>$scope,'target'=>$scope==='global'?0:$id,'severity'=>$v['severity'],'starts'=>$start,'expires'=>$end,'pinned'=>!empty($v['pinned']),'required_ack'=>!empty($v['required_ack']),'link'=>$link?:null];
    }
    public static function visible(object $a,int $now):bool{return $a->state==='published'&&(int)$a->starts<=$now&&(int)$a->expires>$now;}
    public static function destination(string $url,string $channel):array {
        if(strlen($url)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$url))throw new \InvalidArgumentException('Invalid endpoint.');$p=parse_url($url);
        if(!$p||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||isset($p['query'])||isset($p['port']))throw new \InvalidArgumentException('HTTPS only; no credentials, query or custom port.');
        $host=strtolower($p['host']??'');$path=$p['path']??'';
        if($channel==='discord'){if(!in_array($host,['discord.com','discordapp.com'],true)||!preg_match('~\A/api/webhooks/[0-9]{15,22}/[A-Za-z0-9_-]{20,200}\z~D',$path))throw new \InvalidArgumentException('Invalid Discord webhook.');}
        elseif($channel==='webhook'){if(!preg_match('/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/',$host)||!str_starts_with($path,'/'))throw new \InvalidArgumentException('Invalid public webhook host.');}
        else throw new \InvalidArgumentException('Invalid channel.');return ['host'=>$host,'path'=>$path];
    }
    public static function publicIp(string $ip):bool {if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE))return false;$packed=inet_pton($ip);return strlen($packed)===4 ? ord($packed[0])<224 : (ord($packed[0])&224)===32;}
    public static function kind(string $kind):string {if(!preg_match('/\A[a-z0-9][a-z0-9._-]{0,79}\z/',$kind))throw new \InvalidArgumentException('Invalid event kind.');return $kind;}
    public static function result(int $code,?int $retry,int $attempt):array {
        if($code>=200&&$code<300)return ['sent',0];
        if($code===429&&$attempt<5)return ['queued',max(1,min(3600,$retry??60))];
        if($code===0||$code>=500)return ['uncertain',0]; // provider may have accepted the body
        return ['failed',0];
    }
    public static function options(array $v):array {
        $role=$v['mention_role']??null;if($role!==null&&$role!==''&&(!is_string($role)||!preg_match('/\A[0-9]{15,22}\z/',$role)))throw new \InvalidArgumentException('Invalid Discord role.');
        $name=$v['display_name']??null;return ['mention_role'=>$role?:null,'display_name'=>$name?self::text($name,80):null,'avatar'=>!empty($v['avatar']),'incident_edit'=>!empty($v['incident_edit'])];
    }
    public static function discord(string $title,string $body,array $options=[],string $severity='info',?string $avatar=null):array {
        $o=self::options($options);$p=['embeds'=>[['title'=>self::text($title,160),'description'=>self::text($body,4000),'color'=>match($severity){'critical'=>15548997,'warning'=>16753920,default=>5793266}]],'allowed_mentions'=>['parse'=>[],'users'=>[],'roles'=>[],'replied_user'=>false]];
        if($o['mention_role']){$p['content']='<@&'.$o['mention_role'].'>';$p['allowed_mentions']['roles']=[$o['mention_role']];}
        if($o['display_name'])$p['username']=$o['display_name'];if($o['avatar']&&$avatar)$p['avatar_url']=$avatar;return $p;
    }
}
