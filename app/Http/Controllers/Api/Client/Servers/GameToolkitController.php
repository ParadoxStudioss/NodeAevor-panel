<?php
declare(strict_types=1);
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\{Request,JsonResponse};
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\{Server,User,Permission};
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Services\NodeAevor\Stage09\ReviewedTemplate;
use Pterodactyl\Services\NodeAevor\Stage18\GameProfile;

final class GameToolkitController {
    private function profile(Request $r,Server $server):array {
        abort_unless(config('nodeaevor.stage18.game_toolkits'),404);
        $actor=User::query()->findOrFail($r->user()->id);
        $fresh=Server::query()->findOrFail($server->id);
        abort_unless((int)$fresh->owner_id===(int)$actor->id&&$actor->can(Permission::ACTION_FILE_READ,$fresh),403);
        $fresh->validateCurrentState();
        $row=config('nodeaevor.stage18.game_profiles',[])[$fresh->egg_id]??null;
        abort_unless(is_array($row),404);
        $profile=GameProfile::normalize($row,ReviewedTemplate::digest($fresh->egg));
        abort_unless($profile,409,'The game profile no longer matches the reviewed egg.');
        return [$fresh,$profile];
    }
    public function show(Request $r,Server $server):JsonResponse {
        [, $profile]=$this->profile($r,$server);
        return response()->json($profile,200,['Cache-Control'=>'no-store']);
    }
    public function resources(Request $r,Server $server,DaemonFileRepository $files):JsonResponse {
        [$fresh,$profile]=$this->profile($r,$server);
        $root=$profile['resource_root'];abort_unless(is_string($root),404);
        $category=$r->query('category');
        abort_unless($category===null||is_string($category),422);
        $path=GameProfile::resourceDirectory($root,$category);abort_unless($path,422);
        if($category!==null&&$category!==''){
            $roots=GameProfile::directories($files->setServer($fresh)->getBoundedGameDirectory($root));
            abort_unless(in_array($category,array_column($roots['directories'],'name'),true),404);
        }
        $result=GameProfile::directories($files->setServer($fresh)->getBoundedGameDirectory($path));
        Activity::event('server:file.list')->property('directory',$path)->log();
        return response()->json($result,200,['Cache-Control'=>'no-store']);
    }
}
