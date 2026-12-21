<?php
namespace Pterodactyl\Console\Commands\NodeAevor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
/** Stage 14 may consume this ordered, redacted, repeatable event stream by event ID. */
final class TransferAudit extends Command
{
 protected $signature='nodeaevor:transfer-audit {actor} {--after=0} {--limit=100}';
 protected $description='Export a bounded read-only infrastructure ownership event batch for the designated owner';
 public function handle(RoleStore $roles):int {
  if(!config('nodeaevor.stage10.transfer_history'))return self::FAILURE;
  $actor=(int)$this->argument('actor');$roles->assertOwner($actor);$after=(string)$this->option('after');$limit=(string)$this->option('limit');if(!preg_match('/\A[0-9]{1,18}\z/',$after)||!preg_match('/\A[1-9][0-9]{0,2}\z/',$limit)||(int)$limit>500)return self::FAILURE;
  $rows=DB::transaction(function()use($roles,$actor,$after,$limit){$roles->assertOwner($actor);return DB::table('nodeaevor_transfer_events')->where('id','>',(int)$after)->orderBy('id')->limit((int)$limit)->get(['id','transfer_id','server_id','source_node','target_node','event','created_at']);});
  $payload=['schema'=>'nodeaevor.infrastructure.transfer.v1','events'=>$rows,'next_after'=>$rows->isEmpty()?(int)$after:(int)$rows->last()->id];$this->line(json_encode($payload,JSON_THROW_ON_ERROR));return self::SUCCESS;
 }
}
