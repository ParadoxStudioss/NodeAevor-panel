<?php
namespace Pterodactyl\Services\NodeAevor\Stage08;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Backups\InitiateBackupService;

/** Start at most one locked preflight backup; never perform a destructive mutation while it is pending. */
final class AutomaticBackupPreflight
{
    public function __construct(private ReinstallBackupGuard $guard,private InitiateBackupService $backups){}
    public function prepare(Server $server,User $actor,string $operation,string $permission): void
    {
        $ready=DB::transaction(function()use($server,$actor,$operation,$permission){
            $current=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->can($permission,$current),403);
            try{$this->guard->assertFresh($current,$operation);return true;}catch(DisplayException){}
            abort_unless($actor->can('backup.create',$current)&&$actor->can('backup.delete',$current),403,'A locked backup requires backup creation and lock authority.');
            if($current->backups()->whereNull('completed_at')->exists()){return false;}
            // No quota override or eviction; upstream limits and throttles still apply.
            $this->backups->setIsLocked(true)->setIgnoredFiles([])->handle($current,'NodeAevor preflight: '.$operation,false);
            return false;
        });
        if(!$ready){throw new DisplayException('A backup is pending for '.$operation.'. No update was performed. Wait for successful completion and retry.');}
    }
}
