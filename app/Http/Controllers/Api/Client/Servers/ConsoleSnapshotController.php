<?php
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\{Server,User};
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\NodeAevor\Stage06\ConsoleSnapshots;

final class ConsoleSnapshotController extends Controller
{
    private function operate(Request $request,Server $server,callable $action) {
        return DB::transaction(function()use($request,$server,$action){
            $fresh=Server::query()->lockForUpdate()->findOrFail($server->id);
            $actor=User::query()->findOrFail($request->user()->id);
            $fresh->validateCurrentState();abort_unless(ConsoleSnapshots::permitted($fresh,$actor),403);
            return $action($fresh);
        });
    }

    public function index(Request $request,Server $server):\Illuminate\Http\JsonResponse {
        if(!ConsoleSnapshots::permitted($server,$request->user()))return response()->json(['enabled'=>false,'snapshots'=>[]],200,['Cache-Control'=>'no-store']);
        return $this->operate($request,$server,fn($fresh)=>response()->json(['enabled'=>true,'snapshots'=>ConsoleSnapshots::list($fresh)],200,['Cache-Control'=>'no-store']));
    }
    public function create(Request $request,Server $server,DaemonServerRepository $daemon):\Illuminate\Http\JsonResponse {
        $request->validate(['reviewed'=>'accepted']);
        return $this->operate($request,$server,function($fresh)use($daemon){
            $lines=$daemon->setServer($fresh)->consoleTail();
            $id=ConsoleSnapshots::create($fresh,$lines);
            Activity::event('server:console.snapshot')->property('snapshot',$id)->log();
            return response()->json(['id'=>$id],201,['Cache-Control'=>'no-store']);
        });
    }
    public function show(Request $request,Server $server,string $snapshot):\Illuminate\Http\JsonResponse {
        return $this->operate($request,$server,fn($fresh)=>response()->json(['lines'=>ConsoleSnapshots::read($fresh,$snapshot)],200,['Cache-Control'=>'no-store']));
    }
    public function destroy(Request $request,Server $server,string $snapshot):\Illuminate\Http\Response {
        return $this->operate($request,$server,function($fresh)use($snapshot){ConsoleSnapshots::delete($fresh,$snapshot);return response()->noContent();});
    }
}
