<?php

namespace Pterodactyl\Services\NodeAevor;

/** Source-only installs must not serve a blank customer workspace. */
final class ClientAssets
{
    public static function ready(string $directory): bool
    {
        $manifest = $directory.'/manifest.json';
        if (!is_file($manifest) || !is_readable($manifest) || filesize($manifest) > 1048576) return false;
        $data = json_decode((string) file_get_contents($manifest), true);
        $main = $data['main.js'] ?? null;
        $src = is_array($main) ? ($main['src'] ?? null) : $main;
        if (!is_string($src) || !preg_match('~^/assets/([a-zA-Z0-9._-]+\\.js)$~D', $src, $matches)) return false;
        return is_file($directory.'/'.$matches[1]) && filesize($directory.'/'.$matches[1]) > 0;
    }

    /** Full manifest verification for diagnostics, not on every page request. */
    public static function verify(string $directory): bool
    {
        if(!self::ready($directory))return false;
        $data=json_decode((string)file_get_contents($directory.'/manifest.json'),true);
        if(!is_array($data)||count($data)>1024)return false;
        foreach($data as $entry){
            if(!is_array($entry)||!is_string($entry['src']??null)||!preg_match('~^/assets/([a-zA-Z0-9._-]+)$~D',$entry['src'],$m)||str_contains($m[1],'..'))return false;
            $p=$directory.'/'.$m[1];
            if(is_link($p)||!is_file($p)||!is_readable($p)||filesize($p)<1||filesize($p)>50*1024*1024)return false;
            $integrity=$entry['integrity']??null;
            if(!is_string($integrity)||!hash_equals($integrity,'sha384-'.base64_encode(hash_file('sha384',$p,true))))return false;
        }
        return true;
    }
}
