<?php
namespace Pterodactyl\Http\Controllers\Api\Remote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Stage10\EnrollmentPolicy;
use Pterodactyl\Http\Controllers\Controller;
final class NodeEnrollmentController extends Controller
{
 public function __invoke(Request $r,int $id,RoleStore $roles):\Illuminate\Http\JsonResponse {
  abort_unless(config('nodeaevor.stage10.enrollment')&&$r->isSecure(),404);
  $digest=EnrollmentPolicy::digest((string)$r->bearerToken());abort_unless($digest,403);
  $preview=DB::table('nodeaevor_node_enrollments')->where('digest',$digest)->first();abort_unless($preview&&(int)$preview->node_id===$id,403);
  $configuration=DB::transaction(function()use($roles,$preview,$id,$digest){
   $roles->assertOwner((int)$preview->actor_id);
   $node=Node::query()->whereKey($id)->lockForUpdate()->first();abort_unless($node&&$node->scheme==='https',403);
   $row=DB::table('nodeaevor_node_enrollments')->where('digest',$digest)->lockForUpdate()->first();
   abort_unless($row&&(int)$row->actor_id===(int)$preview->actor_id&&EnrollmentPolicy::valid($row,$id,EnrollmentPolicy::revision($node->daemon_token_id,$node->daemon_token),time()),403);
   $config=$node->getConfiguration();
   DB::table('nodeaevor_node_enrollments')->where('id',$row->id)->update(['consumed_at'=>time()]);return $config;
  },5);
  return response()->json($configuration)->header('Cache-Control','no-store, private');
 }
}
