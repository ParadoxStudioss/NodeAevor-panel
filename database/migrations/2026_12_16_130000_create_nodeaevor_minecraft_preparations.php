<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        Schema::create('nodeaevor_minecraft_preparations',function(Blueprint $t){
            $t->char('attempt',32)->primary();$t->char('plan_id',32);$t->char('plan_digest',64);
            $t->unsignedInteger('server_id');$t->char('server_uuid',36);$t->unsignedInteger('node_id');$t->unsignedInteger('actor_id');
            $t->string('state',24);$t->char('archive_sha256',64)->nullable();$t->char('inventory_sha256',64)->nullable();$t->unsignedBigInteger('archive_bytes')->nullable();$t->unsignedBigInteger('observed_at')->nullable();$t->unsignedBigInteger('created_at');$t->index(['server_id','plan_id']);
        });
    }
    public function down():void {
        if(DB::table('nodeaevor_minecraft_preparations')->exists())throw new RuntimeException('Archive Minecraft preparation receipts before rollback.');
        Schema::dropIfExists('nodeaevor_minecraft_preparations');
    }
};
