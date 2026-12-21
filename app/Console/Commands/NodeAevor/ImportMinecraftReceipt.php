<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\NodeAevor\Stage17\OfflineReceipt;
use Pterodactyl\Services\NodeAevor\Stage16\VersionPlans;
final class ImportMinecraftReceipt extends Command {
    protected $signature='nodeaevor:minecraft-receipt {file : Private signed offline receipt JSON}';
    protected $description='Record trusted offline progress only; never authorize or report a live installation';
    public function handle():int {
        if(!config('nodeaevor.stage17.offline_export'))return 1;
        try{
            $path=(string)$this->argument('file');if(!is_file($path)||is_link($path)||filesize($path)>4096)throw new \RuntimeException();
            $r=OfflineReceipt::decode(file_get_contents($path),(string)config('nodeaevor.stage17.offline_key'),time());
            DB::transaction(function()use($r){
                $server=Server::query()->where('uuid',$r['server_uuid'])->lockForUpdate()->firstOrFail();
                $plan=DB::table(VersionPlans::TABLE)->where('server_id',$server->id)->where('digest',$r['plan_digest'])->where('state','reviewed')->lockForUpdate()->first();if(!$plan)throw new \RuntimeException();
                $table=DB::table('nodeaevor_minecraft_receipts');$old=(clone $table)->where('nonce',$r['nonce'])->lockForUpdate()->first();
                if($old&&($old->plan_id!==$plan->id||(int)$old->server_id!==$server->id||$old->snapshot_sha256!==$r['snapshot_sha256']||$old->candidate_sha256!==$r['candidate_sha256']||$r['observed']<(int)$old->observed))throw new \RuntimeException();
                if(!OfflineReceipt::transition($old->phase??null,$r['phase']))throw new \RuntimeException();
                if(!$old&&(clone $table)->where('plan_id',$plan->id)->count()>=20)throw new \RuntimeException();
                $table->updateOrInsert(['nonce'=>$r['nonce']],['plan_id'=>$plan->id,'server_id'=>$server->id,'snapshot_sha256'=>$r['snapshot_sha256'],'candidate_sha256'=>$r['candidate_sha256'],'phase'=>$r['phase'],'observed'=>$r['observed'],'health'=>$r['health']]);
            });$this->info('Offline receipt recorded; no live game health claim.');return 0;
        }catch(\Throwable $e){$this->error('Offline receipt rejected.');return 1;}
    }
}
