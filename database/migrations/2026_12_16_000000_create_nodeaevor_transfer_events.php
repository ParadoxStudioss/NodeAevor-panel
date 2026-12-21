<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::table('server_transfers',function(Blueprint $t){$t->string('nodeaevor_attempt',32)->nullable()->unique();});
  Schema::create('nodeaevor_transfer_events',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedInteger('transfer_id');$t->unsignedInteger('server_id');$t->unsignedInteger('source_node');$t->unsignedInteger('target_node');$t->unsignedInteger('actor_id')->nullable();$t->string('event',32);$t->timestamp('created_at');$t->index(['transfer_id','id']);$t->unique(['transfer_id','event'],'na_transfer_event_once');$t->index(['server_id','id']);});
 }
 public function down():void {
  if(DB::table('nodeaevor_transfer_events')->exists()||DB::table('server_transfers')->whereNotNull('nodeaevor_attempt')->exists())throw new RuntimeException('Preserve transfer history before rollback.');
  Schema::drop('nodeaevor_transfer_events');Schema::table('server_transfers',function(Blueprint $t){$t->dropUnique(['nodeaevor_attempt']);$t->dropColumn('nodeaevor_attempt');});
 }
};
