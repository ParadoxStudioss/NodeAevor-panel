<?php
declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage18;

use Pterodactyl\Services\NodeAevor\Stage07\FileRevision;

/** An operator-reviewed mapping, never a guess based on a server or egg name. */
final class GameProfile
{
    private const GAMES=['fivem'=>'FiveM','redm'=>'RedM','rust'=>'Rust','ark'=>'ARK','terraria'=>'Terraria','palworld'=>'Palworld','zomboid'=>'Project Zomboid','gmod'=>"Garry's Mod",'unturned'=>'Unturned','cs2'=>'Counter-Strike 2','valheim'=>'Valheim','satisfactory'=>'Satisfactory','factorio'=>'Factorio','steam'=>'Steam dedicated server'];
    public static function normalize(mixed $row,string $digest):?array {
        if(!is_array($row)||!is_string($row['egg_digest']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$digest)||!hash_equals($digest,$row['egg_digest']))return null;
        $game=$row['game']??null;
        if(!is_string($game)||!isset(self::GAMES[$game]))return null;
        $paths=$row['config_files']??[];
        if(!is_array($paths)||!array_is_list($paths)||count($paths)>12)return null;
        foreach($paths as $p)if(!is_string($p)||strlen($p)>512||!FileRevision::path($p))return null;
        $root=$row['resource_root']??null;
        if($root!==null&&(!in_array($game,['fivem','redm'],true)||!is_string($root)||strlen($root)>256||!FileRevision::path($root)))return null;
        return ['game'=>$game,'label'=>self::GAMES[$game],'config_files'=>array_values(array_unique($paths)),'resource_root'=>$root];
    }
    public static function resourceDirectory(string $root,?string $category):?string {
        if($category===null||$category==='')return $root;
        if(strlen($category)>100||!preg_match('/\A\[[A-Za-z0-9_. -]+\]\z/',$category))return null;
        return $root.'/'.$category;
    }
    public static function directories(array $listing):array {
        $items=[];$truncated=false;
        foreach($listing as $r){
            if(!is_array($r)||($r['directory']??null)!==true||($r['symlink']??null)!==false)continue;
            $name=$r['name']??null;
            if(!is_string($name)||strlen($name)>100||!FileRevision::path('/'.$name)||str_contains($name,'/'))continue;
            if(count($items)>=100){$truncated=true;break;}
            $items[]=['name'=>$name,'category'=>self::resourceDirectory('/resources',$name)!==null&&str_starts_with($name,'[')];
        }
        usort($items,fn($a,$b)=>strcmp($a['name'],$b['name']));
        return ['directories'=>$items,'truncated'=>$truncated];
    }
}
