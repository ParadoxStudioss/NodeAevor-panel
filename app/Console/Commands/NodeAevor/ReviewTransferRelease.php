<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
final class ReviewTransferRelease extends Command
{
 protected $signature='nodeaevor:transfer-release-plan {actor} {attempt} {side : source or target} {--backup-sha256=} {--confirmed-offline}';
 protected $description='Produce exact offline journal release plan after confirmed Panel outcome; non-authoritative files are quarantined';
 public function handle(RoleStore $roles):int {
  if(!config('nodeaevor.stage10.correlated_transfer'))return self::FAILURE;$actor=(int)$this->argument('actor');$roles->assertOwner($actor);$attempt=(string)$this->argument('attempt');$hash=(string)$this->option('backup-sha256');$side=(string)$this->argument('side');
  if(!preg_match('/\A[a-f0-9]{32}\z/',$attempt)||!preg_match('/\A[a-f0-9]{64}\z/',$hash)||!in_array($side,['source','target'],true)||!$this->option('confirmed-offline')||!$this->input->isInteractive()||!$this->confirm('Have you stopped both daemons and all writers, verified authoritative data and backup, and prevented any obsolete container from restarting?'))return self::FAILURE;
  $plan=DB::transaction(function()use($actor,$roles,$attempt,$hash,$side){$roles->assertOwner($actor);$t=ServerTransfer::query()->where('nodeaevor_attempt',$attempt)->firstOrFail();$s=Server::query()->whereKey($t->server_id)->lockForUpdate()->firstOrFail();$t=ServerTransfer::query()->whereKey($t->id)->lockForUpdate()->firstOrFail();if($t->successful===null||$s->node_id!==($t->successful?$t->new_node:$t->old_node)||$s->allocation_id!==($t->successful?$t->new_allocation:$t->old_allocation)||$s->transfer()->exists()||ServerTransfer::query()->where('server_id',$s->id)->where('id','>',$t->id)->exists())throw new \RuntimeException('Authoritative attempt not confirmed.');return ['version'=>1,'server_uuid'=>$s->uuid,'attempt'=>$attempt,'source_node'=>$t->old_node,'target_node'=>$t->new_node,'backup_sha256'=>$hash,'reviewed_offline'=>true,'side'=>$side,'outcome'=>$t->successful?'committed':'failed'];},5);
  $bytes=json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);$this->line($bytes);$this->line('SHA-256: '.hash('sha256',$bytes));return self::SUCCESS;
 }
}
