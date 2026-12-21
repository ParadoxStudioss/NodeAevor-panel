<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Schedule;
final class ReconcileAutomation extends Command {
    protected $signature='nodeaevor:reconcile-automation {kind : schedule or workflow} {run : exact run identity} {--confirm-quiescent : Verify no worker or remote effect remains active before release}';
    protected $description='Release an uncertain automation reservation after independent operator reconciliation; never retry the effect';
    public function handle():int {
        if(!$this->option('confirm-quiescent')){$this->error('Explicit quiescence confirmation is required.');return 1;}
        $id=(string)$this->argument('run');$kind=$this->argument('kind');
        $ok=DB::transaction(function()use($id,$kind){
            if($kind==='schedule'){
                $s=Schedule::query()->where('nodeaevor_run_id',$id)->lockForUpdate()->first();if(!$s){return false;}
                DB::table('nodeaevor_schedule_receipts')->where('run_id',$id)->where('state','claimed')->update(['state'=>'unknown','finished_at'=>now()]);$s->tasks()->update(['is_queued'=>false]);$s->forceFill(['is_active'=>false,'is_processing'=>false,'nodeaevor_run_id'=>null])->saveOrFail();return true;
            }
            if($kind==='workflow'){
                $r=DB::table('nodeaevor_workflow_runs')->where('id',$id)->whereIn('state',['unknown_reconcile','cancelled_reconcile'])->lockForUpdate()->first();if(!$r){return false;}
                DB::table('nodeaevor_workflow_runs')->where('id',$id)->update(['state'=>'reconciled','pending'=>null,'updated_at'=>now()]);DB::table('nodeaevor_workflow_reservations')->where('run_id',$id)->delete();return true;
            }return false;
        });
        if(!$ok){$this->error('No matching reservation released.');return 1;}$this->info('Reservation released; no remote action retried.');return 0;
    }
}
