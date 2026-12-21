<?php

namespace Pterodactyl\Services\Users;

use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Illuminate\Contracts\Hashing\Hasher;
use Pterodactyl\Events\User\PasswordChanged;
use Pterodactyl\Traits\Services\HasUserLevels;

class UserUpdateService
{
    use HasUserLevels;

    /**
     * UserUpdateService constructor.
     */
    public function __construct(private Hasher $hasher)
    {
    }

    /**
     * Update the user model instance and return the updated model.
     *
     * @throws \Throwable
     */
    public function handle(User $user, array $data): User
    {
        if (!empty(array_get($data, 'password'))) {
            if (\Pterodactyl\Services\NodeAevor\AccountPolicy::passwordMinimum() > 8) {
                \Pterodactyl\Services\NodeAevor\AccountPolicy::assertNewPassword($data['password']);
            } elseif (strlen($data['password']) > 72 || str_contains($data['password'], "\0")) {
                throw new \Pterodactyl\Exceptions\DisplayException('Password exceeds the supported hash input boundary.');
            }
            $data['password'] = $this->hasher->make($data['password']);
        } else {
            unset($data['password']);
        }

        $user = app(OwnershipService::class)->locked(function ($state) use ($user, $data) {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($this->isUserLevel(User::USER_LEVEL_ADMIN) || array_key_exists('root_admin', $data)) {
                app(OwnershipService::class)->protectOwner($state, $current->id);
            }
            $current->forceFill($data)->saveOrFail();
            return $current;
        });

        if (isset($data['password'])) {
            PasswordChanged::dispatch($user);
        }

        return $user->refresh();
    }
}
