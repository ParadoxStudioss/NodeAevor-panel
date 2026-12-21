<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_egg_approvals',function(Blueprint $t){
   $t->bigIncrements('id');$t->unsignedInteger('egg_id');$t->unsignedInteger('actor_id');$t->char('digest',64);$t->string('action',16);$t->uuid('correlation_id');$t->timestamp('created_at');$t->index(['egg_id','id']);
  });
 }
 public function down():void {if(DB::table('nodeaevor_egg_approvals')->exists())throw new RuntimeException('Preserve egg approval history before rollback.');Schema::drop('nodeaevor_egg_approvals');}
};
