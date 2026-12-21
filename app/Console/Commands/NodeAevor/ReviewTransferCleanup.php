<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Stage10\TransferHistory;
final class ReviewTransferCleanup extends Command
{
 protected $signature='nodeaevor:transfer-cleanup-plan {actor} {attempt} {--backup-sha256=} {--confirmed-offline}';
 protected $description='Produce a reviewed old-node quarantine plan without deleting files or changing ownership';
 public function handle(RoleStore $roles):int {
  if(!config('nodeaevor.stage10.correlated_transfer'))return self::FAILURE;$actor=(int)$this->argument('actor');$roles->assertOwner($actor);$attempt=(string)$this->argument('attempt');$hash=(string)$this->option('backup-sha256');if(!preg_match('/\A[a-f0-9]{32}\z/',$attempt)||!preg_match('/\A[a-f0-9]{64}\z/',$hash)||!$this->option('confirmed-offline')||!$this->input->isInteractive()||!$this->confirm('Have you independently verified the destination contents and backup checksum, stopped both daemons and all writers, and confirmed the old source is safe to quarantine?'))return self::FAILURE;
  $plan=DB::transaction(function()use($actor,$roles,$attempt,$hash){$roles->assertOwner($actor);$t=ServerTransfer::query()->where('nodeaevor_attempt',$attempt)->firstOrFail();$s=Server::query()->whereKey($t->server_id)->lockForUpdate()->firstOrFail();$t=ServerTransfer::query()->whereKey($t->id)->lockForUpdate()->firstOrFail();if($t->successful!==true||$s->node_id!==$t->new_node||$s->allocation_id!==$t->new_allocation||$s->transfer()->exists()||ServerTransfer::query()->where('server_id',$s->id)->where('id','>',$t->id)->exists())throw new \RuntimeException('Authoritative binding not confirmed.');TransferHistory::record($t,'cleanup_requested',$actor);return ['version'=>1,'server_uuid'=>$s->uuid,'attempt'=>$attempt,'source_node'=>$t->old_node,'target_node'=>$t->new_node,'backup_sha256'=>$hash,'reviewed_offline'=>true];},5);
  $bytes=json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);$this->line($bytes);$this->line('SHA-256: '.hash('sha256',$bytes));return self::SUCCESS;
 }
}
