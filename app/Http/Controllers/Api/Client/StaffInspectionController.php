<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;

/** First isolated policy-enforced endpoint. No mutations, secrets, file paths or daemon grants. */
final class StaffInspectionController extends Controller
{
    public function node(Request $request, RoleStore $roles, SessionRegistry $sessions, string $id): \Illuminate\Http\JsonResponse
    {
        $actor = $request->user();
        abort_unless(config('nodeaevor.roles.inspection_enabled') && $actor && $actor->use_totp
            && $actor->currentAccessToken() instanceof TransientToken && Auth::guard('web')->id() === $actor->id
            && $sessions->current($request, $actor), 403);
        $target = DB::table('nodes')->where('id', $id)->select('id', 'name', 'location_id', 'maintenance_mode')->first();
        abort_unless($target && $roles->decide($actor, 'nodes.read', [
            'node_id' => (int) $target->id, 'location_id' => (int) $target->location_id,
        ])['allowed'], 404);
        return response()->json(['id' => (int) $target->id, 'name' => $target->name,
            'location_id' => (int) $target->location_id, 'maintenance' => (bool) $target->maintenance_mode], 200, ['Cache-Control' => 'no-store']);
    }

    public function server(Request $request, RoleStore $roles, SessionRegistry $sessions, string $id): \Illuminate\Http\JsonResponse
    {
        $actor = $request->user();
        abort_unless(config('nodeaevor.roles.inspection_enabled') && $actor && $actor->use_totp
            && $actor->currentAccessToken() instanceof TransientToken && Auth::guard('web')->id() === $actor->id
            && $sessions->current($request,$actor), 403);
        // Resolve ancestry from the database, never from user-controlled query parameters.
        $target = DB::table('servers as s')->join('nodes as n','s.node_id','=','n.id')
            ->where('s.id',$id)->select('s.id','s.name','s.node_id','n.location_id')->first();
        abort_unless($target && $roles->decide($actor,'servers.read',[
            'server_id'=>(int)$target->id,'node_id'=>(int)$target->node_id,'location_id'=>(int)$target->location_id,
        ])['allowed'], 404);
        return response()->json(['id'=>(int)$target->id,'name'=>$target->name,'node_id'=>(int)$target->node_id,'location_id'=>(int)$target->location_id],200,['Cache-Control'=>'no-store']);
    }
}
