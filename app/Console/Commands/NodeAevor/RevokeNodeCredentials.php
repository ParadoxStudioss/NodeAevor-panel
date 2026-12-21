<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
final class RevokeNodeCredentials extends Command
{
 protected $signature='nodeaevor:node-revoke {actor} {node} {--confirmed-offline}';
 protected $description='Revoke an offline maintenance node credential and outstanding enrollment tokens; never prints new credentials';
 public function handle(RoleStore $roles,Encrypter $encrypter):int {
  if(!config('nodeaevor.stage10.enrollment'))return self::FAILURE;$actor=(int)$this->argument('actor');$id=(int)$this->argument('node');$roles->assertOwner($actor);
  if(!$this->option('confirmed-offline')||!$this->input->isInteractive()||!$this->confirm('Have you stopped Wings and every server on this node, enabled maintenance, and prepared to install a new configuration before restart?'))return self::FAILURE;
  DB::transaction(function()use($roles,$encrypter,$actor,$id){$roles->assertOwner($actor);$node=Node::query()->whereKey($id)->lockForUpdate()->firstOrFail();if(!$node->maintenance_mode||ServerTransfer::query()->whereNull('successful')->where(fn($q)=>$q->where('old_node',$id)->orWhere('new_node',$id))->exists())throw new \RuntimeException('Maintenance and no pending transfer required.');
   $node->forceFill(['daemon_token_id'=>Str::random(Node::DAEMON_TOKEN_ID_LENGTH),'daemon_token'=>$encrypter->encrypt(Str::random(Node::DAEMON_TOKEN_LENGTH))])->saveOrFail();DB::table('nodeaevor_node_enrollments')->where('node_id',$id)->whereNull('consumed_at')->whereNull('revoked_at')->update(['revoked_at'=>time()]);DB::table('nodeaevor_node_credential_events')->insert(['node_id'=>$id,'actor_id'=>$actor,'event'=>'credential_revoked','created_at'=>now()]);
  },5);$this->info('Previous Panel credential revoked. Issue a new single-use enrollment token before restarting the stopped daemon.');return self::SUCCESS;
 }
}
