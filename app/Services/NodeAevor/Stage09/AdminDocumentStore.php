<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Only named, non-secret documents. Serializes writes and records the exact published revision. */
final class AdminDocumentStore
{
    public function __construct(private RoleStore $roles) {}
    private function table(string $section): string
    {
        if (!in_array($section, ['brand','modules','templates','module_catalog'], true)) throw new \InvalidArgumentException('Unknown document.');
        return 'nodeaevor_admin_documents';
    }
    public function read(string $section): array
    {
        $row = DB::table($this->table($section))->where('section', $section)->first();
        if (!$row) throw new \RuntimeException('Administrative document migration required.');
        return ['revision'=>(int)$row->revision, 'payload'=>json_decode($row->payload, true, 64, JSON_THROW_ON_ERROR)];
    }
    public function history(string $section): array
    {
        $this->table($section);
        return DB::table('nodeaevor_admin_revisions')->where('section', $section)->orderByDesc('revision')->limit(30)->get(['revision','operation','actor_id','correlation_id','created_at'])->map(fn($row)=>(array)$row)->all();
    }
    public function historical(string $section, int $revision): array
    {
        $this->table($section);
        $row = DB::table('nodeaevor_admin_revisions')->where('section',$section)->where('revision',$revision)->first();
        if (!$row) throw new \InvalidArgumentException('Revision not found.');
        return json_decode($row->payload,true,64,JSON_THROW_ON_ERROR);
    }
    public function publish(string $section, int $actor, int $expected, string $operation, callable $transform): int
    {
        if (!in_array($operation,['publish','reset','rollback','enable','disable','save','remove','install','update','configure'],true)) throw new \InvalidArgumentException('Unknown operation.');
        return DB::transaction(function () use ($section,$actor,$expected,$operation,$transform) {
            // Ownership check participates in the transaction; prevents concurrent owner transfer.
            $this->roles->assertOwner($actor);
            $row = DB::table($this->table($section))->where('section',$section)->lockForUpdate()->first();
            if (!$row || (int)$row->revision !== $expected) throw new ConflictHttpException('Document changed. Reload before retrying.');
            $next = $transform(json_decode($row->payload,true,64,JSON_THROW_ON_ERROR));
            if (!is_array($next)) throw new \InvalidArgumentException('Invalid document.');
            $payload = json_encode($next, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            if (strlen($payload) > 32768) throw new \InvalidArgumentException('Document too large.');
            $revision = $expected + 1;
            DB::table('nodeaevor_admin_documents')->where('section',$section)->update(['revision'=>$revision,'payload'=>$payload,'updated_at'=>now()]);
            DB::table('nodeaevor_admin_revisions')->insert(['section'=>$section,'revision'=>$revision,'actor_id'=>$actor,'correlation_id'=>(string)Str::uuid(),'operation'=>$operation,'payload'=>$payload,'created_at'=>now()]);
            return $revision;
        }, 3);
    }
}
