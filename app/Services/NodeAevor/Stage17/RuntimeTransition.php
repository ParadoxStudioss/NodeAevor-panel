<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

/** Only immutable, same-egg Java runtimes; never accept arbitrary startup or secret variables. */
final class RuntimeTransition
{
    private const VARIABLES=['MINECRAFT_VERSION','MC_VERSION','SERVER_VERSION','PAPER_VERSION','PURPUR_VERSION','VERSION','BUILD_NUMBER','PAPER_BUILD','PURPUR_BUILD','BUILD','LOADER_VERSION','FABRIC_VERSION','FABRIC_LOADER_VERSION','QUILT_VERSION','QUILT_LOADER_VERSION','FORGE_VERSION','NEOFORGE_VERSION'];
    public static function image(mixed $v):bool{return is_string($v)&&preg_match('~^[a-z0-9][a-z0-9./:_-]{0,200}@sha256:[a-f0-9]{64}$~D',$v)===1;}
    private static function pin(mixed $v):bool{return is_string($v)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._+\-]{0,119}$/D',$v)===1&&!in_array(strtolower($v),['latest','recommended','stable'],true);}
    public static function derive(array $c):array
    {
        $old=$c['current']??[];$new=$c['target']??[];$image=$c['runtime']['image']??null;$action=$c['action']??null;
        if(!in_array($action,['version','java-change'],true)||!in_array($old['family']??null,['vanilla','paper','purpur','fabric','quilt','forge','neoforge'],true)||($old['family']??null)!==($new['family']??null)||!in_array($new['kind']??null,['server','installer'],true)||!self::image($old['image']??null)||!self::image($image)||!is_string($old['game']??null)||!is_string($new['game']??null)||!preg_match('/^[0-9]+(?:\.[0-9]+){1,3}$/D',$old['game'])||!preg_match('/^[0-9]+(?:\.[0-9]+){1,3}$/D',$new['game'])||version_compare($new['game'],$old['game'],'<'))throw new \InvalidArgumentException('Unsupported reviewed runtime transition.');
        if((in_array($new['family'],['vanilla','paper','purpur'],true)?'server':'installer')!==$new['kind'])throw new \InvalidArgumentException('Runtime family and artifact kind mismatch.');
        if($action==='java-change'&&(($new['kind']??null)!=='server'||$new['game']!==$old['game']||$image===$old['image']))throw new \InvalidArgumentException('Java-only transition must change the pinned image, not the game.');
        $vars=[];foreach(['version_variable'=>['game','game'],'loader_variable'=>['loader','loader'],'build_variable'=>['build','build']] as $name=>[$before,$after]){
            $key=$new[$name]??null;if($key===null&&$name!=='version_variable')continue;
            if(!is_string($key)||!in_array($key,self::VARIABLES,true)||isset($vars[$key])||!self::pin($old[$before]??null)||!self::pin($new[$after]??null))throw new \InvalidArgumentException('Exact reviewed public version/build variable required.');
            if($action==='java-change'&&$old[$before]!==$new[$after])throw new \InvalidArgumentException('Java-only transition cannot change version/build.');
            $vars[$key]=['name'=>$key,'before'=>$old[$before],'after'=>$new[$after]];
        }
        if($new['kind']==='installer'&&($action!=='version'||!isset($new['loader_variable'])&&!isset($new['build_variable'])))throw new \InvalidArgumentException('Exact reviewed loader variable required.');
        if($image===$old['image']&&!array_filter($vars,fn($v)=>$v['before']!==$v['after']))throw new \InvalidArgumentException('Runtime transition does not change configuration.');
        return ['game'=>$new['game'],'image'=>$image,'runtime_patch'=>['previous_game'=>$old['game'],'previous_image'=>$old['image'],'variables'=>array_values($vars)]];
    }
    /** The generated Wings configuration must differ only in the reviewed values. */
    public static function expected(array $settings,array $transition):array
    {
        $p=$transition['runtime_patch'];if(($settings['container']['image']??null)!==$p['previous_image'])throw new \InvalidArgumentException('Original image changed.');
        foreach($p['variables'] as $v){if(($settings['environment'][$v['name']]??null)!==$v['before'])throw new \InvalidArgumentException('Original runtime variable changed.');$settings['environment'][$v['name']]=$v['after'];}
        $settings['container']['image']=$transition['image'];return $settings;
    }
}
