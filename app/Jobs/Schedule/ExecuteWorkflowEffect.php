<?php
namespace Pterodactyl\Jobs\Schedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowExecutor;
final class ExecuteWorkflowEffect implements ShouldQueue,ShouldBeUniqueUntilProcessing
{
    use Queueable;
    public int $tries=1;
    public int $uniqueFor=120;
    public function __construct(public string $id,public string $node,public string $token){$this->queue='standard';}
    public function uniqueId():string{return $this->id.':'.$this->node.':'.$this->token;}
    public function handle(WorkflowExecutor $executor):void{if(config('nodeaevor.stage08.workflow_runtime',false)){$executor->execute($this->id,$this->node,$this->token);}}
}
