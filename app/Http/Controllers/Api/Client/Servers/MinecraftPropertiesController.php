<?php
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;
use Illuminate\Http\{Request,JsonResponse};
use Pterodactyl\Models\Server;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Services\NodeAevor\Stage16\VersionPlans;
use Pterodactyl\Services\NodeAevor\Stage17\PropertiesPolicy;
final class MinecraftPropertiesController {
    public function __invoke(Request $request,Server $server,DaemonFileRepository $files):JsonResponse {
        abort_unless(config('nodeaevor.stage17.properties')&&empty($server->egg->inherit_file_denylist),404);
        $actor=$request->user();abort_unless((int)$actor->id===(int)$server->owner_id&&$actor->can('file.read',$server)&&$actor->can('file.read-content',$server),403);
        VersionPlans::guard($actor,$server);$current=VersionPlans::current($server,VersionPlans::registry($server->egg));abort_unless(in_array($current['family'],['vanilla','paper','purpur','fabric','quilt','forge','neoforge'],true),404);
        try{$result=PropertiesPolicy::inspect($files->setServer($server)->getMinecraftProperties());}catch(\Throwable $e){return new JsonResponse(['message'=>'Properties could not be inspected safely.'],422,['Cache-Control'=>'private,no-store']);}
        return new JsonResponse($result,200,['Cache-Control'=>'private,no-store']);
    }
}
