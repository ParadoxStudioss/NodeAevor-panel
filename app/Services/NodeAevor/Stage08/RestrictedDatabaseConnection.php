<?php
namespace Pterodactyl\Services\NodeAevor\Stage08;
use PDO;
use Pterodactyl\Models\Database;
use Illuminate\Contracts\Encryption\Encrypter;
final class RestrictedDatabaseConnection {
    public function __construct(private Encrypter $encrypter){}
    public function open(Database $database):PDO {
        $host=$database->host;$ca=config('nodeaevor.stage08.database_health_tls_ca');
        if(!preg_match('/\A[a-zA-Z0-9_.-]+\z/D',$host->host)||!preg_match('/\A[a-zA-Z0-9_-]+\z/D',$database->database)||$host->port<1||$host->port>65535||!is_string($ca)||$ca===''||!is_readable($ca)){throw new \RuntimeException('Registered TLS database connection unavailable.');}
        $pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$host->host,$host->port,$database->database),$database->username,$this->encrypter->decrypt($database->password),[PDO::ATTR_TIMEOUT=>3,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_STRINGIFY_FETCHES=>true,PDO::MYSQL_ATTR_SSL_CA=>$ca,PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=>true,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
        $ssl=$pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);if(!is_array($ssl)||empty($ssl[1])){throw new \RuntimeException('TLS unavailable.');}return $pdo;
    }
}
