<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_admin_operations',function(Blueprint $t){
   $t->uuid('id')->primary();$t->uuid('batch');$t->unsignedInteger('actor_id');$t->unsignedInteger('server_id')->nullable();$t->unsignedInteger('owner_id')->nullable();$t->unsignedInteger('node_id')->nullable();$t->unsignedInteger('target_user_id')->nullable();$t->string('action',32);$t->string('state',24);$t->unsignedBigInteger('due_at');$t->timestamps();$t->index(['state','due_at']);$t->index(['server_id','state']);
  });
 }
 public function down():void {if(DB::table('nodeaevor_admin_operations')->exists())throw new RuntimeException('Preserve administrative operation history before rollback.');Schema::drop('nodeaevor_admin_operations');}
};
