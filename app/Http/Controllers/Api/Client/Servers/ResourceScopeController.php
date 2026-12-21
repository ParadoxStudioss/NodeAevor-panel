<?php
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Services\NodeAevor\Stage08\ResourceScope;

/** Owner-managed restrictive scopes. No credential data or cross-server IDs may be assigned. */
final class ResourceScopeController
{
    private function authorizeOwner(Request $request,Server $server): void
    {
        abort_unless($request->user()->root_admin || $request->user()->id===$server->owner_id,403);
    }
    public function show(Request $request,Server $server,User $user): JsonResponse
    {
        $this->authorizeOwner($request,$server);
        $member=$server->subusers()->where('user_id',$user->id)->firstOrFail();
        $resources=[];
        foreach(ResourceScope::RELATIONS as $kind=>$relation){
            $resources[$kind]=$server->{$relation}()->orderBy('id')->limit(201)->pluck('id')->all();
        }
        return new JsonResponse(['scope'=>(object)($member->resource_scope??[]),'resources'=>$resources],200,['Cache-Control'=>'private,no-store']);
    }
    public function update(Request $request,Server $server,User $user): JsonResponse
    {
        $this->authorizeOwner($request,$server);
        abort_unless(is_array($request->input('scope')),422);
        try{$scope=ResourceScope::normalize($request->input('scope'));}catch(\InvalidArgumentException $e){abort(422,$e->getMessage());}
        DB::transaction(function()use($request,$server,$user,$scope){
            $server=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();$this->authorizeOwner($request,$server);
            $member=$server->subusers()->where('user_id',$user->id)->lockForUpdate()->firstOrFail();
            foreach($scope as $kind=>$ids){$relation=ResourceScope::RELATIONS[$kind];abort_unless($server->{$relation}()->whereIn('id',$ids)->count()===count($ids),422,'Resource is not assigned to this server.');}
            $member->forceFill(['resource_scope'=>$scope?:null])->saveOrFail();
            \Pterodactyl\Jobs\RevokeSftpAccessJob::dispatch($user->uuid,$server)->afterCommit();
            Activity::event('server:subuser.resource-scope')->subject($user)->property('scope',$scope)->log();
        });
        return new JsonResponse(['scope'=>(object)$scope],200,['Cache-Control'=>'private,no-store']);
    }
}
