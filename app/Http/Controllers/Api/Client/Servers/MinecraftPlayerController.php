<?php
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;
use Illuminate\Http\{Request,JsonResponse};
use Pterodactyl\Models\{Server,User};
use Pterodactyl\Facades\Activity;
use Pterodactyl\Repositories\Wings\DaemonCommandRepository;
use Pterodactyl\Services\NodeAevor\Stage16\VersionPlans;
use Pterodactyl\Services\NodeAevor\Stage17\PlayerCommands;
final class MinecraftPlayerController {
    public function __invoke(Request $r,Server $server,DaemonCommandRepository $daemon):JsonResponse{
        abort_unless(config('nodeaevor.stage17.player_commands'),404);
        $v=$r->validate(['action'=>'required|string|max:32','player'=>'nullable|string|max:16','confirmed'=>'accepted']);
        $actor=User::query()->findOrFail($r->user()->id);$server=Server::query()->findOrFail($server->id);
        // Deliberately owner-only; requires existing console permission and reviewed capability.
        abort_unless((int)$server->owner_id===(int)$actor->id&&$actor->can('control.console',$server),403);
        try{VersionPlans::guard($actor,$server);$current=VersionPlans::current($server,VersionPlans::registry($server->egg));
            // Namespaced Java commands only; Bedrock and unknown version capabilities are excluded.
            if(!in_array($current['family'],['vanilla','paper','purpur','fabric','forge','neoforge','quilt','spigot'],true)||!is_string($current['game'])||!preg_match('/^\d+(?:\.\d+)+$/D',$current['game'])||version_compare($current['game'],'1.13','<'))throw new \InvalidArgumentException('Reviewed Java command capability required.');
            $command=PlayerCommands::compile($v['action'],$v['player']??null);
        }catch(\InvalidArgumentException $e){return new JsonResponse(['message'=>$e->getMessage()],422,['Cache-Control'=>'private,no-store']);}
        Activity::event('server:console.command')->property('command',$command)->property('source','minecraft-player-review')->log();
        try{$daemon->setServer($server)->send($command);}catch(\Throwable $e){return new JsonResponse(['state'=>'dispatch_uncertain','message'=>'Check the server console before retrying.'],502,['Cache-Control'=>'private,no-store']);}
        // Stock Wings acknowledges transport, not Minecraft command execution. Never report success here.
        return new JsonResponse(['state'=>'dispatch_acknowledged','game_result'=>'unverified','message'=>'Review the server console for the actual game response.'],202,['Cache-Control'=>'private,no-store']);
    }
}
