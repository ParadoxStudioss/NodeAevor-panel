<?php
namespace Pterodactyl\Jobs\Telemetry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Pterodactyl\Services\NodeAevor\Stage11\{Monitor,Probe};
final class PollNode implements ShouldQueue,ShouldBeUnique {
 use Queueable;
 // A worker can disappear after reserving the job. Retry once within the original sample window.
 public int $tries=2;
 public int $backoff=5;
 public int $timeout=25;
 public int $uniqueFor=180;
 public function __construct(public int $id,public int $queuedAt){$this->queue='nodeaevor-telemetry';}
 public function uniqueId():string{return (string)$this->id;}
 public function handle(Monitor $monitor,Probe $probe):void{if(time()-$this->queuedAt<=120)$monitor->poll($this->id,$probe);}
}
