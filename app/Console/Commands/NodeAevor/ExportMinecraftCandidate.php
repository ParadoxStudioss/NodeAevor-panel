<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\{Server,User};
use Pterodactyl\Services\NodeAevor\Stage16\VersionPlans;
use Pterodactyl\Services\NodeAevor\Stage17\OfflineEnvelope;
final class ExportMinecraftCandidate extends Command {
    protected $signature='nodeaevor:minecraft-candidate {plan} {snapshot : SHA-256 of offline snapshot inventory}';
    protected $description='Export an approved, short-lived, signed offline candidate contract; never dispatch to a server';
    public function handle(VersionPlans $plans):int {
        if(!config('nodeaevor.stage17.offline_export')){$this->error('Offline export is disabled.');return 1;}
        $id=(string)$this->argument('plan');$snapshot=(string)$this->argument('snapshot');
        if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$snapshot))return 1;
        try{
            $row=DB::table(VersionPlans::TABLE)->where('id',$id)->where('state','reviewed')->first();if(!$row)throw new \RuntimeException('Approved plan required.');
            $export=$plans->offlineContract(User::query()->findOrFail($row->actor_id),Server::query()->findOrFail($row->server_id),$id);
            $this->line(json_encode(OfflineEnvelope::issue($export['contract'],$export['uuid'],$snapshot,(string)config('nodeaevor.stage17.offline_key'),time()),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));return 0;
        }catch(\Throwable $e){$this->error('Offline export rejected. Recheck approval, publisher evidence and operator configuration.');return 1;}
    }
}
