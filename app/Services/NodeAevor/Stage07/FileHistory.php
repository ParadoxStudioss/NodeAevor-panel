<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage07;

use Illuminate\Support\Facades\{Crypt,DB,Schema};
use Illuminate\Support\Str;
use Pterodactyl\Models\{Server,User};

/** Opt-in encrypted versions of prior contents from guarded editor saves only. */
final class FileHistory
{
    public const MAX_BYTES = 262144;
    public const MAX_VERSIONS = 20;
    public const TTL = 604800;
    private const TABLE = 'nodeaevor_file_versions';

    public static function permitted(Server $server, User $actor):bool {
        return (bool)config('nodeaevor.stage07.file_history',false) && (int)$server->owner_id === (int)$actor->id;
    }
    private static function records(Server $server, string $path) {
        return DB::table(self::TABLE)->where('server_id',$server->id)->where('owner_id',$server->owner_id)
            ->where('path_digest',hash('sha256',$path))->where('expires_at','>',time());
    }
    /** Caller holds the server-row lock and verifies current ownership. Reject rather than silently evict retained versions. */
    public static function retain(Server $server, User $actor, string $path, string $prior):void {
        abort_unless(self::permitted($server,$actor),403);
        abort_unless(FileRevision::text($prior,self::MAX_BYTES),422,'Version exceeds the 256 KiB history limit.');
        DB::table(self::TABLE)->where('server_id',$server->id)->where('expires_at','<=',time())->delete();
        abort_unless(DB::table(self::TABLE)->where('server_id',$server->id)->count()<self::MAX_VERSIONS,409,'Version quota reached. Save without retention or wait for expiry.');
        $now=time();
        DB::table(self::TABLE)->insert(['id'=>(string)Str::uuid(),'server_id'=>$server->id,'owner_id'=>$actor->id,
            'path_digest'=>hash('sha256',$path),'revision'=>FileRevision::digest($prior),'bytes'=>strlen($prior),
            'ciphertext'=>Crypt::encryptString($prior),'created_at'=>$now,'expires_at'=>$now+self::TTL]);
    }
    public static function list(Server $server, User $actor, string $path):array {
        abort_unless(self::permitted($server,$actor),403);
        return self::records($server,$path)->orderByDesc('created_at')->orderBy('id')->limit(self::MAX_VERSIONS)
            ->get(['id','revision','bytes','created_at','expires_at'])->all();
    }
    public static function read(Server $server, User $actor, string $path, string $id):array {
        abort_unless(self::permitted($server,$actor),403);
        $row=self::records($server,$path)->where('id',$id)->first();abort_unless($row,404);
        $content=Crypt::decryptString($row->ciphertext);
        abort_unless(FileRevision::text($content,self::MAX_BYTES)&&FileRevision::matches($row->revision,$content),409,'Version integrity check failed.');
        return ['revision'=>$row->revision,'content'=>$content];
    }
    public static function prune():int {
        if(!Schema::hasTable(self::TABLE))return 0;
        $ids=DB::table(self::TABLE)->where('expires_at','<=',time())->orderBy('expires_at')->limit(500)->pluck('id');
        return DB::table(self::TABLE)->whereIn('id',$ids)->delete();
    }
}
