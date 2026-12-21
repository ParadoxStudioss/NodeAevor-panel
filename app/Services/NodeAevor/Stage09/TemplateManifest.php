<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

final class TemplateManifest
{
    public const LIMITS=['memory'=>[1,2147483647],'disk'=>[1,2147483647],'cpu'=>[1,100000],'swap'=>[-1,2147483647],'io'=>[10,1000],'database_limit'=>[0,10000],'allocation_limit'=>[0,1024],'backup_limit'=>[0,10000]];
    /** A template intentionally excludes user identity, startup overrides, environment, paths, credentials and ports. */
    public static function normalize(mixed $value): array
    {
        if(!is_array($value)||($value['version']??null)!==1||array_diff(array_keys($value),array_merge(['version','name','egg_id','image','egg_digest'],array_keys(self::LIMITS))))throw new \InvalidArgumentException('Invalid manifest fields. No credentials, startup overrides, or environment may be imported.');
        if(!is_string($value['name']??null)||!preg_match('/\A[\pL\pN ._-]{1,80}\z/u',$value['name']))throw new \InvalidArgumentException('Invalid template name.');
        if(!is_int($value['egg_id']??null)||$value['egg_id']<1||!is_string($value['image']??null)||!ProvisioningPolicy::image($value['image']))throw new \InvalidArgumentException('Invalid egg or image.');
        if(!is_string($value['egg_digest']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$value['egg_digest']))throw new \InvalidArgumentException('Reviewed egg digest required.');
        $out=['version'=>1,'name'=>$value['name'],'egg_id'=>$value['egg_id'],'image'=>$value['image'],'egg_digest'=>$value['egg_digest']];
        foreach(self::LIMITS as $field=>[$min,$max]){
            if(!is_int($value[$field]??null)||$value[$field]<$min||$value[$field]>$max)throw new \InvalidArgumentException('Invalid template resource: '.$field);
            $out[$field]=$value[$field];
        }
        return $out;
    }
    public static function digest(array $egg): string
    {
        // Ordered canonical encoding; preserve list order, sort associative keys.
        $canonical=function(mixed $v)use(&$canonical){if(!is_array($v))return $v;if(!array_is_list($v))ksort($v,SORT_STRING);foreach($v as &$item)$item=$canonical($item);return $v;};
        return hash('sha256',json_encode($canonical($egg),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    }
    public static function matches(array $template,array $images,string $digest): bool
    {
        return hash_equals($template['egg_digest'],$digest)&&in_array($template['image'],array_values($images),true);
    }
}
