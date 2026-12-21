<?php
namespace Pterodactyl\Http\Controllers\Api\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage13\{CommunicationPolicy,Communications,NoticeFeed};
final class NotificationCenterController extends Controller {
 private function actor(Request $r,SessionRegistry $sessions):int {
  abort_unless(Communications::enabled(),404);$u=$r->user();abort_unless($u&&$u->currentAccessToken() instanceof TransientToken&&Auth::guard('web')->id()===$u->id,403);
  if(config('nodeaevor.sessions.enabled'))abort_unless($sessions->current($r,$u),403);return (int)$u->id;
 }
 public function index(Request $r,SessionRegistry $sessions,NoticeFeed $feed):\Illuminate\Http\JsonResponse {
  $id=$this->actor($r,$sessions);$v=$r->validate(['filter'=>'nullable|in:all,unread,archived,history','page'=>'nullable|integer|min:1|max:400','category'=>'nullable|in:all,'.implode(',',CommunicationPolicy::CATEGORIES),'summary'=>'nullable|boolean']);
  return response()->json($feed->list($id,$v['filter']??'all',(int)($v['page']??1),$v['category']??'all',!empty($v['summary'])))->header('Cache-Control','private, no-store');
 }
 public function change(Request $r,SessionRegistry $sessions,NoticeFeed $feed):\Illuminate\Http\JsonResponse {
  $id=$this->actor($r,$sessions);$v=$r->validate(['notice'=>'required|regex:/\A[ae]:[1-9][0-9]{0,17}\z/','revision'=>'required|integer|min:1|max:4294967295','operation'=>'required|in:read,unread,ack,archive,restore']);
  $feed->change($id,$v['notice'],(int)$v['revision'],$v['operation']);return response()->json(['ok'=>true])->header('Cache-Control','no-store');
 }
 public function preferences(Request $r,SessionRegistry $sessions):\Illuminate\Http\JsonResponse {
  $id=$this->actor($r,$sessions);$v=$r->validate(['email'=>'required|boolean','muted'=>'present|array|max:8','muted.*'=>'distinct|in:node,resource,maintenance,server,backup,audit,update,automation']);
  DB::table(Communications::P)->upsert([['user_id'=>$id,'email'=>(bool)$v['email'],'muted'=>json_encode(array_values($v['muted']),JSON_THROW_ON_ERROR)]],['user_id'],['email','muted']);return response()->json(['ok'=>true])->header('Cache-Control','no-store');
 }
}
