<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Pterodactyl\Services\NodeAevor\Stage17\Preparations;
final class PrepareMinecraft extends Command {
    protected $signature='nodeaevor:minecraft-prepare {id : Approved plan ID or existing preparation attempt} {--confirm-stop : Explicitly authorize graceful stop and complete snapshot} {--status : Refresh an existing attempt} {--reconcile : Retire an interrupted snapshot-only attempt after review}';
    protected $description='Opt-in snapshot-only preparation on the current Wings node; never installs or starts Minecraft';
    public function handle(Preparations $service):int {
        try {
            $id=(string)$this->argument('id');$status=$this->option('status');$reconcile=$this->option('reconcile');$confirm=$this->option('confirm-stop');
            if($status&&$reconcile||($status||$reconcile)&&$confirm||!$status&&!$reconcile&&!$confirm){$this->error('Choose one explicit preparation, status or recovery operation.');return 1;}
            $r=$status||$reconcile?$service->refresh($id,$reconcile):$service->start($id);
            $this->line(json_encode(array_intersect_key((array)$r,array_flip(['attempt','plan_digest','state','archive_sha256','inventory_sha256','archive_bytes','observed_at'])),JSON_THROW_ON_ERROR));
            $this->info('Snapshot preparation only. No live installation or startup has been performed.');return 0;
        }catch(\Throwable $e){$this->error('Preparation rejected or status uncertain. Check the existing attempt; do not redispatch.');return 1;}
    }
}
