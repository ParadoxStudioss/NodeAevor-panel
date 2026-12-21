<?php
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;
use Illuminate\Http\{Request,JsonResponse};
use Pterodactyl\Models\{Server,User};
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\NodeAevor\Stage16\VersionPlans;
use Pterodactyl\Services\NodeAevor\Stage17\PlayerStatus;
final class MinecraftStatusController {
    private function guard(User $actor,Server $server):void {
        abort_unless((int)$server->owner_id===(int)$actor->id&&$actor->can('control.console',$server),403);
        VersionPlans::guard($actor,$server);
        $current=VersionPlans::current($server,VersionPlans::registry($server->egg));
        abort_unless(in_array($current['family'],['vanilla','paper','purpur','fabric','forge','neoforge','quilt','spigot'],true)&&is_string($current['game'])&&preg_match('/^\d+(?:\.\d+)+$/D',$current['game'])&&version_compare($current['game'],'1.7','>='),422);
    }
    public function __invoke(Request $r,Server $server,DaemonServerRepository $daemon):JsonResponse{
        abort_unless(config('nodeaevor.stage17.player_status'),404);
        $actor=User::query()->findOrFail($r->user()->id);$server=Server::query()->findOrFail($server->id);$this->guard($actor,$server);
        $node=$server->node_id;$allocation=$server->allocation_id;
        try{$raw=$daemon->setServer($server)->minecraftStatus();}catch(\Throwable){$raw=null;}
        // Recheck ownership, scope and routing after the bounded network operation.
        $fresh=Server::query()->findOrFail($server->id);$this->guard(User::query()->findOrFail($actor->id),$fresh);
        if($fresh->node_id!==$node||$fresh->allocation_id!==$allocation)$raw=null;
        return new JsonResponse(PlayerStatus::project($raw,time()),200,['Cache-Control'=>'private,no-store']);
    }
}
