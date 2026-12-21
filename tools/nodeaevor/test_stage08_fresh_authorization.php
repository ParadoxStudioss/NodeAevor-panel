<?php
declare(strict_types=1);
namespace Pterodactyl\Models {
    class User {public function __construct(public int $id, public bool $root_admin=false){}}
    class Server {
        public int $owner_id=1;
        public array $permissions=['database.read'];
        public bool $member=true;
        public int $reads=0;
        public function subusers():self{$this->reads++;return $this;}
        public function where($key,$value):self{if($key!=='user_id'||$value!==2){throw new \RuntimeException('scope');}return $this;}
        public function first():?object{return $this->member?(object)['permissions'=>$this->permissions]:null;}
    }
}
namespace {
    require __DIR__.'/../../app/Services/NodeAevor/Stage08/ResourceScope.php';
    require __DIR__.'/../../app/Policies/ServerPolicy.php';
    $policy=new \Pterodactyl\Policies\ServerPolicy();$server=new \Pterodactyl\Models\Server();$user=new \Pterodactyl\Models\User(2);$count=0;
    function check(bool $ok):void{global $count;if(!$ok){throw new \RuntimeException('failed #'.($count+1));}$count++;}
    check($policy->before($user,'database.read',$server));
    check(!$policy->before($user,'database.delete',$server));
    $server->permissions=[];check(!$policy->before($user,'database.read',$server));
    $server->permissions=['database.delete'];check($policy->before($user,'database.delete',$server));
    $server->member=false;check(!$policy->before($user,'database.delete',$server));
    check($server->reads===5);
    check($policy->before(new \Pterodactyl\Models\User(1),'database.delete',$server));
    check($policy->before(new \Pterodactyl\Models\User(3,true),'database.delete',$server));
    check($server->reads===5);
    echo "Stage 08 fresh authorization: $count checks passed.\n";
}
