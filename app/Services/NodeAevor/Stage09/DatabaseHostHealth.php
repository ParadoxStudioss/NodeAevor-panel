<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;
use Pterodactyl\Models\DatabaseHost;
use Illuminate\Contracts\Encryption\Encrypter;
use PDO;
final class DatabaseHostHealth
{
    public function __construct(private Encrypter $encrypter){}
    public function inspect(DatabaseHost $host):array{
        $result=['state'=>'unconfigured','observed_at'=>gmdate(DATE_ATOM)];
        $probe=config('nodeaevor.stage09.database_host_probes.'.$host->id);
        if(!is_array($probe)||($probe['hostname']??null)!==$host->host||(int)($probe['port']??0)!==(int)$host->port||!preg_match('/\A[a-zA-Z0-9_.-]+\z/',$host->host)||$host->port<1||$host->port>65535)return $result;
        if(!is_string($probe['username']??null)||$probe['username']===''||$probe['username']===$host->username||!is_string($probe['password_encrypted']??null)||!is_string($probe['tls_ca']??null)||!is_readable($probe['tls_ca']))return $result;
        try{
            $pdo=new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4',$host->host,$host->port),$probe['username'],$this->encrypter->decrypt($probe['password_encrypted']),[PDO::ATTR_TIMEOUT=>3,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_SSL_CA=>$probe['tls_ca'],PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=>true]);
            $ssl=$pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);if(empty($ssl[1]))throw new \RuntimeException('TLS unavailable');
            if((int)$pdo->query('SELECT 1')->fetchColumn()!==1)throw new \RuntimeException('Probe failed');$result['state']='reachable';
        }catch(\Throwable){$result['state']='unconfirmed';}
        return $result;
    }
}
