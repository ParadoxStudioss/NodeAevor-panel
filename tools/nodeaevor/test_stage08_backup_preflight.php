<?php
declare(strict_types=1);
namespace Pterodactyl\Exceptions {class DisplayException extends \RuntimeException{}}
namespace Pterodactyl\Models {
    class Server {
        public array $records=[];public array $conditions=[];public bool $locked=false;
        public function backups(){return $this;}
        public function where(...$args){$this->conditions[]=$args;return $this;}
        public function whereNotNull($key){$this->conditions[]=['not_null',$key];return $this;}
        public function lockForUpdate(){$this->locked=true;return $this;}
        public function get(){if(!$this->locked)throw new \RuntimeException('missing lock');return $this->records;}
    }
}
namespace {
    use Pterodactyl\Services\NodeAevor\Stage08\ReinstallBackupGuard;
    function now(){return new class {public function subMinutes($n){if($n!==30)throw new \RuntimeException('incorrect threshold');return 123;}};}
    require __DIR__.'/../../app/Services/NodeAevor/Stage08/ReinstallBackupGuard.php';
    $count=0;function check($ok){global $count;if(!$ok)throw new \RuntimeException('failed #'.($count+1));$count++;}
    $guard=new ReinstallBackupGuard();$s=new \Pterodactyl\Models\Server();
    foreach([['sha1:'.str_repeat('a',40),[],true],['sha256:'.str_repeat('a',64),[],true],['sha1:'.str_repeat('a',64),[],false],['sha256:'.str_repeat('a',40),[],false],['bad',[],false],['sha1:'.str_repeat('a',40),['data'],false],[null,[],false]] as [$hash,$ignored,$ok]){
        $s->records=[(object)['checksum'=>$hash,'ignored_files'=>$ignored]];$s->conditions=[];$s->locked=false;$pass=true;
        try{$guard->assertFresh($s,'Docker image change');}catch(\Pterodactyl\Exceptions\DisplayException $e){$pass=false;check(str_starts_with($e->getMessage(),'Docker image change'));}
        check($pass===$ok);check($s->locked);check(in_array(['is_locked',true],$s->conditions,true));check(in_array(['completed_at','>=',123],$s->conditions,true));
    }
    echo "Stage 08 backup preflight: $count checks passed.\n";
}
