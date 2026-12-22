<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Services\NodeAevor\OwnershipService;
final class ReconcileStaffPower extends Command
{
    protected $signature='nodeaevor:staff-power-reconcile {operation} {--confirmed-stopped}';
    protected $description='Retire one independently reviewed scoped power receipt without replay';
    public function handle(OwnershipService $owners): int
    {
        $id=strtolower((string)$this->argument('operation'));
        if(!Str::isUuid($id)||!$this->option('confirmed-stopped')||!$this->input->isInteractive()||!$this->confirm('Have you independently confirmed the exact request is no longer executing and reviewed its effects?'))return 1;
        $count=$owners->locked(function($state)use($id){
            if($state->state!=='claimed'||!$state->owner_id)return 0;
            $count=DB::table('nodeaevor_staff_power_receipts')->where('id',$id)->whereIn('state',['claimed','uncertain'])->update(['state'=>'reviewed','updated_at'=>time(),'reviewed_owner_id'=>(int)$state->owner_id]);
            return $count;
        });
        if($count!==1){$this->error('Receipt not eligible.');return 1;}
        $this->info('Receipt retired. No effect replayed and no success asserted.');return 0;
    }
}
