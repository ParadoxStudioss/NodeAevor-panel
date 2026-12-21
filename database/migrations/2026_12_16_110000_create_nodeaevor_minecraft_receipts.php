<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void{Schema::create('nodeaevor_minecraft_receipts',function(Blueprint $t){$t->char('nonce',32)->primary();$t->char('plan_id',32)->index();$t->unsignedInteger('server_id');$t->char('snapshot_sha256',64);$t->char('candidate_sha256',64);$t->string('phase',48);$t->unsignedBigInteger('observed');$t->index(['server_id','plan_id']);});}
    public function down():void{if(DB::table('nodeaevor_minecraft_receipts')->exists())throw new RuntimeException('Archive offline receipts before rollback.');Schema::dropIfExists('nodeaevor_minecraft_receipts');}
};
