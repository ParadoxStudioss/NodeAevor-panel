<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Called under the server row lock. A lost daemon response leaves a durable reservation. */
final class InstallAttempts
{
    public static function enabled(): bool { return (bool)config('nodeaevor.stage09.correlated_install'); }
    public static function reserve(Server $server, bool $reinstall): ?string
    {
        if (!self::enabled()) return null;
        $active=DB::table('nodeaevor_install_attempts')->where('server_id',$server->id)->where('state','reserved')->exists();
        if ($active) throw new ConflictHttpException('An installation attempt remains unresolved.');
        $id=bin2hex(random_bytes(16));
        DB::table('nodeaevor_install_attempts')->insert(['attempt'=>$id,'server_id'=>$server->id,'node_id'=>$server->node_id,'reinstall'=>$reinstall,'egg_digest'=>ReviewedTemplate::digest($server->egg),'state'=>'reserved','created_at'=>now(),'updated_at'=>now()]);
        return $id;
    }
    public static function consume(Server $server, ?string $attempt, bool $reinstall, bool $success): bool
    {
        if (!self::enabled()) return true;
        $row=DB::table('nodeaevor_install_attempts')->where('server_id',$server->id)->where('state','reserved')->lockForUpdate()->first();
        if (!$row || !InstallAttemptPolicy::matches($row,$server->node_id,$attempt,$reinstall,$server->status)) return false;
        return DB::table('nodeaevor_install_attempts')->where('attempt',$attempt)->where('state','reserved')->update(['state'=>$success?'succeeded':'failed','updated_at'=>now()])===1;
    }
    public static function unresolved(Server $server): bool
    {
        return self::enabled() && DB::table('nodeaevor_install_attempts')->where('server_id',$server->id)->where('state','reserved')->exists();
    }
}
