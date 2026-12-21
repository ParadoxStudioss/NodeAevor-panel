<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

/** Reviewed data manifest. Never automatically include files or infer credential safety. */
final class DataClonePlan
{
    public const MAX_BYTES=10737418240;
    public static function path(string $path): bool
    {
        if(strlen($path)>512||$path===''||str_starts_with($path,'/')||str_contains($path,'\\'))return false;
        foreach(explode('/',$path) as $part) {
            if(!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._ -]{0,127}\z/',$part)||$part==='.'||$part==='..'||preg_match('/password|secret|credential|token|private.?key|authorized.?key|config|\.pem$|\.key$|\.env$|\.json$|\.ya?ml$|\.toml$|\.ini$|\.properties$|\.sh$|\.php$|\.js$|\.exe$|\.jar$/i',$part))return false;
        }
        return true;
    }
    public static function build(object $source,object $target,string $tree,mixed $files,bool $crossNode=false):array
    {
        if($crossNode && (int)$source->node_id===(int)$target->node_id)throw new \InvalidArgumentException('Cross-node plan requires distinct nodes.');
        if((int)$source->id===(int)$target->id||$source->uuid===$target->uuid||(int)$source->owner_id!==(int)$target->owner_id||(!$crossNode&&(int)$source->node_id!==(int)$target->node_id)||$source->status!==null||$target->status!==null||!self::path($tree)||str_contains($tree,'/'))throw new \InvalidArgumentException('Choose distinct installed servers under the same owner and node, and a fresh data directory.');
        foreach([$source->uuid,$target->uuid] as $uuid)if(!is_string($uuid)||!preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/',$uuid))throw new \InvalidArgumentException('Invalid server identity.');
        if(!is_array($files)||!array_is_list($files)||!$files||count($files)>4096)throw new \InvalidArgumentException('Review 1–4096 regular files.');
        $total=0;$paths=[];
        foreach($files as $entry){
            if(!is_array($entry)||array_diff(array_keys($entry),['path','size','sha256'])||!is_string($entry['path']??null)||!self::path($entry['path'])||isset($paths[$entry['path']])||!is_int($entry['size']??null)||$entry['size']<0||$entry['size']>self::MAX_BYTES||!is_string($entry['sha256']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$entry['sha256']))throw new \InvalidArgumentException('Invalid or duplicate file manifest entry.');
            $total+=$entry['size'];if($total>self::MAX_BYTES||((int)$target->disk>0&&$total>(int)$target->disk*1048576))throw new \InvalidArgumentException('Reviewed data exceeds clone budget.');
            $paths[$entry['path']]=true;
        }
        foreach(array_keys($paths) as $path){$parent=dirname($path);while($parent!=='.'){if(isset($paths[$parent]))throw new \InvalidArgumentException('File/directory collision.');$parent=dirname($parent);}}
        usort($files,fn($a,$b)=>strcmp($a['path'],$b['path']));
        return ['version'=>$crossNode?2:1,'source'=>$source->uuid,'destination'=>$target->uuid,'owner_id'=>(int)$source->owner_id,'node_id'=>(int)$source->node_id,'tree'=>$tree,'bytes'=>$total,'destination_disk_bytes'=>(int)$target->disk*1048576,'files'=>$files,'reviewed_data_only'=>true]+($crossNode?['destination_node_id'=>(int)$target->node_id]:[]);
    }
}
