<?php
namespace Pterodactyl\Services\NodeAevor\Stage08;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Backup;

/** Redacted, idempotent internal event contract for later notification and metrics integrations. */
final class ResourceEvents
{
    public const TABLE='nodeaevor_resource_events';
    public const BACKUP_KINDS=['backup.completed','backup.failed','backup.overdue'];
    public static function backup(Backup $backup,string $kind):void
    {
        if(!config('nodeaevor.stage08.resource_events',false)){return;}
        if(!in_array($kind,self::BACKUP_KINDS,true)){throw new \InvalidArgumentException('Unsupported resource event.');}
        // Automation-created backup outcomes must not cause recursive workflow chains.
        $suppressed=DB::table(WorkflowExecutor::RESERVATIONS)->where('server_id',$backup->server_id)->exists();
        DB::table(self::TABLE)->insertOrIgnore(['server_id'=>$backup->server_id,'kind'=>$kind,'resource'=>$backup->uuid,'automation_suppressed'=>$suppressed,'created_at'=>now()]);
    }
    public function overdue():void
    {
        $ids=Backup::query()->whereNull('completed_at')->where('created_at','<',now()->subHours(2))->whereNotExists(function($q){$q->selectRaw('1')->from(self::TABLE)->whereColumn(self::TABLE.'.server_id','backups.server_id')->whereColumn(self::TABLE.'.resource','backups.uuid')->where(self::TABLE.'.kind','backup.overdue');})->orderBy('id')->limit(100)->pluck('id');
        foreach($ids as $id){DB::transaction(function()use($id){$backup=Backup::query()->whereKey($id)->whereNull('completed_at')->lockForUpdate()->first();if($backup){self::backup($backup,'backup.overdue');}});}
    }
    public function deliver(WorkflowTriggers $triggers):void
    {
        $rows=DB::table(self::TABLE)->whereNull('processed_at')->orderBy('id')->limit(50)->get();
        foreach($rows as $row){
            try{
                if(!$row->automation_suppressed){$triggers->resourceEvent($row);}
                DB::table(self::TABLE)->where('id',$row->id)->whereNull('processed_at')->update(['processed_at'=>now()]);
            }catch(\Throwable){/* Recover via deterministic trigger receipts; do not log payload or claim success. */}
        }
    }
}
