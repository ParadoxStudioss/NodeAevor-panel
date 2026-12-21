<?php

namespace Pterodactyl\Services\Users;

use Ramsey\Uuid\Uuid;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Models\User;
use Pterodactyl\Facades\Activity;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Contracts\Auth\PasswordBroker;
use Pterodactyl\Notifications\AccountCreated;
use Pterodactyl\Contracts\Repository\UserRepositoryInterface;

class UserCreationService
{
    /**
     * UserCreationService constructor.
     */
    public function __construct(
        private ConnectionInterface $connection,
        private Hasher $hasher,
        private PasswordBroker $passwordBroker,
        private UserRepositoryInterface $repository,
    ) {
    }

    /**
     * Create a new user on the system.
     *
     * @throws \Exception
     * @throws \Pterodactyl\Exceptions\Model\DataValidationException
     */
    public function handle(array $data): User
    {
        if (array_key_exists('password', $data) && !empty($data['password'])) {
            if (\Pterodactyl\Services\NodeAevor\AccountPolicy::passwordMinimum() > 8) {
                \Pterodactyl\Services\NodeAevor\AccountPolicy::assertNewPassword($data['password']);
            } elseif (strlen($data['password']) > 72 || str_contains($data['password'], "\0")) {
                throw new \Pterodactyl\Exceptions\DisplayException('Password exceeds the supported hash input boundary.');
            }
            $data['password'] = $this->hasher->make($data['password']);
        }

        [$user, $token] = app(OwnershipService::class)->locked(function ($state) use ($data) {
            app(OwnershipService::class)->beforeLegacyCreation($state);
            $generateResetToken = !isset($data['password']) || empty($data['password']);
            if ($generateResetToken) {
                $data['password'] = $this->hasher->make(str_random(30));
            }
            /** @var User $user */
            $user = $this->repository->create(array_merge($data, [
                'uuid' => Uuid::uuid4()->toString(),
            ]), true, true);
            $token = $generateResetToken ? $this->passwordBroker->createToken($user) : null;
            return [$user, $token];
        });
        $user->notify(new AccountCreated($user, $token ?? null));

        Activity::event('user:user.create')
            ->subject($user)
            ->property([
                'email' => $user->email,
                'username' => $user->username,
                'admin' => $user->root_admin,
            ])
            ->log();

        return $user;
    }
}
