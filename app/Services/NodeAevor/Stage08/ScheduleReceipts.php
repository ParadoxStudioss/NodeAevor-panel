<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage08;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Permission;

/** Records dispatch acknowledgement, not daemon-side completion. A claimed task never replays automatically. */
final class ScheduleReceipts
{
    public static function permission(string $action, string $payload): ?string {
        return match($action) {
            Task::ACTION_COMMAND => Permission::ACTION_CONTROL_CONSOLE,
            Task::ACTION_BACKUP => Permission::ACTION_BACKUP_CREATE,
            Task::ACTION_POWER => match($payload) {
                'start' => Permission::ACTION_CONTROL_START,
                'stop', 'kill' => Permission::ACTION_CONTROL_STOP,
                'restart' => Permission::ACTION_CONTROL_RESTART,
                default => null,
            },
            default => null,
        };
    }
    public static function allowed(Task $task, Server $server, ?int $actorId): bool {
        $id = $actorId ?? $task->nodeaevor_author_id;
        if (!$id) { return false; } // Legacy automatic tasks require explicit authorized review.
        $actor = User::query()->find($id);
        $permission = self::permission($task->action,$task->payload);
        return $actor !== null && $permission !== null && $actor->can(Permission::ACTION_SCHEDULE_UPDATE,$server) && $actor->can($permission,$server);
    }
    public static function claim(Task $task, string $run): bool {
        return DB::table('nodeaevor_schedule_receipts')->insertOrIgnore([
            'server_id'=>$task->server->id,'schedule_id'=>$task->schedule_id,'task_id'=>$task->id,'run_id'=>$run,'action'=>$task->action,'state'=>'claimed','started_at'=>now(),
        ]) === 1;
    }
    /** A killed worker can have sent an effect before acknowledging it. */
    public static function preserveUncertain(Task $task, string $run): bool {
        return DB::transaction(function () use ($task, $run) {
            $receipt = DB::table('nodeaevor_schedule_receipts')->where('run_id', $run)->where('task_id', $task->id)->lockForUpdate()->first();
            if (!$receipt || !in_array($receipt->state, ['claimed', 'unknown', 'acknowledged'], true)) { return false; }
            if ($receipt->state === 'claimed') { self::finish($task, $run, 'unknown'); }
            return true;
        });
    }
    public static function finish(Task $task,string $run,string $state): void {
        if (!in_array($state,['acknowledged','unknown','denied','skipped'],true)) {throw new \InvalidArgumentException('Invalid schedule receipt.');}
        DB::table('nodeaevor_schedule_receipts')->where('run_id',$run)->where('task_id',$task->id)->where('state','claimed')->update(['state'=>$state,'finished_at'=>now()]);
    }
}
