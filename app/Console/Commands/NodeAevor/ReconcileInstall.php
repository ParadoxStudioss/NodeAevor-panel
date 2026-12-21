<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
final class ReconcileInstall extends Command
{
    protected $signature='nodeaevor:install-reconcile {attempt} {--confirmed-stopped}';
    protected $description='Retire one interrupted attempt after independently confirming the installer has stopped';
    public function handle(): int
    {
        if (!config('nodeaevor.stage09.correlated_install') || !$this->option('confirmed-stopped') || !$this->input->isInteractive() || !$this->confirm('Have you independently confirmed the exact installer has stopped and no remote action remains?')) return 1;
        $id=(string)$this->argument('attempt');
        if(!preg_match('/\A[a-f0-9]{32}\z/',$id))return 1;
        $observed=DB::table('nodeaevor_install_attempts')->where('attempt',$id)->first();
        if(!$observed)return 1;
        $changed=DB::transaction(function()use($id,$observed){
            $server=Server::query()->whereKey($observed->server_id)->lockForUpdate()->first();
            $row=DB::table('nodeaevor_install_attempts')->where('attempt',$id)->lockForUpdate()->first();
            if(!$server||!$row||$row->state!=='reserved'||$server->status!==Server::STATUS_INSTALLING||(int)$row->node_id!==$server->node_id)return false;
            $server->update(['status'=>$row->reinstall?Server::STATUS_REINSTALL_FAILED:Server::STATUS_INSTALL_FAILED]);
            DB::table('nodeaevor_install_attempts')->where('attempt',$id)->update(['state'=>'reconciled','updated_at'=>now()]);return true;
        });
        if(!$changed){$this->error('Attempt no longer eligible.');return 1;}
        $this->info('Attempt retired as failed; explicit retry is required. No files or allocations removed.');return 0;
    }
}
