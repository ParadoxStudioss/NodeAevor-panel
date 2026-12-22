<?php
namespace Pterodactyl\Services\NodeAevor\Stage06;

use Illuminate\Support\Facades\{Crypt,DB,Schema};
use Illuminate\Support\Str;
use Pterodactyl\Models\{Server,User,Permission};

final class ConsoleSnapshots
{
    private const TABLE='nodeaevor_console_snapshots';
    public const TTL=604800;
    public const MAX=10;

    public static function permitted(Server $server, User $actor):bool {
        return (bool)config('nodeaevor.stage06.console_snapshots',false)
            && (int)$server->owner_id === (int)$actor->id && $actor->can(Permission::ACTION_WEBSOCKET_CONNECT,$server);
    }
    private static function records(Server $server) {
        return DB::table(self::TABLE)->where('server_id',$server->id)->where('owner_id',$server->owner_id)->where('expires_at','>',time());
    }
    public static function list(Server $server):array {
        return self::records($server)->orderByDesc('created_at')->limit(self::MAX)->get(['id','line_count','created_at','expires_at'])->all();
    }
    public static function create(Server $server,array $lines):string {
        DB::table(self::TABLE)->where('server_id',$server->id)->where('expires_at','<=',time())->delete();
        abort_unless(DB::table(self::TABLE)->where('server_id',$server->id)->count()<self::MAX,409,'Snapshot quota reached. Delete an earlier snapshot first.');
        $id=(string)Str::uuid();$now=time();
        DB::table(self::TABLE)->insert(['id'=>$id,'server_id'=>$server->id,'owner_id'=>$server->owner_id,'line_count'=>count($lines),'ciphertext'=>Crypt::encryptString(json_encode($lines,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE)),'created_at'=>$now,'expires_at'=>$now+self::TTL]);
        return $id;
    }
    public static function read(Server $server,string $id):array {
        $row=self::records($server)->where('id',$id)->first();abort_unless($row,404);
        return json_decode(Crypt::decryptString($row->ciphertext),true,8,JSON_THROW_ON_ERROR);
    }
    public static function delete(Server $server,string $id):void {abort_unless(self::records($server)->where('id',$id)->delete()===1,404);}
    public static function prune():void {
        if(!Schema::hasTable(self::TABLE))return;
        $ids=DB::table(self::TABLE)->where('expires_at','<=',time())->limit(500)->pluck('id');
        DB::table(self::TABLE)->whereIn('id',$ids)->delete();
    }
}
