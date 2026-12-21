<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
final class ReconcileAdminOperation extends Command
{
    protected $signature='nodeaevor:admin-operation-reconcile {operation} {--confirmed-stopped}';
    protected $description='Retire one interrupted administrative operation without replaying it';
    public function handle(): int
    {
        $id=(string)$this->argument('operation');
        if(!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/',$id)||!$this->option('confirmed-stopped')||!$this->input->isInteractive()||!$this->confirm('Have you independently confirmed the exact operation is stopped and reviewed its effects?'))return 1;
        $count=DB::table('nodeaevor_admin_operations')->where('id',$id)->whereIn('state',['claimed','uncertain'])->update(['state'=>'reconciled','updated_at'=>now()]);
        if($count!==1){$this->error('Operation no longer eligible.');return 1;}
        $this->info('Operation retired. No effect replayed and no success asserted.');return 0;
    }
}
