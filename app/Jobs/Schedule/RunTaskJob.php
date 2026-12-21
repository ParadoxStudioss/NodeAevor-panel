<?php

namespace Pterodactyl\Jobs\Schedule;

use Carbon\CarbonImmutable;
use Pterodactyl\Models\Task;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Pterodactyl\Services\Backups\InitiateBackupService;
use Pterodactyl\Repositories\Wings\DaemonPowerRepository;
use Pterodactyl\Repositories\Wings\DaemonCommandRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

class RunTaskJob implements ShouldQueue
{
    use Queueable;
    use DispatchesJobs;
    use SerializesModels;

    /**
     * RunTaskJob constructor.
     */
    public function __construct(public Task $task, public bool $manualRun = false, public ?string $runId = null, public ?int $actorId = null)
    {
        $this->queue = 'standard';
    }

    /**
     * Run the job and send actions to the daemon running the server.
     *
     * @throws \Throwable
     */
    public function handle(
        DaemonCommandRepository $commandRepository,
        InitiateBackupService $backupService,
        DaemonPowerRepository $powerRepository,
    ) {
        if ($this->runId !== null) {
            $this->task->refresh();
            $schedule = $this->task->schedule()->firstOrFail();
            if ($schedule->nodeaevor_run_id !== $this->runId || !$schedule->is_processing) { return; }
        }
        // Do not process a task that is not set to active, unless it's been manually triggered.
        if (!$this->task->schedule->is_active && !$this->manualRun) {
            $this->markTaskNotQueued();
            $this->markScheduleComplete();

            return;
        }

        $server = $this->task->server;
        // If we made it to this point and the server status is not null it means the
        // server was likely suspended or marked as reinstalling after the schedule
        // was queued up. Just end the task right now — this should be a very rare
        // condition.
        if (!is_null($server->status)) {
            $this->failed();

            return;
        }

        $guarded = $this->runId !== null;
        if ($guarded) {
            $receipts = \Pterodactyl\Services\NodeAevor\Stage08\ScheduleReceipts::class;
            // Reload permissions and task scope at dispatch, not from a serialized snapshot.
            $this->task->refresh();
            $server = $this->task->server()->firstOrFail();
            if (!$receipts::claim($this->task, $this->runId)) { return; }
            if (!$receipts::allowed($this->task, $server, $this->actorId)) {
                $receipts::finish($this->task, $this->runId, 'denied');
                $this->failed(); return;
            }
        }
        // Perform the provided task against the daemon.
        try {
            switch ($this->task->action) {
                case Task::ACTION_POWER:
                    $powerRepository->setServer($server)->send($this->task->payload);
                    break;
                case Task::ACTION_COMMAND:
                    $commandRepository->setServer($server)->send($this->task->payload);
                    break;
                case Task::ACTION_BACKUP:
                    $backupService->setIgnoredFiles(explode(PHP_EOL, $this->task->payload))->handle($server, null, true);
                    break;
                default:
                    throw new \InvalidArgumentException('Invalid task action provided: ' . $this->task->action);
            }
        } catch (\Throwable $exception) {
            if ($guarded) {
                $receipts::finish($this->task, $this->runId, 'unknown');
                $this->markTaskNotQueued();
                // Keep the run reservation until the operator verifies quiescence.
                // Never re-run an ambiguous effect on the next cron tick.
                return; // Ambiguous remote effect is never automatically repeated.
            }
            // If this isn't a DaemonConnectionException on a task that allows for failures
            // throw the exception back up the chain so that the task is stopped.
            if (!($this->task->continue_on_failure && $exception instanceof DaemonConnectionException)) {
                throw $exception;
            }
        }

        if ($guarded) { $receipts::finish($this->task, $this->runId, 'acknowledged'); }
        $this->markTaskNotQueued();
        $this->queueNextTask();
    }

    /**
     * Handle a failure while sending the action to the daemon or otherwise processing the job.
     */
    public function failed(?\Exception $exception = null)
    {
        if ($this->runId !== null && \Pterodactyl\Services\NodeAevor\Stage08\ScheduleReceipts::preserveUncertain($this->task, $this->runId)) {
            $this->markTaskNotQueued();
            return; // A killed worker is not evidence that the remote action failed.
        }
        $this->markTaskNotQueued();
        $this->markScheduleComplete();
    }

    /**
     * Get the next task in the schedule and queue it for running after the defined period of wait time.
     */
    private function queueNextTask()
    {
        /** @var Task|null $nextTask */
        $nextTask = Task::query()->where('schedule_id', $this->task->schedule_id)
            ->orderBy('sequence_id', 'asc')
            ->where('sequence_id', '>', $this->task->sequence_id)
            ->first();

        if (is_null($nextTask)) {
            $this->markScheduleComplete();

            return;
        }

        $nextTask->update(['is_queued' => true]);

        $this->dispatch((new self($nextTask, $this->manualRun, $this->runId, $this->actorId))->delay($nextTask->time_offset));
    }

    /**
     * Marks the parent schedule as being complete.
     */
    private function markScheduleComplete()
    {
        $query = $this->task->schedule();
        $fields = ['is_processing' => false, 'last_run_at' => CarbonImmutable::now()->toDateTimeString()];
        if ($this->runId !== null) {
            $query->where('nodeaevor_run_id', $this->runId);
            $fields['nodeaevor_run_id'] = null;
        }
        $query->update($fields);
    }

    /**
     * Mark a specific task as no longer being queued.
     */
    private function markTaskNotQueued()
    {
        if ($this->runId !== null && $this->task->schedule()->where('nodeaevor_run_id',$this->runId)->doesntExist()) { return; }
        $this->task->update(['is_queued' => false]);
    }
}
