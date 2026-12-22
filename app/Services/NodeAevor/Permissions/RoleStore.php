<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Owner-managed draft roles. Existing root_admin and server subuser authority is never modified here. */
final class RoleStore
{
    public function __construct(private OwnershipService $owners, private ScopedPermissionEvaluator $policy) {}

    private function owner(object $state, int $actor): void
    {
        if ($state->state !== 'claimed' || (int) $state->owner_id !== $actor
            || !User::query()->whereKey($actor)->where('root_admin', true)->exists()) {
            throw new AccessDeniedHttpException('Designated Owner required.');
        }
    }

    public function assertOwner(int $actor): void
    {
        $this->owners->locked(fn ($state) => $this->owner($state, $actor));
    }

    private function audit(int $actor, int $role, string $action, array $payload): void
    {
        // All mutations share the ownership singleton lock, including the audit chain head.
        $last = DB::table('nodeaevor_role_events')->orderByDesc('id')->first();
        $record = ['actor_id'=>$actor,'role_id'=>$role,'action'=>$action,'occurred_at'=>time(),
            'correlation_id'=>(string) Str::uuid(), 'payload'=>json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'previous_digest'=>$last ? $last->digest : str_repeat('0',64)];
        $record['digest'] = RoleAudit::digest($record, (string) config('app.key'));
        DB::table('nodeaevor_role_events')->insert($record);
    }

    private function checkedRole(int $id, int $revision): object
    {
        $role = DB::table('nodeaevor_roles')->where('id', $id)->lockForUpdate()->first();
        if (!$role || (int) $role->revision !== $revision) { throw new ConflictHttpException('Role changed; reload before retrying.'); }
        return $role;
    }

    private function verifyScopes(array $grants): void
    {
        $tables = ['node_id'=>'nodes','location_id'=>'locations','server_id'=>'servers','user_id'=>'users'];
        foreach ($grants as $grant) {
            $scope = $grant['scope'];
            if (isset($scope['customer_group_id']) && (!CustomerGroupScope::enabled() || !DB::table('nodeaevor_customer_groups')->where('id',$scope['customer_group_id'])->exists())) {
                throw new \InvalidArgumentException('Unknown or disabled customer group scope.');
            }
            if (isset($scope['server_id'])) {
                $server = DB::table('servers as s')->join('nodes as n', 's.node_id', '=', 'n.id')
                    ->where('s.id', $scope['server_id'])->select('s.node_id', 'n.location_id')->first();
                if (!$server || (isset($scope['node_id']) && (int) $server->node_id !== $scope['node_id'])
                    || (isset($scope['location_id']) && (int) $server->location_id !== $scope['location_id'])) {
                    throw new \InvalidArgumentException('Server scope ancestry does not match.');
                }
            }
            if (isset($scope['node_id'], $scope['location_id']) && !DB::table('nodes')
                ->where('id', $scope['node_id'])->where('location_id', $scope['location_id'])->exists()) {
                throw new \InvalidArgumentException('Node scope ancestry does not match.');
            }
            foreach ($scope as $dimension => $id) {
                if (isset($tables[$dimension]) && !DB::table($tables[$dimension])->where('id',$id)->exists()) {
                    throw new \InvalidArgumentException('A grant references an unknown scope target.');
                }
            }
        }
    }

    public function save(int $actor, ?int $id, int $revision, string $name, string $description, string $color, array $grants): int
    {
        $definition = RoleDefinition::normalize($name, $description, $color, $grants, CustomerGroupScope::enabled());
        return $this->owners->locked(function ($state) use ($actor,$id,$revision,$definition) {
            $this->owner($state,$actor);
            $this->verifyScopes($definition['grants']);
            $data = $definition;
            $data['grants'] = json_encode($data['grants'], JSON_THROW_ON_ERROR);
            $data['updated_at'] = now();
            if ($id === null) {
                $data['revision'] = 1; $data['created_at'] = now();
                $id = (int) DB::table('nodeaevor_roles')->insertGetId($data);
                $this->audit($actor,$id,'create',['revision'=>1,'definition'=>$definition]);
            } else {
                $old = $this->checkedRole($id,$revision);
                $data['revision'] = $revision + 1;
                DB::table('nodeaevor_roles')->where('id',$id)->update($data);
                $this->audit($actor,$id,'update',['revision'=>$data['revision'],'previous'=>['name'=>$old->name,'description'=>$old->description,'color'=>$old->color,'grants'=>json_decode($old->grants,true,512,JSON_THROW_ON_ERROR)],'definition'=>$definition]);
            }
            return $id;
        });
    }

    public function clone(int $actor, int $id, int $revision, string $name): int
    {
        return $this->owners->locked(function ($state) use ($actor,$id,$revision,$name) {
            $this->owner($state,$actor); $role = $this->checkedRole($id,$revision);
            $newId = $this->save($actor,null,0,$name,$role->description,$role->color,json_decode($role->grants,true,512,JSON_THROW_ON_ERROR));
            $this->audit($actor,$newId,'clone',['source_role_id'=>$id,'source_revision'=>$revision]);
            return $newId;
        });
    }

    public function member(int $actor, int $roleId, int $revision, int $userId, bool $grant, ?int $expiresAt): void
    {
        $this->owners->locked(function ($state) use ($actor,$roleId,$revision,$userId,$grant,$expiresAt) {
            $this->owner($state,$actor); $role = $this->checkedRole($roleId,$revision);
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            if ($grant && ($user->id === $actor || !$user->use_totp || $user->root_admin)) {
                throw new AccessDeniedHttpException('Assign draft staff roles only to non-admin accounts with MFA enabled.');
            }
            if ($grant && $expiresAt !== null && $expiresAt <= time()) { throw new \InvalidArgumentException('Membership expiry must be in the future.'); }
            $key = ['role_id'=>$roleId,'user_id'=>$userId];
            if ($grant) { DB::table('nodeaevor_role_memberships')->updateOrInsert($key,['expires_at'=>$expiresAt]); }
            else { DB::table('nodeaevor_role_memberships')->where($key)->delete(); }
            DB::table('nodeaevor_roles')->where('id',$roleId)->update(['revision'=>$role->revision+1,'updated_at'=>now()]);
            $this->audit($actor,$roleId,$grant?'assign':'revoke',['user_id'=>$userId,'expires_at'=>$grant?$expiresAt:null,'revision'=>$role->revision+1]);
        });
    }

    public function delete(int $actor, int $id, int $revision): void
    {
        $this->owners->locked(function ($state) use ($actor,$id,$revision) {
            $this->owner($state,$actor); $role=$this->checkedRole($id,$revision);
            if (DB::table('nodeaevor_role_memberships')->where('role_id',$id)->exists()) { throw new ConflictHttpException('Revoke every assignment before deleting the role.'); }
            $this->audit($actor,$id,'delete',['revision'=>$revision,'name'=>$role->name,'grants'=>json_decode($role->grants,true,512,JSON_THROW_ON_ERROR)]);
            DB::table('nodeaevor_roles')->where('id',$id)->delete();
        });
    }

    /** Owner-reviewed offboarding. Do not remove customer access or change root/MFA settings. */
    public function offboard(int $actor, int $target, string $review): void
    {
        $this->owners->locked(function ($state) use ($actor,$target,$review) {
            $this->owner($state,$actor);
            $user=User::query()->lockForUpdate()->findOrFail($target);
            $members=DB::table('nodeaevor_role_memberships as m')->join('nodeaevor_roles as r','m.role_id','=','r.id')
                ->where('m.user_id',$target)->orderBy('m.role_id')->select('m.role_id','m.expires_at','r.revision')->lockForUpdate()->limit(129)->get();
            $actual=\Pterodactyl\Services\NodeAevor\Stage09\StaffAccountPolicy::review($target,(bool)$user->root_admin,(bool)$user->use_totp,$members);
            if ($members->count()>128 || !\Pterodactyl\Services\NodeAevor\Stage09\StaffAccountPolicy::eligible($actor,$target,(bool)$user->root_admin,$review,$actual)) {
                throw new ConflictHttpException('Account or role assignments changed; review again.');
            }
            $credentials=DB::table('nodeaevor_staff_credentials')->where('user_id',$target)->whereNull('revoked_at')->lockForUpdate()->limit(501)->pluck('id');
            if ($credentials->count()>500) throw new ConflictHttpException('Credential history exceeds the bounded operation.');
            foreach($members as $member) {
                DB::table('nodeaevor_role_memberships')->where('role_id',$member->role_id)->where('user_id',$target)->delete();
                DB::table('nodeaevor_roles')->where('id',$member->role_id)->update(['revision'=>$member->revision+1,'updated_at'=>now()]);
                $this->audit($actor,(int)$member->role_id,'revoke',['user_id'=>$target,'expires_at'=>null,'revision'=>$member->revision+1]);
            }
            foreach($credentials as $id) {
                DB::table('nodeaevor_staff_credentials')->where('id',$id)->update(['revoked_at'=>time()]);
                \Pterodactyl\Services\NodeAevor\SecurityEventLog::append($target,'account.credential.revoked',$id);
            }
        });
    }

    /** Group mutations share the Owner lock and role audit head, invalidating scoped tokens on every change. */
    public function changeCustomerGroup(int $actor, string $op, ?int $group, ?int $user, ?int $expected, ?string $name): void
    {
        if (!CustomerGroupScope::enabled()) throw new AccessDeniedHttpException('Customer groups are disabled.');
        $this->owners->locked(function ($state) use ($actor,$op,$group,$user,$expected,$name) {
            $this->owner($state,$actor);
            if ($op === 'create') {
                if (!$name || !preg_match('/\A[\pL\pN ._-]{1,80}\z/u',$name) || DB::table('nodeaevor_customer_groups')->where('name',$name)->exists()) throw new \InvalidArgumentException('Invalid or duplicate group name.');
                $group=(int) DB::table('nodeaevor_customer_groups')->insertGetId(['name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
                $this->audit($actor,0,'group.create',['group_id'=>$group,'name'=>$name]);
                return;
            }
            if (!in_array($op,['assign','remove'],true) || !$user) throw new \InvalidArgumentException('Invalid group operation.');
            $account=User::query()->lockForUpdate()->findOrFail($user);
            if ($account->root_admin) throw new AccessDeniedHttpException('Administrator accounts are not customer group members.');
            $membership=DB::table('nodeaevor_customer_group_members')->where('user_id',$user)->lockForUpdate()->first();
            $before=$membership ? (int)$membership->group_id : null;
            if ($before !== $expected) throw new ConflictHttpException('Customer membership changed; review again.');
            if ($op==='assign') {
                if (!$group || !DB::table('nodeaevor_customer_groups')->where('id',$group)->exists()) throw new \InvalidArgumentException('Unknown group.');
                DB::table('nodeaevor_customer_group_members')->updateOrInsert(['user_id'=>$user],['group_id'=>$group]);
            } else {
                $group=null;
                DB::table('nodeaevor_customer_group_members')->where('user_id',$user)->delete();
            }
            $this->audit($actor,0,'group.membership',['user_id'=>$user,'before'=>$before,'after'=>$group]);
        });
    }

    public function workspace(int $actor): array
    {
        $this->assertOwner($actor);
        return ['roles'=>DB::table('nodeaevor_roles')->orderBy('name')->paginate(20),
            'memberships'=>DB::table('nodeaevor_role_memberships')->orderBy('role_id')->orderBy('user_id')->limit(200)->get(),
            'events'=>DB::table('nodeaevor_role_events')->orderByDesc('id')->limit(50)->get(),
            'legacyAdmins'=>User::query()->where('root_admin',true)->orderBy('id')->limit(200)->get(['id','username','use_totp']),
            'catalog'=>PermissionCatalog::actions(), 'templates'=>PermissionCatalog::templates(),
            'customerGroupsEnabled'=>CustomerGroupScope::enabled(),
            'customerGroups'=>CustomerGroupScope::enabled()?DB::table('nodeaevor_customer_groups')->orderBy('id')->limit(200)->get():collect(),
            'customerMembers'=>CustomerGroupScope::enabled()?DB::table('nodeaevor_customer_group_members')->orderBy('user_id')->limit(200)->get():collect()];
    }

    public function grants(int $actor, int $now): array
    {
        $rows = DB::table('nodeaevor_role_memberships as m')->join('nodeaevor_roles as r','m.role_id','=','r.id')
            ->where('m.user_id',$actor)->where(function ($q) use ($now) { $q->whereNull('m.expires_at')->orWhere('m.expires_at','>',$now); })
            ->select('r.grants','m.expires_at')->limit(129)->get();
        if ($rows->count() > 128) { throw new AccessDeniedHttpException('Role assignment limit exceeded.'); }
        $grants=[];
        foreach ($rows as $row) {
            $decoded=json_decode($row->grants,true,512,JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || !array_is_list($decoded)) { throw new AccessDeniedHttpException('Invalid persisted role.'); }
            foreach ($decoded as $grant) {
                if (!$this->policy->validGrant($grant)) { throw new AccessDeniedHttpException('Invalid persisted grant.'); }
                if ($row->expires_at !== null && ($grant['expires_at'] === null || $grant['expires_at'] > (int) $row->expires_at)) {
                    $grant['expires_at'] = (int) $row->expires_at;
                }
                $grants[]=$grant;
            }
        }
        return $grants;
    }

    public function decide(User $actor, string $action, array $trustedTarget): array
    {
        $fresh = User::query()->findOrFail($actor->id);
        $owner = $fresh->root_admin && DB::table('nodeaevor_ownership')->where('id',1)->where('state','claimed')->where('owner_id',$fresh->id)->exists();
        if (!$fresh->use_totp) { return ['allowed'=>false,'reason'=>'mfa_required']; }
        $target = CustomerGroupScope::trustedTarget($action, $trustedTarget);
        return $this->policy->decide($owner,$owner ? [] : $this->grants($fresh->id,time()),$action,$target,time());
    }
}
