<?php
require __DIR__.'/../../app/Services/NodeAevor/FeatureGates.php';
function env($key,$default=null){return is_bool($default)?'@gate:'.$key.':'.($default?'true':'false'):$default;}
function collect(array $tree,string $base=''):array {
    $out=[];
    foreach($tree as $k=>$v){
        $p=$base===''?$k:$base.'.'.$k;
        if(is_array($v))$out+=collect($v,$p);
        elseif(is_string($v)&&str_starts_with($v,'@gate:')){[, $name,$default]=explode(':',$v);$out[$p]=[$name,$default==='true'];}
    }
    return $out;
}
$actual=collect(require __DIR__.'/../../config/nodeaevor.php');
$catalog=Pterodactyl\Services\NodeAevor\FeatureGates::CATALOG;
if($catalog!==$actual)throw new RuntimeException('Gate catalog drift');
$env=file_get_contents(__DIR__.'/../../.env.example');
foreach($catalog as [$name,$default]){
    $value=$default?'true':'false';
    if(preg_match_all('/^'.preg_quote($name,'/').'='.$value.'$/m',$env)!==1)throw new RuntimeException('Missing, duplicate or wrong default for '.$name);
}
echo 'PASS '.count($catalog)." feature-gate mappings and example defaults\n";
