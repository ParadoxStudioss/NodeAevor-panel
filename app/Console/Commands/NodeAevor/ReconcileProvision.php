<?php
namespace Pterodactyl\Console\Commands\NodeAevor;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

final class ReconcileProvision extends Command
{
    protected $signature='nodeaevor:provision-reconcile {request : Exact request UUID} {--confirmed-stopped : Independently verified original dispatch has stopped}';
    protected $description='Reconcile a self-service provisioning reservation without deleting, retrying or claiming installation success.';
    public function handle(): int
    {
        $id=(string)$this->argument('request');
        if(!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$id)||!$this->option('confirmed-stopped'))return self::FAILURE;
        $row=DB::table('nodeaevor_provision_requests')->where('id',$id)->first();
        if(!$row||!in_array($row->state,['reserved','uncertain'],true))return self::FAILURE;
        if(!$this->confirm('Verified original dispatch is stopped and no untracked Wings instance remains? Existing server data will be preserved.'))return self::FAILURE;
        $ok=DB::transaction(function()use($id,$row){
            // Same lock order as admission: actor, request, then existing server if present.
            if(!User::query()->whereKey($row->user_id)->lockForUpdate()->first())return false;
            $current=DB::table('nodeaevor_provision_requests')->where('id',$id)->lockForUpdate()->first();
            if(!$current||!in_array($current->state,['reserved','uncertain'],true))return false;
            $server=Server::query()->where('external_id','na-provision-'.$id)->lockForUpdate()->first();
            if($server&&(int)$server->owner_id!==(int)$current->user_id)return false;
            DB::table('nodeaevor_provision_requests')->where('id',$id)->update(['state'=>$server?'reconciled_existing':'reconciled_absent','server_id'=>$server?->id,'updated_at'=>now()]);
            return true;
        });
        $this->line($ok?'Request reconciled; existing servers were not changed.':'No request changed.');
        return $ok?self::SUCCESS:self::FAILURE;
    }
}
