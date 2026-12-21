<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up():void{Schema::create('nodeaevor_minecraft_plans',function(Blueprint $t){$t->char('id',32)->primary();$t->unsignedInteger('server_id');$t->unsignedInteger('actor_id');$t->char('intent',64);$t->char('digest',64);$t->longText('payload');$t->string('state',16);$t->unsignedBigInteger('created_at');$t->unsignedBigInteger('expires_at')->index();$t->unsignedBigInteger('reviewed_at')->nullable();$t->index(['server_id','actor_id','intent']);});}
    public function down():void{if(DB::table('nodeaevor_minecraft_plans')->exists())throw new RuntimeException('Archive reviewed plans before rollback.');Schema::dropIfExists('nodeaevor_minecraft_plans');}
};
