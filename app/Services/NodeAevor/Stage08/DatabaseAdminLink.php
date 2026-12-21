<?php
namespace Pterodactyl\Services\NodeAevor\Stage08;
final class DatabaseAdminLink
{
    /** Fixed administrator-configured HTTPS login URL; never append database names or credentials. */
    public static function validate(mixed $value): ?string
    {
        if(!is_string($value)||strlen($value)>512||preg_match('/[\x00-\x20\x7f\\\\]/',$value)){return null;}
        $url=parse_url($value);
        if(!is_array($url)||($url['scheme']??null)!=='https'||!isset($url['host'])||isset($url['user'],$url['pass'])||array_intersect(['user','pass','query','fragment'],array_keys($url))||($url['port']??443)!==443||!preg_match('/\A[a-z0-9.-]+\z/iD',$url['host'])){return null;}
        return $value;
    }
}
