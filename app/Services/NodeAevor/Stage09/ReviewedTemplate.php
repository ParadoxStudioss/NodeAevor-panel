<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Exceptions\DisplayException;

final class ReviewedTemplate
{
    public static function snapshot(Egg $egg): array
    {
        // Review binds effective scripts/configuration including inherited values and variable rules.
        return ['id'=>$egg->id,'nest_id'=>$egg->nest_id,'images'=>$egg->docker_images,'startup'=>$egg->startup,'script'=>$egg->copy_script_install,'script_container'=>$egg->copy_script_container,'script_entry'=>$egg->copy_script_entry,'privileged'=>$egg->script_is_privileged,'config_files'=>$egg->inherit_config_files,'config_startup'=>$egg->inherit_config_startup,'config_logs'=>$egg->inherit_config_logs,'config_stop'=>$egg->inherit_config_stop,'denylist'=>$egg->inherit_file_denylist,'features'=>$egg->inherit_features,'variables'=>$egg->variables()->orderBy('id')->get(['env_variable','default_value','rules','user_editable','user_viewable'])->toArray()];
    }
    public static function digest(Egg $egg): string
    {
        return TemplateManifest::digest(self::snapshot($egg));
    }
    public static function verify(array $template): Egg
    {
        $egg=Egg::query()->findOrFail($template['egg_id']);
        if(!TemplateManifest::matches($template,$egg->docker_images??[],self::digest($egg)))throw new DisplayException('The reviewed egg or image changed. Review and save a new manifest.');
        return $egg;
    }
    public static function fromServer(Server $server): array
    {
        $egg=$server->egg;
        // Never copy a source server's variables, startup string, owner, UUID, ports, mounts or databases.
        $data=['version'=>1,'name'=>'Server '.$server->id.' template','egg_id'=>$egg->id,'egg_digest'=>self::digest($egg),'image'=>$server->image];
        foreach(TemplateManifest::LIMITS as $key=>$_)$data[$key]=(int)$server->{$key};
        return TemplateManifest::normalize($data);
    }
}
