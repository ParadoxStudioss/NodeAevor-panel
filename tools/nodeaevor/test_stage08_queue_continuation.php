<?php
declare(strict_types=1);
namespace Illuminate\Bus {
    trait Queueable {public ?string $connection=null;public string $queue;public int $delay=0;public function onConnection($c){$this->connection=$c;return $this;} public function delay($d){$this->delay=$d;return $this;}}
}
namespace Illuminate\Contracts\Queue {interface ShouldQueue{} interface ShouldBeUniqueUntilProcessing{}}
namespace Pterodactyl\Services\NodeAevor\Stage08 {
    class WorkflowExecutor{public int $calls=0;public bool $active=true;public function advance($id):void{$this->calls++;}public function needsTick($id):bool{return $this->active;}}
}
namespace {
    use Pterodactyl\Jobs\Schedule\TickWorkflowRun;
    use Pterodactyl\Services\NodeAevor\Stage08\WorkflowExecutor;
    $settings=['nodeaevor.stage08.workflow_runtime'=>true,'queue.default'=>'redis','queue.connections.redis.driver'=>'redis','queue.connections.sync.driver'=>'sync'];$jobs=[];
    function config($k,$d=null){global $settings;return $settings[$k]??$d;}
    function dispatch($job){global $jobs;$jobs[]=$job;}
    require __DIR__.'/../../app/Jobs/Schedule/TickWorkflowRun.php';
    $count=0;function check($ok){global $count;if(!$ok)throw new \RuntimeException('failed #'.($count+1));$count++;}
    $job=new TickWorkflowRun('run');$e=new WorkflowExecutor();$job->handle($e);
    check($e->calls===1);check(count($jobs)===1);check($jobs[0]->delay===5&&$jobs[0]->connection==='redis');check($jobs[0]->uniqueId()==='run');
    $e->active=false;$job->handle($e);check(count($jobs)===1);$e->active=true;
    $settings['queue.default']='sync';$job->handle($e);check(count($jobs)===1);
    $settings['nodeaevor.stage08.workflow_runtime']=false;$job->handle($e);check($e->calls===3);
    foreach(['database','redis','sqs','beanstalkd'] as $driver){check(TickWorkflowRun::supportsContinuation($driver));}
    foreach(['sync','null','unknown',''] as $driver){check(!TickWorkflowRun::supportsContinuation($driver));}
    echo "Stage 08 queue continuation: $count checks passed.\n";
}
