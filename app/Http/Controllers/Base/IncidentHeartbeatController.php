<?php
namespace Pterodactyl\Http\Controllers\Base;
use Illuminate\Http\Request;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Stage14\{Incidents,Heartbeat};

final class IncidentHeartbeatController extends Controller {
 public function __invoke(Request $r):\Illuminate\Http\JsonResponse {
  $token=config('nodeaevor.stage14.heartbeat_token');$provided=$r->bearerToken();abort_unless(Incidents::enabled()&&is_string($token)&&strlen($token)>=32&&strlen($token)<=256&&is_string($provided)&&hash_equals($token,$provided),404);
  try{$state=Heartbeat::inspect();}catch(\Throwable){$state=['status'=>'unknown','observed_at'=>time(),'components'=>[]];}
  return response()->json($state,$state['status']==='healthy'?200:503)->header('Cache-Control','private, no-store');
 }
}
