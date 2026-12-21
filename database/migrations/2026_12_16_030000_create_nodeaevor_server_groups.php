<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('nodeaevor_server_groups',function(Blueprint $t){$t->bigIncrements('id');$t->string('name',80)->unique();$t->unsignedInteger('actor_id');$t->timestamps();});
  Schema::create('nodeaevor_server_group_members',function(Blueprint $t){$t->unsignedBigInteger('group_id');$t->unsignedInteger('server_id');$t->primary(['group_id','server_id']);$t->foreign('group_id')->references('id')->on('nodeaevor_server_groups')->cascadeOnDelete();$t->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();});
 }
 public function down():void {if(DB::table('nodeaevor_server_groups')->exists())throw new RuntimeException('Retain group inventory before rollback.');Schema::drop('nodeaevor_server_group_members');Schema::drop('nodeaevor_server_groups');}
};
