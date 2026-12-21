<?php

namespace Pterodactyl\Services\Schedules;

use Exception;
use Pterodactyl\Models\Schedule;
use Illuminate\Contracts\Bus\Dispatcher;
use Pterodactyl\Jobs\Schedule\RunTaskJob;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

class ProcessScheduleService
{
    /**
     * ProcessScheduleService constructor.
     */
    public function __construct(private ConnectionInterface $connection, private Dispatcher $dispatcher, private DaemonServerRepository $serverRepository)
    {
    }

    /**
     * Process a schedule and push the first task onto the queue worker.
     *
     * @throws \Throwable
     */
    public function handle(Schedule $schedule, bool $now = false, ?int $actorId = null): void
    {
        $guarded = (bool) config('nodeaevor.stage08.schedule_history', false);
        $run = $guarded ? (string) \Illuminate\Support\Str::uuid() : null;
        $task = $schedule->tasks()->orderBy('sequence_id')->first();
        if (is_null($task)) {
            throw new DisplayException('Cannot process schedule for task execution: no tasks are registered.');
        }

        $this->connection->transaction(function () use ($schedule, $task, $guarded, $run) {
            if (config('nodeaevor.stage08.workflow_runtime', false)) {
                \Pterodactyl\Models\Server::query()->whereKey($schedule->server_id)->lockForUpdate()->firstOrFail();
                if (\Illuminate\Support\Facades\DB::table('nodeaevor_workflow_reservations')->where('server_id',$schedule->server_id)->exists() || \Illuminate\Support\Facades\DB::table('nodeaevor_workflow_runs')->where('server_id',$schedule->server_id)->whereIn('state',['active','unknown_reconcile','cancelled_reconcile'])->exists()) {
                    throw new DisplayException('Server has an active or unresolved workflow.');
                }
            }
            if ($guarded) {
                $current = Schedule::query()->whereKey($schedule->id)->lockForUpdate()->firstOrFail();
                if ($current->is_processing || $current->nodeaevor_run_id !== null) { throw new DisplayException('Schedule already processing.'); }
            }
            if ($guarded) { $schedule->forceFill(['nodeaevor_run_id' => $run]); }
            $schedule->forceFill([
                'is_processing' => true,
                'next_run_at' => $schedule->getNextRunDate(),
            ])->saveOrFail();

            $task->update(['is_queued' => true]);
        });

        $job = new RunTaskJob($task, $now, $run, $actorId);
        if ($schedule->only_when_online) {
            // Check that the server is currently in a starting or running state before executing
            // this schedule if this option has been set.
            try {
                $details = $this->serverRepository->setServer($schedule->server)->getDetails();
                $state = $details['state'] ?? 'offline';
                // If the server is stopping or offline just do nothing with this task.
                if (in_array($state, ['offline', 'stopping'])) {
                    $job->failed();

                    return;
                }
            } catch (\Exception $exception) {
                if (!$exception instanceof DaemonConnectionException) {
                    // If we encountered some exception during this process that wasn't just an
                    // issue connecting to Wings run the failed sequence for a job. Otherwise we
                    // can just quietly mark the task as completed without actually running anything.
                    $job->failed($exception);
                }
                $job->failed();

                return;
            }
        }

        if (!$now) {
            $this->dispatcher->dispatch($job->delay($task->time_offset));
        } else {
            // When using dispatchNow the RunTaskJob::failed() function is not called automatically
            // so we need to manually trigger it and then continue with the exception throw.
            //
            // @see https://github.com/pterodactyl/panel/issues/2550
            try {
                $this->dispatcher->dispatchNow($job);
            } catch (\Exception $exception) {
                $job->failed($exception);

                throw $exception;
            }
        }
    }
}
