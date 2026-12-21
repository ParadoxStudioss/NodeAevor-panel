<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

/** Fixed, bundled executable release; no dynamically supplied PHP or callbacks. */
final class InventoryModuleV11
{
    public static function settings(mixed $value): array
    {
        if(!is_array($value)||array_diff(array_keys($value),['schema','title','threshold','show_suspended','include_installing'])||!in_array($value['schema']??1,[1,2],true))throw new \InvalidArgumentException('Unsupported inventory settings schema.');
        $include=$value['include_installing']??true;if(!is_bool($include))throw new \InvalidArgumentException('Invalid installation filter.');
        $base=ModuleLifecycle::settings(array_intersect_key($value,array_flip(['title','threshold','show_suspended'])));
        $base['schema']=2;$base['include_installing']=$include;return $base;
    }
    public static function widget(array $settings,array $counts): array
    {
        $settings=self::settings($settings);
        $attention=max(0,(int)($counts['Install failures']??0));
        if($settings['include_installing'])$attention+=max(0,(int)($counts['Installing']??0));
        if($settings['show_suspended'])$attention+=max(0,(int)($counts['Suspended']??0));
        return ['title'=>$settings['title'],'count'=>$attention,'alert'=>$attention>=$settings['threshold'],'action'=>'admin.nodeaevor.modules.inventory'];
    }
    public static function event(array $row): ?array
    {
        if(!in_array($row['event']??null,['callback_success','callback_failure','dispatch_uncertain'],true)||!is_int($row['server_id']??null)||$row['server_id']<1)return null;
        return ['server_id'=>$row['server_id'],'event'=>$row['event'],'observed_at'=>(string)($row['created_at']??'')];
    }
}
