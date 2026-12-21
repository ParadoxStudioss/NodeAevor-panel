<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Pterodactyl\Services\NodeAevor\Stage17\LiveCutovers;
final class ApplyMinecraftCutover extends Command {
    protected $signature='nodeaevor:minecraft-cutover {id : Private attestation file or attempt ID} {--confirm-isolated-maintenance : Confirm players and external writers are fenced} {--status : Refresh the exact attempt} {--commit-runtime : Commit verified target configuration and finalize the fenced operation} {--recover : Reconcile a stopped or interrupted cutover after reviewing retained data}';
    protected $description='Opt-in reviewed Minecraft live cutover and recovery';
    public function handle(LiveCutovers $service):int {
        try{$id=(string)$this->argument('id');$status=$this->option('status');$recover=$this->option('recover');$confirm=$this->option('confirm-isolated-maintenance');$commit=$this->option('commit-runtime');
            if(((int)$status+(int)$recover+(int)$commit)>1||(!$status&&!$confirm)||($status&&$confirm))throw new \RuntimeException('Explicit maintenance confirmation required for apply or recovery.');
            if($commit)$row=$service->commitRuntime($id);elseif($status||$recover)$row=$service->refresh($id,$recover);else{if(!is_file($id)||is_link($id)||filesize($id)>8192||(fileperms($id)&0077)!==0)throw new \RuntimeException('Private signed review file required.');$raw=file_get_contents($id);if(!is_string($raw))throw new \RuntimeException('Review unavailable.');$row=$service->start($raw);}
            $this->line(json_encode(array_intersect_key((array)$row,array_flip(['attempt','plan_digest','state','before','after','observed_at'])),JSON_THROW_ON_ERROR));return 0;
        }catch(\Throwable $e){$this->error('Cutover refused or state uncertain. Inspect existing attempt and retain both volumes; never blindly redispatch.');return 1;}
    }
}
