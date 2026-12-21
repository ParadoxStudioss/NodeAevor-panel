<?php

declare(strict_types=1);

namespace Pterodactyl\Console\Commands\NodeAevor;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Facades\Activity;

final class ReconcileRestore extends Command
{
    protected $signature = 'nodeaevor:restore-reconcile {server : Server UUID} {attempt : Exact restore attempt UUID} {--confirmed-stopped : Operator verified no restore process remains}';
    protected $description = 'Mark an interrupted correlated restore as failed after independent verification; never resumes or retries it.';
    public function handle(): int
    {
        if (!$this->option('confirmed-stopped') || !$this->confirm('Have you independently verified the restore is no longer running? Partial files may remain.')) {
            return self::FAILURE;
        }
        $ok = DB::transaction(function (): bool {
            $server = Server::query()->where('uuid', $this->argument('server'))->lockForUpdate()->first();
            if (!$server || $server->status !== Server::STATUS_RESTORING_BACKUP) return false;
            $record = DB::table('nodeaevor_restore_attempts')->where('server_id', $server->id)->lockForUpdate()->first();
            if (!$record || !in_array($record->state, ['pending', 'uncertain'], true) || !hash_equals($record->attempt, $this->argument('attempt'))) return false;
            DB::table('nodeaevor_restore_attempts')->where('server_id', $server->id)->update(['state' => 'failed', 'finished_at' => time()]);
            $server->update(['status' => null]);
            Activity::event('server:backup.restore-reconciled-failed')->subject($server)->log();
            return true;
        });
        $this->line($ok ? 'Restore marked failed; inspect and recover data before starting the server.' : 'No matching active restore was changed.');
        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
