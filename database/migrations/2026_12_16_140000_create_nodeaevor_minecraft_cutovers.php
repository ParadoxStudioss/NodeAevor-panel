<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        Schema::create('nodeaevor_minecraft_cutovers',function(Blueprint $t){
            $t->char('attempt',32)->primary();$t->char('preparation',32)->unique();$t->char('plan_id',32);$t->char('plan_digest',64);
            $t->unsignedInteger('server_id');$t->char('server_uuid',36);$t->unsignedInteger('node_id');$t->unsignedInteger('actor_id');
            $t->char('before',64);$t->char('after',64);$t->string('game',40);$t->string('image',255);$t->string('state',32);$t->string('daemon_phase',32)->nullable();$t->char('configuration_sha256',64)->nullable();$t->unsignedBigInteger('observed_at')->nullable();$t->unsignedBigInteger('created_at');$t->index(['server_id','state']);
        });
    }
    public function down():void {
        if(DB::table('nodeaevor_minecraft_cutovers')->exists())throw new RuntimeException('Archive Minecraft cutover receipts before rollback.');
        Schema::dropIfExists('nodeaevor_minecraft_cutovers');
    }
};
