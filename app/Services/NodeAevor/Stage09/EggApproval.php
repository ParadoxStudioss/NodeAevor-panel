<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\Egg;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Exceptions\DisplayException;

/** A review binds the effective egg, inherited scripts and variables. Edits invalidate approval. */
final class EggApproval
{
 public static function enabled():bool {return (bool)config('nodeaevor.stage09.egg_approval');}
 public static function matches(?object $latest,string $digest):bool {
  return $latest!==null&&$latest->action==='approve'&&is_string($latest->digest)&&preg_match('/\A[a-f0-9]{64}\z/',$digest)===1&&hash_equals($latest->digest,$digest);
 }
 public static function latest(Egg $egg):?object {return DB::table('nodeaevor_egg_approvals')->where('egg_id',$egg->id)->orderByDesc('id')->first();}
 public static function assertApproved(Egg $egg,?string $image=null):void {
  if(!self::enabled())return;
  if(!self::matches(self::latest($egg),ReviewedTemplate::digest($egg)))throw new DisplayException('Egg configuration or installation script requires Owner review.');
  if($image!==null&&!in_array($image,array_values($egg->docker_images??[]),true))throw new DisplayException('Image is not in the reviewed egg catalog.');
 }
 public static function change(Egg $egg,int $actor,string $digest,string $action,RoleStore $roles):void {
  if(!in_array($action,['approve','revoke'],true))throw new \InvalidArgumentException('Invalid approval action.');
  DB::transaction(function()use($egg,$actor,$digest,$action,$roles){
   $roles->assertOwner($actor);$locked=Egg::query()->whereKey($egg->id)->lockForUpdate()->firstOrFail();
   $effective=ReviewedTemplate::digest($locked);
   if(!hash_equals($effective,$digest))throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Egg changed. Review the current revision.');
   if($action==='approve'){
    $images=$locked->docker_images??[];
    if(!$images||count($images)>64)throw new DisplayException('Review requires 1–64 valid images.');
    foreach($images as $image)if(!is_string($image)||!ProvisioningPolicy::image($image))throw new DisplayException('Invalid catalog image.');
    if(!ProvisioningPolicy::image($locked->copy_script_container))throw new DisplayException('Invalid installation image.');
   }
   DB::table('nodeaevor_egg_approvals')->insert(['egg_id'=>$locked->id,'actor_id'=>$actor,'digest'=>$effective,'action'=>$action,'correlation_id'=>(string)Str::uuid(),'created_at'=>now()]);
  });
 }
}
