<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class SettingsRevision
{
    // Never persist passwords, SMTP credentials, CAPTCHA secrets or access/security policy in rollback snapshots.
    public const SAFE=['app:name','app:locale','pterodactyl:guzzle:timeout','pterodactyl:guzzle:connect_timeout'];
    public function __construct(private SettingsRepositoryInterface $settings){}
    private function lock(): void {if(!DB::table('nodeaevor_admin_documents')->where('section','settings')->lockForUpdate()->first())throw new \RuntimeException('Settings revision migration required.');}
    private function snapshot(array $keys): array
    {
        $result=[];foreach(array_intersect(self::SAFE,$keys) as $key)$result[$key]=DB::table('settings')->where('key','settings::'.$key)->value('value');return $result;
    }
    private function record(int $actor,string $operation,array $keys,array $before,array $after): void
    {
        DB::table('nodeaevor_settings_events')->insert(['actor_id'=>$actor,'operation'=>$operation,'correlation_id'=>(string)Str::uuid(),'changed_keys'=>json_encode(array_values($keys),JSON_THROW_ON_ERROR),'before_values'=>json_encode($before,JSON_THROW_ON_ERROR),'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }
    public function update(int $actor,array $values): void
    {
        DB::transaction(function()use($actor,$values){
            $this->lock();$keys=array_keys($values);$before=$this->snapshot($keys);
            foreach($values as $key=>$value)$this->settings->set('settings::'.$key,$value);
            $this->record($actor,'update',$keys,$before,$this->snapshot($keys));
        });
    }
    public function rollback(int $actor,int $event): void
    {
        DB::transaction(function()use($actor,$event){
            app(\Pterodactyl\Services\NodeAevor\Permissions\RoleStore::class)->assertOwner($actor);$this->lock();
            $row=DB::table('nodeaevor_settings_events')->where('id',$event)->first();abort_unless($row,404);
            $before=json_decode($row->before_values,true,32,JSON_THROW_ON_ERROR);$after=json_decode($row->after_values,true,32,JSON_THROW_ON_ERROR);
            if(!$before||array_diff(array_keys($before),self::SAFE)||array_keys($before)!==array_keys($after))throw new ConflictHttpException('No supported rollback fields.');
            $keys=array_keys($before);if($this->snapshot($keys)!==$after)throw new ConflictHttpException('Settings changed since this event. Reload and review before changing them.');
            foreach($before as $key=>$value){if($value===null)$this->settings->forget('settings::'.$key);else $this->settings->set('settings::'.$key,$value);}
            $this->record($actor,'rollback',$keys,$after,$this->snapshot($keys));
        });
    }
}
