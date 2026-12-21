<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Pterodactyl\Services\NodeAevor\Stage17\AutomaticUpdates;
final class AutomaticMinecraftUpdate extends Command {
    protected $signature='nodeaevor:minecraft-automatic {phase : next, prepare, snapshot, activate, status, review} {node : Trusted colocated node ID} {id? : Exact update receipt}';
    protected $description='Trusted local update worker protocol; exact approved Stage 8 plans only';
    public function handle(AutomaticUpdates $service):int {
        try{$phase=(string)$this->argument('phase');$node=(string)$this->argument('node');if(!ctype_digit($node)||(int)$node<1)throw new \RuntimeException();$id=(string)$this->argument('id');$raw=null;if($phase==='activate'){$raw=stream_get_contents(STDIN,8193);if(!is_string($raw)||strlen($raw)>8192)throw new \RuntimeException();}$r=$phase==='next'?$service->next((int)$node):$service->step($id,(int)$node,$phase,$raw);$this->line(json_encode($r,JSON_THROW_ON_ERROR));return 0;}catch(\Throwable $e){$this->error('Automatic update refused or uncertain; inspect retained receipts.');return 1;}
    }
}
