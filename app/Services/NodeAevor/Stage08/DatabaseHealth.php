<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage08;

use PDO;
use Pterodactyl\Models\Database;
use Illuminate\Contracts\Encryption\Encrypter;

/** An explicit bounded connection test as the database's own restricted account. */
final class DatabaseHealth
{
    public function __construct(private Encrypter $encrypter) {}

    public function inspect(Database $database): array
    {
        $now = gmdate(DATE_ATOM);
        try {
            $host = $database->host;
            if (!preg_match('/\A[a-zA-Z0-9_.-]+\z/D', $host->host) || !preg_match('/\A[a-zA-Z0-9_-]+\z/D', $database->database) || $host->port < 1 || $host->port > 65535) {
                throw new \RuntimeException('Invalid registered endpoint.');
            }
            // No administrator credentials or untrusted endpoint inputs are used.
            $options = [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
            $ca = config('nodeaevor.stage08.database_health_tls_ca');
            if (!is_string($ca) || $ca === '' || !is_readable($ca)) {
                return ['state' => 'unconfigured', 'observed_at' => $now, 'bytes' => null, 'tables' => null];
            }
            $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host->host, $host->port, $database->database), $database->username, $this->encrypter->decrypt($database->password), $options);
            $ssl = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);
            if (!is_array($ssl) || empty($ssl[1])) { throw new \RuntimeException('TLS unavailable.'); }
            $query = $pdo->prepare('SELECT COUNT(*) AS table_count, COALESCE(SUM(data_length + index_length), 0) AS total_bytes FROM information_schema.tables WHERE table_schema = ? AND table_type = ?');
            $query->execute([$database->database, 'BASE TABLE']);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            return ['state' => 'reachable', 'observed_at' => $now, 'bytes' => (int) $row['total_bytes'], 'tables' => (int) $row['table_count']];
        } catch (\Throwable) {
            // PDO exceptions may contain credentials, endpoints, or query text.
            return ['state' => 'unconfirmed', 'observed_at' => $now, 'bytes' => null, 'tables' => null];
        }
    }
}
