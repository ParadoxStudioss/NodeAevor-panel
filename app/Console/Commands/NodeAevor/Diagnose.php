<?php
declare(strict_types=1);
namespace Pterodactyl\Console\Commands\NodeAevor;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB,Schema};
use Pterodactyl\Services\NodeAevor\{ClientAssets,FeatureGates};

/** Read-only local readiness signals; never print exception messages or configuration secrets. */
final class Diagnose extends Command
{
    protected $signature='nodeaevor:diagnose {--json : Emit machine-readable results}';
    protected $description='Check local source assets, migrations, and feature gates without modifying configuration or data';

    public function handle():int {
        $signals=['client_asset_manifest'=>ClientAssets::verify(public_path('assets')),'database'=>false,'migration_ledger'=>false,'missing_migrations'=>null];
        try {
            DB::select('SELECT 1');
            $signals['database']=true;
            if(Schema::hasTable('migrations')){
                $applied=DB::table('migrations')->pluck('migration')->all();
                $files=glob(database_path('migrations/*.php'))?:[];
                $expected=array_map(fn($p)=>basename($p,'.php'),$files);
                $signals['missing_migrations']=array_values(array_diff($expected,$applied));
                $signals['migration_ledger']=count($signals['missing_migrations'])===0;
            }
        } catch(\Throwable) {}
        $signals['queue_is_async']=!in_array(config('queue.default'),['sync','null',null],true);
        $signals['mcp_requires_tracked_sessions']=!config('nodeaevor.stage18.mcp')||(config('nodeaevor.sessions.enabled')&&config('nodeaevor.roles.inspection_enabled'));
        $signals['mcp_power_requires_scoped_power']=!config('nodeaevor.stage18.mcp_power')||(config('nodeaevor.stage18.mcp')&&config('nodeaevor.roles.scoped_power'));
        $signals['mcp_https_url']=!config('nodeaevor.stage18.mcp')||parse_url((string)config('app.url'),PHP_URL_SCHEME)==='https';
        $gates=FeatureGates::inventory();
        $result=['local_checks'=>$signals,'feature_gates'=>$gates,'not_tested'=>['queue worker liveness','scheduler liveness','Owner and MFA access','Wings/Docker/SFTP connectivity','providers','restore and rollback','load and browser qualification']];
        if($this->option('json')) $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        else {
            foreach($signals as $key=>$value){
                $this->line($key.': '.(is_bool($value)?($value?'PASS':'CHECK REQUIRED'):(is_array($value)?count($value).' pending': 'unknown')));
            }
            $this->line(count(array_filter($gates,fn($g)=>$g['configured'])).' / '.count($gates).' boolean settings true (not a readiness claim).');
            $this->warn('Not tested: '.implode(', ',$result['not_tested']));
        }
        foreach($signals as $value)if($value===false||$value===null)return 1;
        return 0;
    }
}
