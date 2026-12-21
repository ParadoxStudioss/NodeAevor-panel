<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage16;

/** Bounded ZIP reader, no extraction or filesystem side effects. ZIP64 and encrypted archives are unsupported. */
final class PackZip
{
    public const MAX_BYTES=16777216, MAX_EXPANDED=33554432, MAX_ENTRIES=2048;
    private static function fail(): never {throw new \InvalidArgumentException('Malformed, unsafe or oversized modpack ZIP.');}
    public static function path(string $name): string {
        if(strlen($name)>240||!preg_match('~\A[A-Za-z0-9._+() @,\[\] -]+(?:/[A-Za-z0-9._+() @,\[\] -]+)*\z~D',$name))self::fail();
        foreach(explode('/',$name) as $part)if($part==='.'||$part==='..'||str_starts_with($part,'.')||rtrim($part,'. ')!==$part||preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/iD',$part))self::fail();return $name;
    }
    private static function extra(string $bytes):void{
        // Reject alternate Unicode path and ZIP64 fields; do not allow downstream readers to reinterpret names/sizes.
        $pos=0;$seen=[];while($pos<strlen($bytes)){if($pos+4>strlen($bytes))self::fail();$h=unpack('vid/vlength',substr($bytes,$pos,4));$pos+=4;if(!in_array($h['id'],[0x5455,0x000a,0x7875,0x7855,0xcafe],true)||isset($seen[$h['id']])||$pos+$h['length']>strlen($bytes))self::fail();$seen[$h['id']]=true;$pos+=$h['length'];}
    }
    public static function read(string $bytes):array {
        $n=strlen($bytes);if($n<22||$n>self::MAX_BYTES)self::fail();
        $end=strrpos($bytes,"PK\x05\x06");if($end===false||$end+22>$n)self::fail();
        $e=unpack('vdisk/vcdisk/vdiskcount/vcount/Vsize/Voffset/vcomment',substr($bytes,$end+4,18));
        if($e['disk']||$e['cdisk']||$e['diskcount']!==$e['count']||!$e['count']||$e['count']>self::MAX_ENTRIES||$end+22+$e['comment']!==$n||$e['offset']+$e['size']!==$end)self::fail();
        $at=$e['offset'];$out=[];$names=[];$ranges=[];$expanded=0;
        for($i=0;$i<$e['count'];$i++){
            if($at+46>$end||substr($bytes,$at,4)!=="PK\x01\x02")self::fail();
            $h=unpack('vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vname/vextra/vcomment/vdisk/vinternal/Vexternal/Voffset',substr($bytes,$at+4,42));
            $next=$at+46+$h['name']+$h['extra']+$h['comment'];if($next>$end||!$h['name']||$h['disk']||($h['flags']&~0x080e)||!in_array($h['method'],[0,8],true))self::fail();
            self::extra(substr($bytes,$at+46+$h['name'],$h['extra']));$raw=substr($bytes,$at+46,$h['name']);$directory=str_ends_with($raw,'/');$name=self::path($directory?substr($raw,0,-1):$raw);$key=strtolower($name);
            $mode=($h['external']>>16)&0170000;if(($mode!==0&&$mode!==($directory?0040000:0100000))||isset($names[$key]))self::fail();$names[$key]=$directory;
            $expanded+=$h['size'];if($expanded>self::MAX_EXPANDED||($directory&&$h['size']!==0))self::fail();
            $p=$h['offset'];if($p+30>$e['offset']||substr($bytes,$p,4)!=="PK\x03\x04")self::fail();
            $l=unpack('vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vname/vextra',substr($bytes,$p+4,26));
            $start=$p+30+$l['name']+$l['extra'];$stop=$start+$h['compressed'];
            if($stop>$e['offset']||$l['flags']!==$h['flags']||$l['method']!==$h['method']||substr($bytes,$p+30,$l['name'])!==$raw)self::fail();
            self::extra(substr($bytes,$p+30+$l['name'],$l['extra']));
            if($h['flags']&8){$d=$stop;if(substr($bytes,$d,4)==="PK\x07\x08")$d+=4;if($d+12>$e['offset'])self::fail();$desc=unpack('Vcrc/Vcompressed/Vsize',substr($bytes,$d,12));foreach(['crc','compressed','size'] as $k)if($desc[$k]!==$h[$k]||($l[$k]!==0&&$l[$k]!==$h[$k]))self::fail();$stop=$d+12;}
            else foreach(['crc','compressed','size'] as $k)if($l[$k]!==$h[$k])self::fail();
            $ranges[]=[$p,$stop];$compressed=substr($bytes,$start,$h['compressed']);$data=$h['method']===0?$compressed:@gzinflate($compressed,max(1,$h['size']));
            if(!is_string($data)||strlen($data)!==$h['size']||crc32($data)!==$h['crc'])self::fail();if(!$directory)$out[$name]=$data;$at=$next;
        }
        if($at!==$end)self::fail();usort($ranges,fn($a,$b)=>$a[0]<=>$b[0]);$last=0;foreach($ranges as [$start,$stop]){if($start!==$last)self::fail();$last=$stop;}if($last!==$e['offset'])self::fail();
        foreach($names as $key=>$directory){$parts=explode('/',$key);array_pop($parts);while($parts){$prefix=implode('/',$parts);if(array_key_exists($prefix,$names)&&!$names[$prefix])self::fail();array_pop($parts);}}
        return $out;
    }
}
