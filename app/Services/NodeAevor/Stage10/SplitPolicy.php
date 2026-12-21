<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
final class SplitPolicy
{
 public static function plan(object $a,object $b,array $shift):array {
  if((int)$a->id===(int)$b->id||(int)$a->owner_id!==(int)$b->owner_id||(int)$a->node_id!==(int)$b->node_id||$a->status!==null||$b->status!==null)throw new \InvalidArgumentException('Choose distinct installed servers under the same owner and node.');
  if(array_diff(array_keys($shift),['memory','disk','cpu'])||count($shift)!==3)throw new \InvalidArgumentException('Explicit three resource amounts required.');
  $before=[];$after=[];$changed=false;
  foreach(['memory','disk','cpu'] as $k){$x=(int)$a->$k;$y=(int)$b->$k;$n=$shift[$k]??null;if(!is_int($n)||$n<0||$x<1||$y<1||$n>=$x||$y+$n>2147483647||($k==='cpu'&&$y+$n>100000))throw new \InvalidArgumentException('Resource budgets must remain bounded and positive.');$changed=$changed||$n>0;$before[$k]=[$x,$y];$after[$k]=[$x-$n,$y+$n];}
  if(!$changed)throw new \InvalidArgumentException('No changes requested.');
  $p=['source'=>(int)$a->id,'destination'=>(int)$b->id,'node'=>(int)$a->node_id,'owner'=>(int)$a->owner_id,'before'=>$before,'after'=>$after];return $p+['digest'=>hash('sha256',json_encode($p,JSON_THROW_ON_ERROR))];
 }
}
