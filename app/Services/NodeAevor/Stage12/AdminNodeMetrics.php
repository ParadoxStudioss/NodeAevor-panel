<?php

namespace Pterodactyl\Services\NodeAevor\Stage12;

use Illuminate\Support\Facades\{DB,Schema};
use Pterodactyl\Models\Node;
use Pterodactyl\Services\NodeAevor\Stage11\Monitor;

/** Admin-node page projection of existing measured samples, not reservations. */
final class AdminNodeMetrics
{
    public static function for(Node $node): array
    {
        $empty=['enabled'=>Monitor::enabled(),'observed_at'=>null,'cpu'=>null,'memory'=>null,'filesystem'=>null];
        if(!$empty['enabled']||!Schema::hasTable('nodeaevor_node_health'))return $empty;
        $row=DB::table('nodeaevor_node_health')->where('node_id',$node->id)->first();
        if(!$row||$row->binding!==Monitor::binding($node)||$row->mode!=='fork'||$row->outcome!=='ok')return $empty;
        $sample=Monitor::decode($row->sample);
        $observed=(int)($sample['sampled_at']??0);
        if($observed<=0||$observed>time()||time()-$observed>Monitor::stale()||time()-(int)$row->observed_at>Monitor::stale())return $empty;
        $empty['observed_at']=$observed;
        $ratios=Monitor::decode($row->metrics)['ratios']??[];
        foreach(['cpu','memory','filesystem'] as $name){
            $r=$ratios[$name]??null;
            if($r&&is_numeric($r['used']??null)&&is_numeric($r['total']??null)&&$r['total']>0)$empty[$name]=round(max(0,min(100,100*$r['used']/$r['total'])),1);
        }
        return $empty;
    }
}
