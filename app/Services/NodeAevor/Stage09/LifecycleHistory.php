<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/** Observed events, not attempt-correlated receipts. Never store commands or credentials. */
final class LifecycleHistory
{
    public static function enabled(): bool { return (bool) config('nodeaevor.stage09.lifecycle_history'); }

    public static function record(Server $server, string $event, ?string $before, ?string $after): void
    {
        if (!self::enabled()) return;
        $entry = LifecyclePolicy::entry($event, $before, $after);
        DB::table('nodeaevor_install_events')->insert($entry + ['server_id'=>$server->id, 'node_id'=>$server->node_id, 'created_at'=>now()]);
    }

    public static function recent(Server $server): array
    {
        if (!self::enabled()) return [];
        return DB::table('nodeaevor_install_events')->where('server_id',$server->id)->orderByDesc('id')->limit(50)->get()->all();
    }
}
