<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\User;

final class WorkspacePreferencesController extends Controller
{
    private function user(Request $request): User {
        $user = $request->user();
        abort_unless($user && $request->hasSession() && $user->currentAccessToken() instanceof TransientToken && Auth::guard('web')->id() === $user->id, 403);
        abort_unless(Schema::hasTable('nodeaevor_workspace_preferences'), 503, 'Workspace preferences migration required.');
        return $user;
    }

    public function show(Request $request): \Illuminate\Http\JsonResponse {
        $user = $this->user($request);
        $row = DB::table('nodeaevor_workspace_preferences')->where('user_id',$user->id)->first();
        return response()->json(['revision'=>(int)($row->revision??0),'preferences'=>$row?json_decode($row->preferences,true,32,JSON_THROW_ON_ERROR):null],200,['Cache-Control'=>'no-store']);
    }

    public function update(Request $request): \Illuminate\Http\JsonResponse {
        $user = $this->user($request);
        abort_if(strlen($request->getContent()) > 32768, 413);
        $rules = [
            'revision'=>'required|integer|min:0|max:4294967294',
            'preferences'=>'required|array:favorites,recent,groups,layout,view,group,widgets,saved',
            'preferences.favorites'=>'present|array|max:100','preferences.favorites.*'=>'required|uuid|distinct',
            'preferences.recent'=>'present|array|max:100','preferences.recent.*'=>'required|uuid|distinct',
            'preferences.groups'=>'present|array|max:100','preferences.groups.*'=>'required|string|max:40',
            'preferences.layout'=>'required|in:list,grid','preferences.view'=>'required|in:all,favorites,recent',
            'preferences.group'=>'present|nullable|string|max:40',
            'preferences.widgets'=>'present|array|max:3','preferences.widgets.*'=>'required|in:summary,navigation,inventory|distinct',
            'preferences.saved'=>'present|array|max:20','preferences.saved.*'=>'required|array:name,layout,view,group,widgets',
            'preferences.saved.*.name'=>'required|string|max:40|distinct','preferences.saved.*.layout'=>'required|in:list,grid',
            'preferences.saved.*.view'=>'required|in:all,favorites,recent','preferences.saved.*.group'=>'present|nullable|string|max:40','preferences.saved.*.widgets'=>'present|array|max:3',
            'preferences.saved.*.widgets.*'=>'required|in:summary,navigation,inventory',
        ];
        $v = $request->validate($rules);
        $value = $v['preferences'];
        foreach (array_keys($value['groups']) as $id) abort_unless(is_string($id)&&preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/',$id),422,'Invalid server UUID.');
        foreach (['favorites','recent','widgets','saved'] as $key) abort_unless(array_is_list($value[$key]),422);
        foreach ($value['saved'] as $view) abort_unless(array_is_list($view['widgets']),422);
        $encoded = json_encode($value,JSON_THROW_ON_ERROR);
        // Preferences are deliberately cosmetic, never authorization inputs. Serialize per-user writes.
        $revision = DB::transaction(function () use ($user,$v,$encoded) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $row = DB::table('nodeaevor_workspace_preferences')->where('user_id',$user->id)->first();
            $current = (int)($row->revision??0);
            abort_unless($current === (int)$v['revision'],409,'Preferences were updated on another device. Load them before replacing.');
            $next = $current+1;
            if ($row) DB::table('nodeaevor_workspace_preferences')->where('user_id',$user->id)->update(['revision'=>$next,'preferences'=>$encoded,'updated_at'=>now()]);
            else DB::table('nodeaevor_workspace_preferences')->insert(['user_id'=>$user->id,'revision'=>$next,'preferences'=>$encoded,'created_at'=>now(),'updated_at'=>now()]);
            return $next;
        });
        return response()->json(['revision'=>$revision],200,['Cache-Control'=>'no-store']);
    }
}
