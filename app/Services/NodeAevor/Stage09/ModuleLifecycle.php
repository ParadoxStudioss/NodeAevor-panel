<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

/** SDK v1: explicit first-party handlers and schema migrations, not arbitrary package execution. */
final class ModuleLifecycle
{
 public const INVENTORY='nodeaevor.admin-inventory';
 public static function settings(mixed $value):array {
  if(!is_array($value)||array_diff(array_keys($value),['schema','title','threshold','show_suspended'])||($value['schema']??1)!==1)throw new \InvalidArgumentException('Unsupported inventory settings schema.');
  $title=$value['title']??'Installation attention';$threshold=$value['threshold']??1;$show=$value['show_suspended']??false;
  if(!is_string($title)||strlen($title)>80||!preg_match('/\A[\pL\pN ._!?-]{1,80}\z/u',$title)||!is_int($threshold)||$threshold<1||$threshold>10000||!is_bool($show))throw new \InvalidArgumentException('Invalid inventory settings.');
  return ['schema'=>1,'title'=>$title,'threshold'=>$threshold,'show_suspended'=>$show];
 }
 public static function transition(array $state,string $id,string $operation,?array $input=null,?array $signed=null):array {
  $entry=ModuleRegistry::catalog()[$id]??null;
  if(!$entry||!$entry['implemented']||$id!==self::INVENTORY)throw new \InvalidArgumentException('Only a bundled implemented module can be managed.');
  $installed=$state['installed']??[];if(!is_array($installed))throw new \InvalidArgumentException('Invalid module installation state.');
  $enabled=$state['enabled']??[];if(!is_array($enabled))throw new \InvalidArgumentException('Invalid enabled module state.');
  // Migrate old enabled-only state without deleting settings or reactivating a disabled module.
  if(in_array($id,$enabled,true)&&!isset($installed[$id]))$installed[$id]=['version'=>$entry['version'],'settings'=>self::settings([])];
  if(in_array($operation,['install','update'],true)){
   $signedEntry=$signed['modules'][$id]??null;
   $entry=ModuleRegistry::release($id,$signedEntry['version']??'');
   if(!$entry||!$signedEntry||!($signedEntry['matches_bundled']??false)||$signedEntry['version']!==$entry['version']||$signedEntry['requires']!==$entry['requires']||$signedEntry['capabilities']!==$entry['capabilities']||($signedEntry['artifact_sha256']??null)!==($entry['artifact_sha256']??null))throw new \InvalidArgumentException('Import a matching trusted catalog first.');
   if($operation==='install'&&isset($installed[$id]))throw new \InvalidArgumentException('Module already installed.');
   if($operation==='update'&&(!isset($installed[$id])||version_compare($installed[$id]['version'],$entry['version'],'>')))throw new \InvalidArgumentException('Unsupported version transition.');
   $installed[$id]=['version'=>$entry['version'],'settings'=>self::releaseSettings($entry['version'],$installed[$id]['settings']??[])];
  }elseif($operation==='configure'){
   if(!isset($installed[$id]))throw new \InvalidArgumentException('Install or enable the bundled module first.');
   $installed[$id]['settings']=self::releaseSettings($installed[$id]['version'],$input);
  }elseif(in_array($operation,['enable','disable'],true)){
   if($operation==='enable'&&!isset($installed[$id]))$installed[$id]=['version'=>$entry['version'],'settings'=>self::settings([])];
   $enabled=ModuleRegistry::change(['enabled'=>$enabled],$id,$operation==='enable')['enabled'];
  }else throw new \InvalidArgumentException('Unsupported lifecycle operation.');
  return ['enabled'=>$enabled,'installed'=>$installed];
 }
 public static function rollback(array $historic):array {
  $enabled=$historic['enabled']??[];$out=['enabled'=>[],'installed'=>[]];
  foreach($historic['installed']??[] as $id=>$item){$entry=ModuleRegistry::release($id,$item['version']??'');if(!$entry||!$entry['implemented'])throw new \InvalidArgumentException('Historical executable version is not bundled.');$out['installed'][$id]=['version'=>$entry['version'],'settings'=>self::releaseSettings($entry['version'],$item['settings']??[])];}
  foreach($enabled as $id)$out=self::transition($out,$id,'enable');return $out;
 }
 private static function releaseSettings(string $version,mixed $value):array {
  if($version==='1.0.0')return self::settings($value);
  if($version==='1.1.0'&&ModuleRegistry::release(self::INVENTORY,$version))return InventoryModuleV11::settings($value);
  throw new \InvalidArgumentException('Unbundled executable version.');
 }
 public static function widget(array $state,bool $safeMode,bool $authorized,array $counts):?array {
  if(!$authorized||!ModuleRegistry::active($state,self::INVENTORY,$safeMode))return null;
  try { $installed=$state['installed'][self::INVENTORY]??null; if($installed!==null&&!ModuleRegistry::release(self::INVENTORY,$installed['version']??''))return null; if(($installed['version']??null)==='1.1.0')return InventoryModuleV11::widget($installed['settings']??[],$counts); $settings=self::settings($installed['settings']??[]); } catch (\InvalidArgumentException|\TypeError) { return null; }
  $attention=max(0,(int)($counts['Installing']??0))+max(0,(int)($counts['Install failures']??0));
  if($settings['show_suspended'])$attention+=max(0,(int)($counts['Suspended']??0));
  return ['title'=>$settings['title'],'count'=>$attention,'alert'=>$attention>=$settings['threshold'],'action'=>'admin.servers'];
 }
}
