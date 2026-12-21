<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;
final class ClonePolicy
{
 public static function params(array $manifest,int $owner,int $node,int $allocation,string $name,int $nest,array $defaults,string $startup):array {
  $manifest=TemplateManifest::normalize($manifest);
  if(min($owner,$node,$allocation,$nest)<1||trim($name)===''||strlen($name)>191||preg_match('/[\x00-\x1f\x7f]/',$name))throw new \InvalidArgumentException('Invalid clone destination.');
  // The defaults and startup must be obtained from the currently reviewed egg, never the source server.
  return array_intersect_key($manifest,TemplateManifest::LIMITS)+['name'=>$name,'owner_id'=>$owner,'node_id'=>$node,'allocation_id'=>$allocation,'nest_id'=>$nest,'egg_id'=>$manifest['egg_id'],'image'=>$manifest['image'],'startup'=>$startup,'environment'=>$defaults,'start_on_completion'=>false,'skip_scripts'=>false];
 }
 public static function reviewDigest(int $source,int $owner,int $node,array $manifest):string {
  return TemplateManifest::digest(['source'=>$source,'owner'=>$owner,'node'=>$node,'manifest'=>TemplateManifest::normalize($manifest)]);
 }
}
