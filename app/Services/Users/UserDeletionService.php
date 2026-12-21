<?php

namespace Pterodactyl\Services\Users;

use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Models\Server;
use Pterodactyl\Exceptions\DisplayException;

class UserDeletionService
{
    /**
     * Delete a user from the panel only if they have no servers attached to their account.
     *
     * @throws DisplayException
     */
    public function handle(int|User $user): ?bool
    {
        $id = $user instanceof User ? $user->id : $user;
        return app(OwnershipService::class)->locked(function ($state) use ($id) {
            app(OwnershipService::class)->protectOwner($state, $id);
            $user = User::query()->lockForUpdate()->findOrFail($id);
            if (Server::query()->where('owner_id', $user->id)->exists()) {
                throw new DisplayException(trans('admin/user.exceptions.user_has_servers'));
            }
            return $user->delete();
        });
    }
}
