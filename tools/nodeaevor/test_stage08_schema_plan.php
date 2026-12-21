<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage08/DatabaseSnapshotFormat.php';require __DIR__.'/../../app/Services/NodeAevor/Stage08/DatabaseSchemaPlan.php';
use Pterodactyl\Services\NodeAevor\Stage08\DatabaseSchemaPlan as P;
$n=0;function ck($x){global $n;if(!$x)throw new RuntimeException('check '.($n+1));$n++;}
$c=[['id','int unsigned','NO',null,'auto_increment',null],['name','varchar(100)','YES',null,'','utf8mb4_unicode_ci']];$i=[['PRIMARY',0,1,'id',null,'BTREE'],['idx',1,1,'name',20,'BTREE']];$s=P::create('users',$c,$i,'utf8mb4_unicode_ci');ck($s==='CREATE TABLE `users` (`id` int unsigned NOT NULL AUTO_INCREMENT,`name` varchar(100) COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,PRIMARY KEY (`id`),KEY `idx` (`name`(20))) ENGINE=InnoDB COLLATE=utf8mb4_unicode_ci');
foreach(['varchar(10);drop table x','int unsigned comment x','enum(\'a\')','int(0)'] as $bad){$x=$c;$x[0][1]=$bad;try{P::create('users',$x,$i,'utf8mb4_unicode_ci');ck(false);}catch(InvalidArgumentException){ck(true);}}
foreach(['generated','on update CURRENT_TIMESTAMP'] as $bad){$x=$c;$x[0][4]=$bad;try{P::create('users',$x,$i,'utf8mb4_unicode_ci');ck(false);}catch(InvalidArgumentException){ck(true);}}
foreach(['x;DROP TABLE y','utf8mb4 unicode'] as $bad){try{P::create('users',$c,$i,$bad);ck(false);}catch(InvalidArgumentException){ck(true);}}
$x=$c;$x[0][3]='0 OR 1';try{P::create('users',$x,$i,'utf8mb4_unicode_ci');ck(false);}catch(InvalidArgumentException){ck(true);}
$x=$i;$x[0][3]='missing';try{P::create('users',$c,$x,'utf8mb4_unicode_ci');ck(false);}catch(InvalidArgumentException){ck(true);}
$x=$i;$x[0][2]=2;try{P::create('users',$c,$x,'utf8mb4_unicode_ci');ck(false);}catch(InvalidArgumentException){ck(true);}
echo "Database schema plan: $n checks passed.\n";
