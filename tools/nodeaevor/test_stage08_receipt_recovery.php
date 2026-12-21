<?php
declare(strict_types=1);
namespace Pterodactyl\Models { class Task {public int $id=5;} }
namespace Illuminate\Support\Facades {
    class DB {
        public static ?string $state=null;public static bool $locked=false;public static int $updates=0;
        private array $filters=[];
        public static function transaction($fn){return $fn();}
        public static function table($name){if($name!=='nodeaevor_schedule_receipts')throw new \RuntimeException('wrong table');return new self;}
        public function where($key,$value){$this->filters[$key]=$value;return $this;}
        private function scope(){if(($this->filters['run_id']??null)!=='run'||($this->filters['task_id']??null)!==5)throw new \RuntimeException('wrong scope');}
        public function lockForUpdate(){self::$locked=true;return $this;}
        public function first(){$this->scope();if(!self::$locked)throw new \RuntimeException('unlocked');return self::$state===null?null:(object)['state'=>self::$state];}
        public function update($data){$this->scope();if(($this->filters['state']??null)!=='claimed'||self::$state!=='claimed')throw new \RuntimeException('stale update');self::$state=$data['state'];self::$updates++;}
    }
}
namespace {
    use Illuminate\Support\Facades\DB;
    use Pterodactyl\Services\NodeAevor\Stage08\ScheduleReceipts;
    function now(){return 1;}
    require __DIR__.'/../../app/Services/NodeAevor/Stage08/ScheduleReceipts.php';
    $task=new \Pterodactyl\Models\Task();$count=0;
    function check($ok){global $count;if(!$ok)throw new \RuntimeException('failed #'.($count+1));$count++;}
    foreach([null,'denied','skipped','claimed','unknown','acknowledged'] as $state){DB::$state=$state;DB::$locked=false;DB::$updates=0;
        check(ScheduleReceipts::preserveUncertain($task,'run')===in_array($state,['claimed','unknown','acknowledged'],true));
        check(DB::$locked);check(DB::$state===($state==='claimed'?'unknown':$state));check(DB::$updates===($state==='claimed'?1:0));}
    echo "Stage 08 schedule receipt recovery: $count checks passed.\n";
}
