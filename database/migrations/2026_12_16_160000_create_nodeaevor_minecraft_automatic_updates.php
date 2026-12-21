<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {Schema::create('nodeaevor_minecraft_automatic_updates',function(Blueprint $t){$t->char('id',32)->primary();$t->char('plan_id',32)->unique();$t->unsignedInteger('server_id')->index();$t->unsignedInteger('actor_id');$t->unsignedInteger('node_id');$t->string('policy',64);$t->char('plan_digest',64);$t->char('preparation',32)->nullable();$t->char('activation',32)->nullable();$t->string('state',32)->index();$t->unsignedBigInteger('created_at');$t->unsignedBigInteger('updated_at');});}
    public function down():void {if(DB::table('nodeaevor_minecraft_automatic_updates')->exists())throw new RuntimeException('Archive automatic update receipts before rollback.');Schema::dropIfExists('nodeaevor_minecraft_automatic_updates');}
};
