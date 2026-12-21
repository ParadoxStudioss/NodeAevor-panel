<?php

namespace Pterodactyl\Services\NodeAevor\Stage18;

use Illuminate\Support\Facades\{DB,Schema};
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Services\NodeAevor\Permissions\StaffCredentialPolicy;
use Pterodactyl\Models\User;

/** A credential cannot approve itself. The designated Owner reviews the exact request in a fresh MFA session. */
final class McpApprovals
{
    private const TABLE='nodeaevor_mcp_approvals';
    public const TTL=600;

    public static function request(array $context,string $id,string $action): array {
        $key=$context['key'];$now=time();
        abort_unless($context['caps']['power']&&StaffCredentialPolicy::powerAction($action)&&McpProtocol::uuid($id),403);
        $prior=DB::table(self::TABLE)->where('id',$id)->first();
        if($prior){abort_unless($prior->credential_id===$key->id&&$prior->action===$action,409);return self::status($key,$id);}
        abort_if(DB::table(self::TABLE)->where('credential_id',$key->id)->where('expires_at','>',$now)->whereIn('state',['pending','approved'])->count()>=3,429,'Too many pending reviews.');
        DB::table(self::TABLE)->insert(['id'=>$id,'credential_id'=>$key->id,'actor_id'=>$key->user_id,'server_id'=>$key->server_id,
            'binding_digest'=>$key->binding_digest,'action'=>$action,'state'=>'pending','created_at'=>$now,'expires_at'=>min($now+self::TTL,(int)$key->expires_at)]);
        return self::status($key,$id);
    }

    /** Called under ownership lock by the existing scoped power admission and effect-time recheck. */
    public static function approved(object $key,string $id,string $action):bool {
        $row=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();
        return self::matches($row,$key,$action,time());
    }

    public static function matches(?object $row,object $key,string $action,int $now):bool {
        return $row!==null && $row->state==='approved' && $row->credential_id===$key->id
            && (int)$row->actor_id===(int)$key->user_id && (int)$row->server_id===(int)$key->server_id
            && hash_equals((string)$row->binding_digest,(string)$key->binding_digest)
            && $row->action===$action && (int)$row->expires_at>$now && $row->reviewer_id!==null;
    }

    public static function status(object $key,string $id):array {
        $row=DB::table(self::TABLE)->where('id',$id)->where('credential_id',$key->id)->first();
        abort_unless($row,404);
        $receipt=DB::table('nodeaevor_staff_power_receipts')->where('id',$id)->where('credential_id',$key->id)->first(['state']);
        return ['operation'=>$id,'action'=>$row->action,'server_id'=>(int)$row->server_id,
            'state'=>$receipt?->state??((int)$row->expires_at<=time()&&in_array($row->state,['pending','approved'],true)?'expired':$row->state),
            'expires_at'=>(int)$row->expires_at,'approval_path'=>'/admin/nodeaevor/mcp'];
    }

    public function review(User $reviewer,string $id,string $decision,OwnershipService $owners):void {
        abort_unless(config('nodeaevor.stage18.mcp')&&config('nodeaevor.stage18.mcp_power')&&McpProtocol::uuid($id)&&in_array($decision,['approved','denied'],true),403);
        $owners->locked(function($state)use($reviewer,$id,$decision){
            $fresh=User::query()->lockForUpdate()->findOrFail($reviewer->id);
            abort_unless($state->state==='claimed'&&(int)$state->owner_id===(int)$fresh->id&&$fresh->root_admin&&$fresh->use_totp
                &&hash_equals(\Pterodactyl\Services\NodeAevor\LoginChallenge::stamp($reviewer),\Pterodactyl\Services\NodeAevor\LoginChallenge::stamp($fresh)),403);
            $row=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();
            abort_unless($row&&$row->state==='pending'&&(int)$row->expires_at>time(),409,'Request expired or already reviewed.');
            $key=DB::table('nodeaevor_staff_credentials')->where('id',$row->credential_id)->where('audience','mcp')->first();
            abort_unless($key&&$key->revoked_at===null&&(int)$key->expires_at>time()&&hash_equals((string)$key->binding_digest,(string)$row->binding_digest),409,'Credential is no longer active.');
            DB::table(self::TABLE)->where('id',$id)->update(['state'=>$decision,'reviewer_id'=>$fresh->id,'reviewed_at'=>time()]);
        });
    }

    public static function recent():array {
        return DB::table(self::TABLE.' as a')->leftJoin('servers as s','s.id','=','a.server_id')
            ->leftJoin('nodeaevor_staff_power_receipts as r',fn($join)=>$join->on('a.id','=','r.id')->on('a.credential_id','=','r.credential_id'))
            ->orderByDesc('a.created_at')->limit(100)->get(['a.id','a.actor_id','a.server_id','s.name as server_name','a.action','a.state','a.created_at','a.expires_at','a.reviewer_id','r.state as receipt_state'])->all();
    }

    public static function event(array $ctx,string $tool,string $outcome):void {
        DB::table('nodeaevor_mcp_events')->insert(['credential_id'=>$ctx['key']->id,'actor_id'=>$ctx['actor']->id,
            'server_id'=>$ctx['target']->id,'tool'=>$tool,'outcome'=>$outcome,'occurred_at'=>time()]);
    }
    public static function prune():void {
        foreach([self::TABLE=>'expires_at','nodeaevor_mcp_events'=>'occurred_at'] as $table=>$field){
            if(!Schema::hasTable($table))continue;
            $ids=DB::table($table)->where($field,'<',time()-30*86400)->orderBy($field)->limit(500)->pluck('id');
            DB::table($table)->whereIn('id',$ids)->delete();
        }
    }
}
