<?php

namespace Pterodactyl\Services\Databases;

use Pterodactyl\Models\Database;
use Pterodactyl\Helpers\Utilities;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Contracts\Encryption\Encrypter;
use Pterodactyl\Extensions\DynamicDatabaseConnection;
use Pterodactyl\Contracts\Repository\DatabaseRepositoryInterface;

class DatabasePasswordService
{
    /**
     * DatabasePasswordService constructor.
     */
    public function __construct(
        private ConnectionInterface $connection,
        private DynamicDatabaseConnection $dynamic,
        private Encrypter $encrypter,
        private DatabaseRepositoryInterface $repository,
    ) {
    }

    /**
     * Updates a password for a given database.
     *
     * @throws \Throwable
     */
    public function handle(Database|int $database): string
    {
        $password = Utilities::randomStringWithSpecialCharacters(24);

        $this->connection->transaction(function () use ($database, $password) {
            if (is_int($database)) {
                $database = Database::query()->findOrFail($database);
            }
            // Lock the row to serialize concurrent rotations of the same database.
            $database = $database->newQuery()->whereKey($database->getKey())->lockForUpdate()->firstOrFail();

            $database->update([
                'password' => $this->encrypter->encrypt($password),
            ]);

            $this->dynamic->set('dynamic', $database->database_host_id);
            // Remote DDL is not transactional with the panel database; on uncertainty the caller must reconcile.
            try {
                if (!$this->repository->alterUserPassword($database->username, $database->remote, $password)) {
                    throw new \RuntimeException('Rotation not acknowledged.');
                }
            } catch (\Throwable) {
                // SQL driver errors may embed ALTER USER and its plaintext password. Do not retain them.
                throw new \Pterodactyl\Exceptions\DisplayException('Credential rotation could not be confirmed. Ask an operator to reconcile the database account.');
            }
        });

        return $password;
    }
}
