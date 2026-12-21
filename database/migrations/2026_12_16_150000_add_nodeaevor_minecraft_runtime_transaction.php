<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {Schema::table('nodeaevor_minecraft_cutovers',function(Blueprint $t){$t->text('runtime_patch')->nullable();$t->char('runtime_revision',64)->nullable();$t->char('target_configuration_sha256',64)->nullable();$t->string('runtime_intent',16)->nullable();$t->char('committed_revision',64)->nullable();});}
    public function down():void {if(DB::table('nodeaevor_minecraft_cutovers')->whereNotNull('runtime_patch')->exists())throw new RuntimeException('Archive runtime transaction receipts before rollback.');Schema::table('nodeaevor_minecraft_cutovers',fn(Blueprint $t)=>$t->dropColumn(['runtime_patch','runtime_revision','target_configuration_sha256','runtime_intent','committed_revision']));}
};
