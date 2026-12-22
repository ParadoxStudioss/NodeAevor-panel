<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Permissions\RoleAudit;
use Pterodactyl\Services\NodeAevor\SessionRegistry;

final class RoleWorkspaceController extends Controller
{
    public function index(Request $request, RoleStore $roles, SessionRegistry $sessions): \Illuminate\View\View
    {
        $actor = $request->user();
        abort_unless($actor && $actor->use_totp && $sessions->current($request, $actor), 403, 'MFA and tracked browser session required.');
        return view('admin.nodeaevor.roles', $roles->workspace($actor->id));
    }

    public function change(Request $request, RoleStore $roles, SessionRegistry $sessions): \Illuminate\Http\RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor, 403);
        $roles->assertOwner($actor->id);
        $input = $request->validate([
            'operation'=>'required|in:create,update,clone,assign,revoke,delete',
            'current_password'=>'required|string|max:4096',
            'role_id'=>'nullable|integer|min:1', 'revision'=>'nullable|integer|min:1',
            'name'=>'nullable|string|max:80','description'=>'nullable|string|max:240','color'=>'nullable|string|size:7',
            'grants'=>'nullable|string|max:65536','user_id'=>'nullable|integer|min:1','duration_minutes'=>'nullable|integer|min:1|max:43200',
        ]);
        $sessions->stepUp($request, $actor, $input['current_password'], true);
        $op = $input['operation'];
        $id = (int) ($input['role_id'] ?? 0); $revision = (int) ($input['revision'] ?? 0);
        if ($op !== 'create' && (!$id || !$revision)) { throw ValidationException::withMessages(['role_id'=>'Role and revision required.']); }
        try {
            switch ($op) {
                case 'create': case 'update':
                    $grants = json_decode($input['grants'] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
                    if (!is_array($grants)) { throw new \InvalidArgumentException('Grant list required.'); }
                    $roles->save($actor->id, $op === 'create' ? null : $id, $revision, $input['name'] ?? '', $input['description'] ?? '', $input['color'] ?? '#5484EA', $grants);
                    break;
                case 'clone':
                    $roles->clone($actor->id, $id, $revision, $input['name'] ?? '');
                    break;
                case 'assign': case 'revoke':
                    if (empty($input['user_id'])) { throw new \InvalidArgumentException('User ID required.'); }
                    $expiry = isset($input['duration_minutes']) ? time() + (int) $input['duration_minutes'] * 60 : null;
                    $roles->member($actor->id,$id,$revision,(int) $input['user_id'],$op === 'assign',$expiry);
                    break;
                case 'delete':
                    $roles->delete($actor->id,$id,$revision);
                    break;
            }
        } catch (\InvalidArgumentException|\JsonException $e) {
            throw ValidationException::withMessages(['grants'=>'Invalid role definition, grant list, or scope.']);
        }
        return redirect()->route('admin.nodeaevor.roles')->with('status','Role workspace updated. Legacy authorization remains unchanged.');
    }

    public function customerGroups(Request $request, RoleStore $roles, SessionRegistry $sessions): \Illuminate\Http\RedirectResponse
    {
        $actor=$request->user(); abort_unless($actor,403);
        $roles->assertOwner($actor->id);
        $v=$request->validate(['operation'=>'required|in:create,assign,remove','group_id'=>'nullable|integer|min:1','user_id'=>'nullable|integer|min:1','expected_group'=>'nullable|integer|min:1','name'=>'nullable|string|max:80','current_password'=>'required|string|max:4096','reviewed'=>'accepted']);
        $sessions->stepUp($request,$actor,$v['current_password'],true);
        try { $roles->changeCustomerGroup($actor->id,$v['operation'],isset($v['group_id'])?(int)$v['group_id']:null,isset($v['user_id'])?(int)$v['user_id']:null,isset($v['expected_group'])?(int)$v['expected_group']:null,$v['name']??null); }
        catch (\InvalidArgumentException $e) { throw ValidationException::withMessages(['group_id'=>'Invalid customer group or membership request.']); }
        return redirect()->route('admin.nodeaevor.roles')->with('status','Customer group changed. Scoped credentials must be reissued.');
    }

    /** Owner-only read-only preview: evaluate live role grants against authoritative target ancestry. */
    public function preview(Request $request, RoleStore $roles, SessionRegistry $sessions): \Illuminate\View\View
    {
        $actor = $request->user();
        abort_unless($actor && $actor->use_totp && $sessions->current($request, $actor), 403);
        $roles->assertOwner($actor->id);
        $v = $request->validate(['user_id'=>'required|integer|min:1','server_id'=>'required|integer|min:1',
            'action'=>'required|string|max:100']);
        $spec = \Pterodactyl\Services\NodeAevor\Permissions\PermissionCatalog::actions()[$v['action']] ?? null;
        abort_unless($spec && $spec['required'] === ['server_id'], 422, 'Select a server-scoped non-file action.');
        $subject = \Pterodactyl\Models\User::query()->findOrFail($v['user_id']);
        $target = DB::table('servers as s')->join('nodes as n','s.node_id','=','n.id')->where('s.id',$v['server_id'])
            ->select('s.id','s.node_id','n.location_id')->first();
        abort_unless($target,404);
        $decision = $roles->decide($subject,$v['action'],['server_id'=>(int)$target->id,'node_id'=>(int)$target->node_id,'location_id'=>(int)$target->location_id]);
        return view('admin.nodeaevor.roles', $roles->workspace($actor->id) + ['preview'=>['user_id'=>(int)$subject->id,'server_id'=>(int)$target->id,'action'=>$v['action'],'decision'=>$decision,'legacy_admin'=>(bool)$subject->root_admin]]);
    }

    public function export(Request $request, RoleStore $roles, SessionRegistry $sessions): \Illuminate\Http\JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor && $actor->use_totp && $sessions->current($request, $actor), 403);
        $roles->assertOwner($actor->id);
        // Bounded export; audit contents are operator-controlled metadata, never token material.
        $after = (int) ($request->validate(['after'=>'nullable|integer|min:0'])['after'] ?? 0);
        $rows = DB::table('nodeaevor_role_events')->where('id','>',$after)->orderBy('id')->limit(500)->get();
        $previous = DB::table('nodeaevor_role_events')->where('id','<=',$after)->orderByDesc('id')->value('digest') ?? str_repeat('0',64);
        foreach ($rows as $row) {
            abort_unless(hash_equals($previous,$row->previous_digest) && hash_equals($row->digest,RoleAudit::digest((array)$row,(string)config('app.key'))),409,'Audit integrity check failed.');
            $previous = $row->digest;
        }
        return response()->json(['events'=>$rows,'next_after'=>$rows->last()?->id ?? $after],200,['Cache-Control'=>'no-store']);
    }
}
