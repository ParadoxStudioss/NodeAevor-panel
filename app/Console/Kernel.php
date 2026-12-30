<?php

namespace Pterodactyl\Console;

use Ramsey\Uuid\Uuid;
use Pterodactyl\Models\ActivityLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Console\PruneCommand;
use Pterodactyl\Repositories\Eloquent\SettingsRepository;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Pterodactyl\Services\Telemetry\TelemetryCollectionService;
use Pterodactyl\Console\Commands\Schedule\ProcessRunnableCommand;
use Pterodactyl\Console\Commands\Maintenance\PruneOrphanedBackupsCommand;
use Pterodactyl\Console\Commands\Maintenance\CleanServiceBackupFilesCommand;

class Kernel extends ConsoleKernel
{
    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');
    }

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // https://laravel.com/docs/10.x/upgrade#redis-cache-tags
        $schedule->command('cache:prune-stale-tags')->hourly();
        $schedule->call(fn()=>\Pterodactyl\Services\NodeAevor\Stage06\ConsoleSnapshots::prune())->hourly()->name('nodeaevor:console-snapshot-retention')->withoutOverlapping();
        // Retention remains active even when the version feature is disabled.
        $schedule->call(fn()=>\Pterodactyl\Services\NodeAevor\Stage07\FileHistory::prune())->hourly()->name('nodeaevor:file-history-retention')->withoutOverlapping();
        $schedule->call(fn()=>\Pterodactyl\Services\NodeAevor\Stage18\McpApprovals::prune())->daily()->name('nodeaevor:mcp-retention')->withoutOverlapping();
        if (config('nodeaevor.roles.inspection_enabled')) {
            $schedule->call(fn () => app(\Pterodactyl\Services\NodeAevor\Permissions\StaffCredentialStore::class)->prune())->daily()->name('nodeaevor:prune-staff-credentials')->withoutOverlapping();
        }
        if (config('nodeaevor.sessions.enabled')) {
            $schedule->call(fn () => \Pterodactyl\Services\NodeAevor\IdentityChallenges::prune())->hourly()->name('nodeaevor:prune-identity-challenges')->withoutOverlapping();
            $schedule->call(fn () => app(\Pterodactyl\Services\NodeAevor\TrustedDevices::class)->prune())->daily()->name('nodeaevor:prune-devices')->withoutOverlapping();
            $schedule->call(fn () => app(\Pterodactyl\Services\NodeAevor\SessionRegistry::class)->prune())->daily()->name('nodeaevor:prune-sessions')->withoutOverlapping();
            $schedule->call(fn () => \Pterodactyl\Services\NodeAevor\SecurityEventLog::prune())->daily()->name('nodeaevor:prune-security-events')->withoutOverlapping();
        }

        if (config('nodeaevor.stage09.admin_operations')) {
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage09\AdminOperations::class)->poll())->everyMinute()->name('nodeaevor:admin-operations')->withoutOverlapping();
        }

        if (\Pterodactyl\Services\NodeAevor\Stage10\FleetExecution::enabled()) {
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage10\FleetExecution::class)->poll())->everyMinute()->name('nodeaevor:fleet-execution')->withoutOverlapping();
        }

        // These minute jobs dispatch probes or reconcile locked incident rows.
        // Bound abandoned scheduler locks below the three-minute minimum stale window.
        if (\Pterodactyl\Services\NodeAevor\Stage11\Monitor::enabled()) {
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage11\Monitor::class)->schedule())->everyMinute()->name("nodeaevor:host-monitoring")->withoutOverlapping(2);
        }

        if (\Pterodactyl\Services\NodeAevor\Stage13\Communications::enabled()) {
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage13\DeliveryWorker::class)->poll())->everyMinute()->name('nodeaevor:communications')->withoutOverlapping(3);
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage13\Communications::class)->prune())->daily()->name('nodeaevor:communications-retention')->withoutOverlapping();
        }

        if (\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled()) {
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::class)->tick())->everyMinute()->name('nodeaevor:incidents')->withoutOverlapping(2);
        }

        if (\Pterodactyl\Services\NodeAevor\Stage16\VersionPlans::enabled()) {
            $schedule->call(function(){
                // Purge offline progress only with its expired parent plan, not active review history.
                \Illuminate\Support\Facades\DB::transaction(function(){
                    $plans=\Illuminate\Support\Facades\DB::table('nodeaevor_minecraft_plans');
                    $ids=(clone $plans)->where('expires_at','<',time()-30*86400)->limit(500)->lockForUpdate()->pluck('id');
                    \Illuminate\Support\Facades\DB::table('nodeaevor_minecraft_receipts')->whereIn('plan_id',$ids)->delete();
                    $plans->whereIn('id',$ids)->delete();
                });
            })->daily()->name('nodeaevor:minecraft-plan-retention')->withoutOverlapping();
        }
        if (\Pterodactyl\Services\NodeAevor\Stage15\PublicStatus::enabled()) {
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage15\PublicStatus::class)->tick())->everyMinute()->name('nodeaevor:public-status')->withoutOverlapping(3);
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage15\Subscriptions::class)->poll())->everyMinute()->name('nodeaevor:status-mail')->withoutOverlapping(10);
            $schedule->call(function(){app(\Pterodactyl\Services\NodeAevor\Stage15\PublicStatus::class)->prune();app(\Pterodactyl\Services\NodeAevor\Stage15\Subscriptions::class)->prune();})->daily()->name('nodeaevor:status-retention')->withoutOverlapping();
        }

        // Execute scheduled commands for servers every minute, as if there was a normal cron running.
        $schedule->command(ProcessRunnableCommand::class)->everyMinute()->withoutOverlapping();
        if (config('nodeaevor.stage08.workflow_runtime', false)) {
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage08\WorkflowTriggers::class)->poll())->everyMinute()->name('nodeaevor:workflow-triggers')->withoutOverlapping();
            $schedule->call(function () {
                // Bounded fair poll; each queued job independently claims the durable row.
                $ids = \Illuminate\Support\Facades\DB::table('nodeaevor_workflow_runs')->where('state','active')->orderBy('updated_at')->limit(100)->pluck('id');
                foreach ($ids as $id) { dispatch(new \Pterodactyl\Jobs\Schedule\TickWorkflowRun($id)); }
            })->everyMinute()->name('nodeaevor:workflow-tick')->withoutOverlapping();
        }
        if (config('nodeaevor.stage08.resource_events', false)) {
            $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage08\ResourceEvents::class)->overdue())->everyMinute()->name('nodeaevor:backup-overdue')->withoutOverlapping();
            if(config('nodeaevor.stage08.workflow_runtime',false)){
                $schedule->call(fn()=>app(\Pterodactyl\Services\NodeAevor\Stage08\ResourceEvents::class)->deliver(app(\Pterodactyl\Services\NodeAevor\Stage08\WorkflowTriggers::class)))->everyMinute()->name('nodeaevor:resource-events')->withoutOverlapping();
            }
        }
        $schedule->command(CleanServiceBackupFilesCommand::class)->daily();

        if (config('backups.prune_age')) {
            // Every 30 minutes, run the backup pruning command so that any abandoned backups can be deleted.
            $schedule->command(PruneOrphanedBackupsCommand::class)->everyThirtyMinutes();
        }

        if (config('activity.prune_days')) {
            $schedule->command(PruneCommand::class, ['--model' => [ActivityLog::class]])->daily();
        }

        if (config('pterodactyl.telemetry.enabled')) {
            $this->registerTelemetry($schedule);
        }
    }

    /**
     * I wonder what this does.
     *
     * @throws \Pterodactyl\Exceptions\Model\DataValidationException
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    private function registerTelemetry(Schedule $schedule): void
    {
        $settingsRepository = app()->make(SettingsRepository::class);

        $uuid = $settingsRepository->get('app:telemetry:uuid');
        if (is_null($uuid)) {
            $uuid = Uuid::uuid4()->toString();
            $settingsRepository->set('app:telemetry:uuid', $uuid);
        }

        // Calculate a fixed time to run the data push at, this will be the same time every day.
        $time = hexdec(str_replace('-', '', substr($uuid, 27))) % 1440;
        $hour = floor($time / 60);
        $minute = $time % 60;

        // Run the telemetry collector.
        $schedule->call(app()->make(TelemetryCollectionService::class))->description('Collect Telemetry')->dailyAt("$hour:$minute");
    }
}
