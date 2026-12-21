<?php
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Database;
use Pterodactyl\Services\NodeAevor\Stage08\DatabaseTransfer;
use Pterodactyl\Services\NodeAevor\Stage08\DatabaseSnapshotFormat;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Contracts\Extensions\HashidsInterface;
final class DatabaseTransferController {
    private function guard(Request $r,Server $server,Database $d,bool $write):Database {
        abort_unless(config('nodeaevor.stage08.database_transfer',false),404);abort_unless($r->user()->can('database.read',$server)&&$r->user()->can('database.view_password',$server)&&(!$write||$r->user()->can('database.update',$server)),403);return $server->databases()->whereKey($d->id)->firstOrFail();
    }
    public function export(Request $r,Server $server,Database $database,DatabaseTransfer $transfer):Response {
        $d=$this->guard($r,$server,$database,false);try{$data=$transfer->export($d);}catch(\Throwable){throw new DisplayException('Snapshot export could not be verified. No partial data returned.');}
        Activity::event('server:database.snapshot-export')->subject($d)->log();return new Response($data,200,['Content-Type'=>'application/json','Content-Disposition'=>'attachment; filename="database-data.json"','Cache-Control'=>'private,no-store']);
    }
    public function restore(Request $r,Server $server,Database $database,DatabaseTransfer $transfer):JsonResponse {
        $d=$this->guard($r,$server,$database,true);$raw=$r->getContent();abort_if(strlen($raw)>DatabaseSnapshotFormat::MAX_BYTES+1024,413);abort_unless($r->header('X-Confirm-Database')===$d->database,422,'Exact empty destination confirmation required.');
        try{$rows=$transfer->restore($d,$raw);}catch(\Throwable){throw new DisplayException('Data restore failed or is unconfirmed. Verify the destination before retrying.');}
        Activity::event('server:database.snapshot-restore')->subject($d)->property('rows',$rows)->log();return new JsonResponse(['rows'=>$rows],200,['Cache-Control'=>'private,no-store']);
    }
    public function copy(Request $r,Server $server,Database $database,DatabaseTransfer $transfer,HashidsInterface $hashids):JsonResponse {
        $source=$this->guard($r,$server,$database,true);$targetId=$r->input('destination');abort_unless(is_string($targetId)&&strlen($targetId)<128,422);$id=$hashids->decodeFirst($targetId);$target=$this->guard($r,$server,$server->databases()->whereKey($id)->firstOrFail(),true); \Pterodactyl\Services\NodeAevor\Stage08\ResourceScope::require($r->user(),$server,'database',$target->id);abort_unless($target->id!==$source->id&&$r->input('confirm')===$target->database,422,'Confirm a distinct empty destination.');
        try{$rows=$r->boolean('create_schema')?$transfer->cloneSchema($source,$target):$transfer->restore($target,$transfer->export($source));}catch(\Throwable){throw new DisplayException('Database copy failed or is unconfirmed; original was not deleted.');}
        Activity::event('server:database.snapshot-copy')->subject($source,$target)->property('rows',$rows)->log();return new JsonResponse(['rows'=>$rows,'source_preserved'=>true],200,['Cache-Control'=>'private,no-store']);
    }
}
