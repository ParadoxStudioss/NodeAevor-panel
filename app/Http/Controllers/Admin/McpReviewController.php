<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\{OwnershipService,SessionRegistry};
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Stage18\McpApprovals;

final class McpReviewController extends Controller
{
    private function actor(Request $r, RoleStore $roles, SessionRegistry $sessions):\Pterodactyl\Models\User {
        $actor=$r->user();
        abort_unless($actor&&$actor->use_totp&&$sessions->current($r,$actor)&&($r->isSecure()||app()->environment('testing')),403);
        $roles->assertOwner($actor->id);return $actor;
    }
    public function index(Request $r,RoleStore $roles,SessionRegistry $sessions):\Illuminate\Http\Response {
        $this->actor($r,$roles,$sessions);
        abort_unless(config('nodeaevor.stage18.mcp'),404);
        return response()->view('admin.nodeaevor.mcp',['approvals'=>McpApprovals::recent(),
            'events'=>DB::table('nodeaevor_mcp_events')->orderByDesc('id')->limit(100)->get(['actor_id','server_id','tool','outcome','occurred_at'])])->header('Cache-Control','no-store');
    }
    public function review(Request $r,RoleStore $roles,SessionRegistry $sessions,McpApprovals $approvals,OwnershipService $owners):\Illuminate\Http\RedirectResponse {
        $actor=$this->actor($r,$roles,$sessions);
        $v=$r->validate(['operation'=>'required|uuid','decision'=>'required|in:approved,denied','password'=>'required|string|max:4096','reviewed'=>'accepted']);
        $sessions->stepUp($r,$actor,$v['password'],true);
        $approvals->review($actor,strtolower($v['operation']),$v['decision'],$owners);
        return redirect()->route('admin.nodeaevor.mcp')->with('status','Review recorded; no power action was dispatched by this form.');
    }
}
